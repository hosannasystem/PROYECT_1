<?php

namespace App\Services;

use App\Models\Apu;
use App\Models\ApuComplemento;
use App\Models\ApuRecurso;
use App\Models\Area;
use App\Models\Empleado;
use App\Models\Material;
use App\Models\Presupuesto;
use App\Models\PresupuestoPartida;
use App\Models\Proyecto;
use App\Models\Requerimiento;
use App\Models\RequerimientoItemReparto;
use App\Models\UnidadMedida;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Producción y Residente piden los materiales de una partida: los insumos de
 * su APU o, si lo tiene, su complemento (cómo se compra). Aquí solo hay
 * cantidades, nunca precios. Pasar lo previsto o pedir algo que no está en el
 * APU se permite: se avisa y queda marcado.
 * También los subcontratos, los equipos alquilados y las herramientas de su
 * APU (`recursos`): se piden como haga falta y se controlan por monto.
 * En un presupuesto TYM no hay APUs: el pedido se carga a la fila y se
 * controla por monto. A esas filas también cargan el administrador de obra y
 * el administrador corporativo (alimentación y alojamiento).
 * El gerente puede cerrar grupos o dejarlos para administración (QuienPide): de
 * esos, el administrador corporativo y el gerente piden también los que tienen APU.
 */
class PedidoPorPartida
{
    public const AREAS = [AccesoTareo::AREA_RESIDENTE, AccesoTareo::AREA_PRODUCCION];

    /** Secciones del APU que se piden y se controlan por monto. */
    public const POR_MONTO = ['subcontrato', 'equipo', 'herramienta'];

    /** Requerimientos que no cuentan como pedidos. */
    public const NO_CUENTAN = [Requerimiento::RECHAZADO, Requerimiento::ANULADO];

    /** Otras formas de escribir la unidad en un APU => abreviatura del sistema. */
    private const UNIDADES = ['BOL' => 'BLS', 'GAL' => 'GLN', 'KGS' => 'KG', 'LT' => 'L', 'LTS' => 'L', 'PZ' => 'PZA', 'TON' => 'TN'];

    /** ¿Desde ese lugar se carga a una partida? (su obra o un adicional suyo tiene presupuesto conforme). */
    public static function usa(Empleado $lugar): bool
    {
        return self::consulta($lugar)?->exists() ?? false;
    }

    /** ¿Le tocaría, aunque el gerente se lo haya cerrado? Entonces sigue obligado a decir a qué carga. */
    public static function leToca(Empleado $lugar): bool
    {
        return self::usa($lugar) || (self::consulta($lugar, true, false)?->exists() ?? false);
    }

    /** Las que le tocarían y el gerente cerró o dejó para otros. */
    public static function cerradas(Empleado $lugar): array
    {
        return QuienPide::cerradas(self::consulta($lugar, true, false), self::consulta($lugar)?->pluck('id') ?? collect(), QuienPide::PARTIDA);
    }

    /** Presupuestos en borrador con partidas que usaría ese lugar. @return Collection<int, int> ids */
    public static function enBorrador(Empleado $lugar): Collection
    {
        return self::consulta($lugar, false)?->reorder()->distinct()->pluck('presupuesto_id') ?? collect();
    }

    /** ¿Tiene partidas con APU, de las que se eligen los insumos? */
    public static function eligeInsumos(Empleado $lugar): bool
    {
        return self::consulta($lugar)?->whereHas('presupuesto', fn ($q) => self::sinTym($q))->exists() ?? false;
    }

    /**
     * Las partidas que puede pedir: las que se valorizan, cada obra seguida de sus adicionales.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public static function partidas(Empleado $lugar): Collection
    {
        $partidas = self::consulta($lugar)?->with(['apu.recursos', 'presupuesto.proyecto:id,codigo,nombre,proyecto_padre_id'])->get() ?? collect();
        $grupos = self::grupos($partidas->pluck('presupuesto_id')->unique()->values());
        $unidades = self::unidades($lugar->empresa_id);

        return $partidas
            ->sortBy(fn (PresupuestoPartida $p) => [$p->presupuesto->proyecto->proyecto_padre_id ?? $p->presupuesto->proyecto->id, $p->presupuesto->proyecto->proyecto_padre_id !== null, $p->presupuesto_id, $p->orden])->values()
            ->map(fn (PresupuestoPartida $p) => self::partidaVista($p) + ['tiene_apu' => $p->apu !== null, 'recursos' => self::recursos($p, $unidades)->values(),
                'grupo' => $grupos->get($p->presupuesto_id.'|'.explode('.', (string) $p->item, 2)[0])]);
    }

    /** El grupo de partida (la fila de primer nivel) por «presupuesto|número». @return Collection<string, string> */
    private static function grupos(Collection $presupuestos): Collection
    {
        return PresupuestoPartida::whereIn('presupuesto_id', $presupuestos)->where('es_titulo', true)->where('item', 'not like', '%.%')->get(['presupuesto_id', 'item', 'descripcion'])
            ->mapWithKeys(fn (PresupuestoPartida $p) => [$p->presupuesto_id.'|'.$p->item => trim($p->item.' '.$p->descripcion)]);
    }

    public static function partida(Empleado $lugar, int $id): ?PresupuestoPartida
    {
        return self::consulta($lugar)?->with('presupuesto.proyecto:id,codigo,nombre,proyecto_padre_id')->find($id);
    }

    public static function partidaVista(PresupuestoPartida $p): array
    {
        $tym = $p->presupuesto->esTym();

        return $p->only(['id', 'item', 'descripcion', 'unidad', 'metrado', 'centro_costo']) + ['proyecto' => $p->presupuesto->proyecto->codigo,
            'proyecto_nombre' => $p->presupuesto->proyecto->nombre, 'tym' => $tym, 'reembolsable' => $tym && Presupuesto::esReembolsable($p->unidad)];
    }

    /**
     * Los insumos de la partida con lo previsto y lo ya pedido, y las filas con
     * que se piden: las de su complemento o, si no tiene, la del propio APU.
     *
     * @return Collection<string, array<string, mixed>> por clave del insumo
     */
    public static function insumos(PresupuestoPartida $partida, int $empresaId): Collection
    {
        $pedidos = self::pedidos([$partida->id]);
        $unidades = self::unidades($empresaId);
        $insumos = ApuComplemento::dePartida($partida)->whereNotNull('necesita')->keyBy(fn ($x) => ApuComplemento::clave($x['insumo'], $x['unidad']));
        $materiales = self::materiales($empresaId, $insumos->flatMap(fn ($x) => [$x['insumo'], ...array_column($x['items'], 'descripcion')]));

        return $insumos->map(function (array $x, string $clave) use ($pedidos, $partida, $unidades, $materiales) {
            $suyos = $pedidos->where('insumo_clave', $clave);
            $filas = $x['items']
                ? collect($x['items'])->map(fn ($i) => ['compra_clave' => ApuComplemento::clave($i['descripcion'], $i['unidad_compra']), 'descripcion' => $i['descripcion'],
                    'unidad' => $i['unidad_compra'], 'equivale' => $i['equivale'], 'cantidad' => $i['cantidad']])
                    // La misma compra escrita en dos filas se pide en una sola (con la equivalencia de la primera).
                    ->groupBy('compra_clave')->map(fn ($g) => $g->count() === 1 ? $g[0] : ['cantidad' => bcdiv($g->reduce(fn ($s, $f) => bcadd($s, bcmul($f['cantidad'], $f['equivale'], 10), 10), '0'), $g[0]['equivale'], 4)] + $g[0])->values()
                : collect([['compra_clave' => null, 'descripcion' => $x['insumo'], 'unidad' => $x['unidad'], 'equivale' => '1.000000', 'cantidad' => $x['necesita']]]);

            return [
                'partida_id' => $partida->id,
                'clave' => $clave,
                'insumo' => $x['insumo'],
                'unidad' => $x['unidad'],
                'necesita' => $x['necesita'],
                'previsto' => self::previsto($x),
                'detalle' => $x['detalle'],
                'referencia' => $x['referencia'],
                'detalle_de' => $x['detalle_de'],
                'reemplazado' => $x['reemplazado'],
                'pedido' => self::sumar($suyos, 'en_apu'),
                'filas' => $filas->map(function (array $f) use ($suyos, $unidades, $materiales) {
                    $unidad = self::unidad($unidades, $f['unidad']);
                    $m = $unidad ? $materiales->get(ApuComplemento::clave($f['descripcion'], ''))?->where('unidad_medida_id', $unidad->id) : null;

                    return $f + [
                        'pedido' => self::sumar($suyos->where('compra_clave', $f['compra_clave']), 'cantidad'),
                        'unidad_medida_id' => $unidad?->id,
                        // Solo si en el catálogo hay uno, y uno solo, con ese nombre y esa unidad.
                        'material' => $m?->count() === 1 ? ['id' => $m->first()->id, 'codigo' => $m->first()->subcodigo ?: $m->first()->codigo,
                            'descripcion' => BuscadorMateriales::descripcionDe($m->first()), 'unidad' => $unidad->nombre, 'unidad_medida_id' => $unidad->id] : null,
                    ];
                })->all(),
            ];
        });
    }

    /** Las que se pueden elegir en un requerimiento. */
    public static function unidades(int $empresaId): Collection
    {
        return UnidadMedida::where('empresa_id', $empresaId)->where('activo', true)->orderBy('id')->get();
    }

    public static function claveRecurso(ApuRecurso $r): string
    {
        return $r->tipo.'|'.ApuComplemento::clave($r->descripcion, $r->unidad);
    }

    /**
     * Los detalles sin precio del APU que no son materiales y de qué recurso es
     * cada uno: lo que se pide, compra o trabaja con ellos cuenta en él.
     *
     * @return Collection<string, array{tipo: string, descripcion: string, unidad: string, cantidad: string, de: ?string, original: ?ApuRecurso}> por clave
     */
    public static function detalles(PresupuestoPartida $partida): Collection
    {
        [$detalles, $originales] = ($partida->apu?->recursos ?? collect())->where('tipo', '<>', 'material')->partition('detalle', true);
        $originales = $originales->keyBy(fn (ApuRecurso $r) => self::claveRecurso($r));

        return $detalles->groupBy(fn (ApuRecurso $r) => self::claveRecurso($r))->diffKeys($originales)->map(function (Collection $rs) use ($originales) {
            $de = $rs->map(fn (ApuRecurso $r) => $r->tipo.'|'.$r->detalle_de)->first(fn (string $k) => $originales->has($k));

            return $rs[0]->only(['tipo', 'descripcion', 'unidad']) + ['cantidad' => $rs->reduce(fn (string $s, ApuRecurso $r) => bcadd($s, $r->cantidad ?? '0', 4), '0'), 'de' => $de, 'original' => $originales->get($de ?? '')];
        });
    }

    /**
     * Los subcontratos, equipos y herramientas del APU, sin precios. Lo que está
     * en % de la mano de obra no tiene cantidad prevista ni unidad. El que tiene
     * detalle no se pide (`reemplazado`): se piden sus detalles, que van debajo.
     *
     * @return Collection<string, array<string, mixed>> por clave
     */
    public static function recursos(PresupuestoPartida $partida, Collection $unidades): Collection
    {
        $detalles = self::detalles($partida)->whereIn('tipo', self::POR_MONTO);
        $recursos = ($partida->apu?->recursos ?? collect())->whereIn('tipo', self::POR_MONTO)->where('detalle', false)->groupBy(fn (ApuRecurso $r) => self::claveRecurso($r))
            ->map(function (Collection $rs, string $clave) use ($partida, $unidades, $detalles) {
                $porcentaje = Apu::esPorcentaje($rs[0]->unidad);

                return ['clave' => $clave, 'tipo' => $rs[0]->tipo, 'recurso' => $rs[0]->descripcion, 'unidad' => $porcentaje ? null : $rs[0]->unidad,
                    'previsto' => $porcentaje ? null : Apu::redondear(bcmul($rs->reduce(fn (string $s, ApuRecurso $r) => bcadd($s, $r->cantidad, 8), '0'), $partida->metrado ?? '0', 12), 4),
                    'unidad_medida_id' => $porcentaje ? null : self::unidad($unidades, $rs[0]->unidad)?->id,
                    'detalle' => false, 'detalle_de' => null, 'referencia' => null, 'reemplazado' => $detalles->contains('de', $clave)];
            });
        $filas = $detalles->map(fn (array $d, string $clave) => ['clave' => $clave, 'tipo' => $d['tipo'], 'recurso' => $d['descripcion'], 'unidad' => $d['unidad'], 'previsto' => null,
            'unidad_medida_id' => self::unidad($unidades, $d['unidad'])?->id, 'detalle' => true, 'detalle_de' => $d['original']?->descripcion, 'referencia' => bccomp($d['cantidad'], '0', 4) > 0 ? $d['cantidad'] : null, 'reemplazado' => false]);
        $sueltos = $filas->filter(fn ($f, $clave) => $detalles[$clave]['de'] === null);

        // Cada uno con sus detalles debajo.
        return $recursos->flatMap(fn (array $r, string $clave) => [$clave => $r] + $filas->filter(fn ($f, $k) => $detalles[$k]['de'] === $clave)->all())->union($sueltos)
            ->sortBy(fn (array $r) => array_search($r['tipo'], self::POR_MONTO, true));
    }

    /** Los recursos de la partida con lo que ya se pidió para cada uno, para no pedirlo dos veces. */
    public static function recursosConPedidos(PresupuestoPartida $partida, int $empresaId): Collection
    {
        $pedidos = DB::query()->fromSub(RequerimientoItemReparto::cargas(), 'c')->join('requerimiento_items as i', 'i.id', '=', 'c.requerimiento_item_id')->join('requerimientos as r', 'r.id', '=', 'i.requerimiento_id')
            ->leftJoin('unidades_medida as u', 'u.id', '=', 'i.unidad_medida_id')
            ->where('c.presupuesto_partida_id', $partida->id)->whereNotNull('c.recurso_clave')->whereNotIn('r.estado', self::NO_CUENTAN)->orderBy('i.id')
            ->get(['c.recurso_clave', 'c.cantidad', 'i.descripcion', 'u.abreviatura as unidad', 'r.correlativo', 'r.codigo_area', 'r.anio'])->groupBy('recurso_clave');

        return self::recursos($partida, self::unidades($empresaId))->map(fn (array $x, string $clave) => $x + ['pedidos' => ($pedidos[$clave] ?? collect())
            ->map(fn (object $l) => ['requerimiento' => ControlGasto::numeroRequerimiento($l), 'descripcion' => $l->descripcion, 'cantidad' => $l->cantidad, 'unidad' => $l->unidad])->values()]);
    }

    /** Hasta cuánto se puede pedir sin aviso: lo del APU, o lo que cubre su complemento si es más (se compra por unidades enteras). */
    public static function previsto(array $insumo): string
    {
        return $insumo['necesita'] !== null && bccomp($insumo['cubre'], $insumo['necesita'], 4) > 0 ? $insumo['cubre'] : ($insumo['necesita'] ?? '0.0000');
    }

    /**
     * Lo pedido de esas partidas en todos los requerimientos, menos los rechazados y anulados (sin el redondeo de lo repartido).
     *
     * @param  iterable<int, int>  $partidas
     * @return Collection<int, object> presupuesto_partida_id, insumo_clave, compra_clave, cantidad, en_apu
     */
    public static function pedidos(iterable $partidas): Collection
    {
        return DB::query()->fromSub(RequerimientoItemReparto::cargas(), 'c')->join('requerimiento_items as i', 'i.id', '=', 'c.requerimiento_item_id')->join('requerimientos as r', 'r.id', '=', 'i.requerimiento_id')
            ->whereIn('c.presupuesto_partida_id', $partidas)->whereNotNull('c.insumo_clave')->whereNotIn('r.estado', self::NO_CUENTAN)
            ->groupBy('c.presupuesto_partida_id', 'c.insumo_clave', 'c.compra_clave')
            ->selectRaw('c.presupuesto_partida_id, c.insumo_clave, c.compra_clave, SUM(c.necesita) AS cantidad, ROUND(SUM(c.necesita * c.equivale), 4) AS en_apu')->get();
    }

    /** @param  Collection<int, object>  $pedidos */
    public static function sumar(Collection $pedidos, string $campo): string
    {
        return $pedidos->reduce(fn ($s, $p) => bcadd($s, $p->{$campo}, 4), '0.0000');
    }

    /** La unidad del sistema que corresponde a como está escrita en el APU, o null. */
    public static function unidad(Collection $unidades, string $escrita): ?UnidadMedida
    {
        $u = ApusExcel::unidad($escrita);
        $u = self::UNIDADES[$u] ?? $u;

        return $unidades->first(fn (UnidadMedida $x) => ApusExcel::unidad($x->abreviatura) === $u) ?? $unidades->first(fn (UnidadMedida $x) => ApusExcel::unidad($x->nombre) === $u);
    }

    /** La unidad con que está en el APU: la del sistema (aunque esté inactiva) o, si no existe, la agrega a las de la empresa. */
    public static function unidadDelApu(int $empresaId, string $escrita): UnidadMedida
    {
        $todas = fn () => UnidadMedida::where('empresa_id', $empresaId)->orderByDesc('activo')->orderBy('id')->get();
        if ($unidad = self::unidad($unidades = $todas(), $escrita)) {
            return $unidad;
        }
        $nombre = mb_strtoupper(trim($escrita));
        $base = substr(preg_replace('/[^A-Z0-9]/', '', strtoupper(Str::ascii($nombre))), 0, 7) ?: 'UM';
        for ($abreviatura = $base, $n = 2; $unidades->contains('abreviatura', $abreviatura); $n++) {
            $abreviatura = $base.$n;
        }
        // Si otro la creó a la vez, queda la suya.
        UnidadMedida::query()->insertOrIgnore(['empresa_id' => $empresaId, 'nombre' => $nombre, 'abreviatura' => $abreviatura, 'activo' => true, 'created_at' => now(), 'updated_at' => now()]);

        return self::unidad($todas(), $escrita) ?? UnidadMedida::where('empresa_id', $empresaId)->where('nombre', $nombre)->firstOrFail();
    }

    /**
     * Anota en cada ítem (y en cada partida de los repartidos) cuánto pasa lo previsto, contando lo ya pedido y los
     * ítems anteriores del mismo requerimiento. Llamarlo dentro de la
     * transacción que lo crea: bloquea las partidas para que dos pedidos a la
     * vez se cuenten entre sí.
     */
    public static function anotarExcesos(array $items): array
    {
        $ids = collect($items)->flatMap(fn (array $i) => $i['repartos'] ?? [$i])->whereNotNull('insumo_clave')->pluck('presupuesto_partida_id')->unique()->sort()->values();
        if ($ids->isEmpty()) {
            return $items;
        }
        $partidas = PresupuestoPartida::whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()
            ->mapWithKeys(fn ($p) => [$p->id => ApuComplemento::dePartida($p)->keyBy(fn ($x) => ApuComplemento::clave($x['insumo'], $x['unidad']))]);
        $van = [];
        foreach (self::pedidos($ids) as $p) {
            $k = $p->presupuesto_partida_id.'|'.$p->insumo_clave;
            $van[$k] = bcadd($van[$k] ?? '0', $p->en_apu, 4);
        }
        $anotar = function (array &$i) use (&$van, $partidas) {
            if (($i['insumo_clave'] ?? null) === null) {
                return;
            }
            $k = $i['presupuesto_partida_id'].'|'.$i['insumo_clave'];
            $insumo = $partidas[$i['presupuesto_partida_id']][$i['insumo_clave']] ?? null;
            $este = bcmul(sprintf('%.3F', $i['necesita'] ?? $i['cantidad']), $i['equivale'], 4);
            $van[$k] = bcadd($van[$k] ?? '0', $este, 4);
            $pasa = bcsub($van[$k], $insumo ? self::previsto($insumo) : '0', 4);
            // Las cantidades se piden con 3 decimales: menos de una milésima es solo redondeo. Lo que es solo detalle no tiene tope.
            if (! ($insumo['detalle'] ?? false) && bccomp($pasa, '0.001', 4) >= 0) {
                $i['excede'] = bccomp($pasa, $este, 4) > 0 ? $este : $pasa;
            }
        };
        foreach ($items as &$i) {
            if (! isset($i['repartos'])) {
                $anotar($i);

                continue;
            }
            foreach ($i['repartos'] as &$parte) {
                $anotar($parte);
            }
            unset($parte);
        }
        unset($i);

        return $items;
    }

    /**
     * Cuánto le toca a cada partida de lo que se compra: lo que pidió más su
     * parte, en proporción, de lo que se redondeó. Null si el total no es la
     * suma de lo pedido ni un redondeo a la unidad siguiente.
     *
     * @param  list<int>  $pedido  en milésimas
     * @return list<int>|null en milésimas
     */
    public static function repartir(array $pedido, int $total): ?array
    {
        $suma = array_sum($pedido);
        $sobra = $total - $suma;
        if ($suma <= 0 || $sobra < 0 || ($sobra > 0 && $total > intdiv($suma + 999, 1000) * 1000)) {
            return null;
        }
        $va = $dado = 0;

        return array_map(function (int $p) use (&$va, &$dado, $sobra, $suma) {
            $hasta = (int) round($sobra * (($va += $p) / $suma));
            [$suya, $dado] = [$hasta - $dado, $hasta];

            return $p + $suya;
        }, $pedido);
    }

    private static function esDeEsasAreas(Empleado $lugar): bool
    {
        return $lugar->proyecto_id !== null && $lugar->area?->tipo === Area::TIPO_PROYECTO && in_array($lugar->area->nombre, self::AREAS, true);
    }

    /** Las que se pueden elegir (solo de presupuestos conformes; con $conformes = false, solo las de borradores); en TYM, además, que se compren y no se hayan quitado (cantidad en 0). Null si desde ese lugar no se carga a partidas. Con $configurado = false, sin mirar lo que cerró el gerente. */
    private static function consulta(Empleado $lugar, bool $conformes = true, bool $configurado = true): ?Builder
    {
        $soloTym = ! self::esDeEsasAreas($lugar);
        $siempre = ! $soloTym || PedidoPorGasto::esAdministradorCorporativo($lugar) || PedidoPorGasto::esDeObra($lugar);
        if (! $siempre && ! ($configurado && QuienPide::suyas($lugar))) {
            return null;
        }
        $suyas = fn (Builder $x) => $x->when($soloTym, fn ($q) => $q->whereHas('presupuesto', fn ($w) => $w->where('tipo_contrato', Presupuesto::TYM)));

        return PresupuestoPartida::where('es_titulo', false)->where('valoriza', true)
            ->whereHas('presupuesto', fn ($q) => $q->where('empresa_id', $lugar->empresa_id)->whereNull('base_fijada_en', 'and', $conformes)
                ->when($lugar->obraDelPedido(), fn ($q, $obra) => $q->where(fn ($w) => $w->where('proyecto_id', $obra)
                    ->orWhereIn('proyecto_id', Proyecto::where('proyecto_padre_id', $obra)->select('id')))))
            ->where(fn ($q) => $q->whereHas('presupuesto', fn ($w) => self::sinTym($w))
                ->orWhere(fn ($w) => $w->where('se_compra', true)->where(fn ($x) => $x->whereNull('precio')->orWhere('parcial', '>', 0))))
            ->when($configurado, fn ($q) => QuienPide::filtrar($q, $lugar, QuienPide::PARTIDA, $siempre ? $suyas : null), $suyas);
    }

    private static function sinTym(Builder $presupuestos): Builder
    {
        return $presupuestos->where(fn ($q) => $q->whereNull('tipo_contrato')->orWhere('tipo_contrato', '<>', Presupuesto::TYM));
    }

    /** Los del catálogo con alguno de esos nombres, agrupados por nombre comparable. */
    private static function materiales(int $empresaId, Collection $nombres): Collection
    {
        $nombres = $nombres->map(fn ($n) => mb_strtoupper($n))->unique()->values();

        return Material::where('empresa_id', $empresaId)->where('activo', true)
            ->where(fn ($q) => $q->where(fn ($w) => $w->whereIn('descripcion', $nombres)->whereNull('descripcion_especifica'))->orWhereIn('descripcion_especifica', $nombres))->get()
            ->groupBy(fn (Material $m) => ApuComplemento::clave($m->descripcion_especifica ?: $m->descripcion, ''));
    }
}
