<?php

namespace App\Services;

use App\Models\Apu;
use App\Models\ApuComplemento;
use App\Models\ApuRecurso;
use App\Models\Cronograma;
use App\Models\PresupuestoPartida;
use App\Models\Proyecto;
use App\Models\ReporteDiario;
use App\Models\RequerimientoItemReparto;
use App\Models\ValeSalida;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Los insumos consumidos y las herramientas usadas en cada partida del reporte
 * diario. Al lado de lo que consumió, Producción ve lo que da el APU y lo que
 * el almacén le entregó con vales para esa partida: la diferencia es el saldo
 * en campo. Es control: no mueve el stock (ya bajó con el vale) y nunca lleva
 * precios. Las horas de mano de obra y equipos están en ReportesDiarios.
 */
class ConsumoReporteDiario
{
    public const MAX_HERRAMIENTAS = 100;

    /**
     * Los insumos de cada partida: los de su APU y, sin ser obligatorios, los
     * que se le entregaron o consumió sin estar en él. `cantidad` es por unidad
     * de metrado. Lo entregado y lo consumido otros días es a la fecha de hoy,
     * no a la del reporte: un vale se puede registrar después. Con $hasta, solo
     * cuenta hasta ese día: así un documento sale igual cuando se descargue.
     *
     * @param  Collection<int, PresupuestoPartida>  $partidas  con apu.recursos
     * @return Collection<int, Collection<string, array<string, mixed>>> por partida y clave
     */
    public static function insumos(Proyecto $proyecto, Collection $partidas, ?ReporteDiario $reporte, ?string $hasta = null): Collection
    {
        $delApu = $partidas->keyBy('id')->map(fn (PresupuestoPartida $p) => self::delApu($p));
        $entregado = self::entregado($proyecto, $delApu, $hasta);
        $consumido = DB::table('reporte_diario_insumos as x')->join('reportes_diarios as r', 'r.id', '=', 'x.reporte_diario_id')
            ->where('r.proyecto_id', $proyecto->id)->where('x.tipo', 'material')->when($hasta, fn ($q) => $q->whereDate('r.fecha', '<=', $hasta))->groupBy('x.presupuesto_partida_id', 'x.clave')
            ->selectRaw('x.presupuesto_partida_id p, x.clave, MIN(x.descripcion) descripcion, MIN(x.unidad) unidad, COALESCE(SUM(x.cantidad) FILTER (WHERE r.id <> ?), 0) otros', [$reporte?->id ?? 0])->get()->groupBy('p');

        return $delApu->map(function (Collection $insumos, int $id) use ($entregado, $consumido) {
            $vales = $entregado[$id] ?? collect();
            $dias = ($consumido[$id] ?? collect())->keyBy('clave');
            $fuera = fn ($x) => ['clave' => $x->clave, 'descripcion' => $x->descripcion, 'unidad' => $x->unidad, 'cantidad' => null, 'apu_partida' => null, 'detalle_de' => null, 'reemplazado' => false, 'en_apu' => false];

            return $insumos->union($vales->map($fuera))->union($dias->map($fuera))->map(fn (array $x, string $clave) => $x + [
                'obligatorio' => $x['en_apu'] && ! $x['reemplazado'],
                'entregado' => $vales[$clave]->cantidad ?? '0.000', 'vales' => collect($vales[$clave]->vales ?? [])->map(fn ($c, $n) => ['numero' => (string) $n, 'cantidad' => $c])->values()->all(), 'otros_dias' => bcadd($dias[$clave]->otros ?? '0', '0', 3),
            ]);
        });
    }

    /** @return Collection<string, array<string, mixed>> por clave, en el orden del APU */
    private static function delApu(PresupuestoPartida $p): Collection
    {
        $materiales = ($p->apu?->recursos ?? collect())->filter(fn (ApuRecurso $r) => $r->tipo === 'material' && ! Apu::esPorcentaje($r->unidad))->groupBy(fn (ApuRecurso $r) => ApuComplemento::clave($r->descripcion, $r->unidad));
        $originales = $materiales->filter(fn (Collection $rs) => $rs->contains('detalle', false));
        // El que tiene detalles se compra, y se consume, por ellos.
        $conDetalle = $materiales->diffKeys($originales)->flatten(1)->pluck('detalle_de')->filter()->flip();

        return $materiales->map(function (Collection $rs, string $clave) use ($p, $originales, $conDetalle) {
            $detalle = ! $originales->has($clave);
            $suma = $rs->where('detalle', $detalle)->reduce(fn (string $s, ApuRecurso $r) => bcadd($s, $r->cantidad, 8), '0');

            return ['clave' => $clave, 'descripcion' => $rs[0]->descripcion, 'unidad' => $rs[0]->unidad,
                'cantidad' => $detalle ? null : $suma,
                // Para toda la partida: el detalle ya se escribió así en el APU.
                'apu_partida' => $detalle ? $suma : ($p->metrado === null ? null : Apu::redondear(bcmul($suma, (string) $p->metrado, 12), 4)),
                'detalle_de' => $detalle ? ($originales[$rs->pluck('detalle_de')->filter()->first() ?? ''][0]->descripcion ?? null) : null,
                'reemplazado' => ! $detalle && $conDetalle->has($clave), 'en_apu' => true];
        });
    }

    /**
     * Lo entregado con vales no retornables, en la unidad del insumo. Se
     * reconoce por el requerimiento del que salió o, si no, por su nombre y unidad.
     *
     * @param  Collection<int, Collection<string, array<string, mixed>>>  $delApu
     * @return Collection<int, Collection<string, object>>
     */
    private static function entregado(Proyecto $proyecto, Collection $delApu, ?string $hasta = null): Collection
    {
        $entregada = $hasta === null ? DB::raw('i.cantidad_entregada')
            : DB::raw('(SELECT COALESCE(SUM(di.cantidad), 0) FROM vale_salida_despacho_items di JOIN vale_salida_despachos de ON de.id = di.vale_salida_despacho_id WHERE di.vale_salida_item_id = i.id AND de.fecha <= '.DB::getPdo()->quote($hasta).')');
        $items = DB::table('vale_salida_items as i')->join('vales_salida as v', 'v.id', '=', 'i.vale_salida_id')->join('unidades_medida as u', 'u.id', '=', 'i.unidad_medida_id')
            ->where('v.proyecto_id', $proyecto->id)->where('v.tipo', ValeSalida::NO_RETORNABLE)->whereNotNull('i.presupuesto_partida_id')->where($entregada, '>', 0)->orderBy('v.anio')->orderBy('v.correlativo')->orderBy('i.id')
            ->get(['v.correlativo', 'v.anio', 'i.presupuesto_partida_id as partida', 'i.requerimiento_item_id', 'i.descripcion', DB::raw($entregada->getValue(DB::getQueryGrammar()).' AS cantidad_entregada'), 'u.id as unidad_id', 'u.nombre as unidad']);
        if ($items->isEmpty()) {
            return collect();
        }
        $cargas = DB::query()->fromSub(RequerimientoItemReparto::cargas(), 'c')->whereIn('requerimiento_item_id', $items->pluck('requerimiento_item_id')->filter()->unique())
            ->whereNotNull('insumo_clave')->get(['requerimiento_item_id', 'presupuesto_partida_id', 'insumo_clave', 'insumo', 'insumo_unidad', 'equivale'])->groupBy(fn ($c) => "{$c->requerimiento_item_id}|{$c->presupuesto_partida_id}");
        $unidades = PedidoPorPartida::unidades($proyecto->empresa_id);
        $van = [];
        foreach ($items as $i) {
            // Pedido para otra partida: es el mismo insumo si también está en el APU de esta.
            $c = $cargas["{$i->requerimiento_item_id}|{$i->partida}"][0] ?? $cargas->flatten(1)->first(fn ($x) => $x->requerimiento_item_id === $i->requerimiento_item_id && ($delApu[$i->partida] ?? collect())->has($x->insumo_clave));
            $x = $c ? null : ($delApu[$i->partida] ?? collect())->first(fn ($x) => ApuComplemento::clave($x['descripcion'], '') === ApuComplemento::clave($i->descripcion, '')
                && PedidoPorPartida::unidad($unidades, $x['unidad'])?->id === $i->unidad_id);
            $clave = $c->insumo_clave ?? $x['clave'] ?? ApuComplemento::clave($i->descripcion, $i->unidad);
            $van[$i->partida][$clave] ??= (object) ['clave' => $clave, 'descripcion' => $c->insumo ?? $x['descripcion'] ?? $i->descripcion, 'unidad' => $c->insumo_unidad ?? $x['unidad'] ?? $i->unidad, 'cantidad' => '0.000', 'vales' => []];
            $esta = $van[$i->partida][$clave];
            $cantidad = Apu::redondear(bcmul($i->cantidad_entregada, $c->equivale ?? '1', 9), 3);
            $esta->cantidad = bcadd($esta->cantidad, $cantidad, 3);
            // De qué vales salió, en la unidad del insumo.
            if ($numero = (new ValeSalida)->forceFill(['correlativo' => $i->correlativo, 'anio' => $i->anio])->numero) {
                $esta->vales[$numero] = bcadd($esta->vales[$numero] ?? '0', $cantidad, 3);
            }
        }

        return collect($van)->map(fn ($x) => collect($x));
    }

    private static function conVale(array $insumo): bool
    {
        return (float) $insumo['entregado'] > 0;
    }

    /** Los vales de un insumo, uno por línea; con su cantidad si son varios. @param  list<array{numero: string, cantidad: string}>  $vales */
    private static function textoVales(array $vales): string
    {
        return implode("\n", array_map(fn ($v) => $v['numero'].(count($vales) > 1 ? ': '.(float) $v['cantidad'] : ''), $vales));
    }

    /**
     * Lo del día para el PDF y el Excel, con el saldo en campo a esa fecha.
     *
     * @return array{insumos: list<array<string, mixed>>, herramientas: list<array<string, mixed>>}
     */
    public static function delDia(Proyecto $proyecto, ReporteDiario $r): array
    {
        $filas = DB::table('reporte_diario_insumos as x')->join('presupuesto_partidas as p', 'p.id', '=', 'x.presupuesto_partida_id')->where('x.reporte_diario_id', $r->id)
            ->orderBy('p.orden')->orderBy('x.orden')->get(['p.id as partida', 'p.item', 'x.tipo', 'x.clave', 'x.descripcion', 'x.unidad', 'x.cantidad_apu', 'x.cantidad']);
        [$materiales, $herramientas] = $filas->partition(fn ($x) => $x->tipo === 'material');
        $cuadro = $materiales->isEmpty() ? collect() : self::insumos($proyecto, PresupuestoPartida::whereIn('id', $materiales->pluck('partida')->unique())->with('apu.recursos')->get(), $r, $r->fecha->toDateString());

        return [
            'insumos' => $materiales->map(function ($x) use ($cuadro) {
                $c = $cuadro[$x->partida][$x->clave];
                $total = bcadd($c['otros_dias'], $x->cantidad, 3);

                return ['item' => $x->item, 'descripcion' => $x->descripcion, 'vales' => self::textoVales($c['vales']), 'unidad' => $x->unidad, 'apu' => $x->cantidad_apu, 'cantidad' => $x->cantidad,
                    'diferencia' => $x->cantidad_apu === null ? null : bcsub($x->cantidad, $x->cantidad_apu, 4), 'entregado' => $c['entregado'], 'total' => $total, 'saldo' => bcsub($c['entregado'], $total, 3)];
            })->values()->all(),
            'herramientas' => $herramientas->map(fn ($x) => ['item' => $x->item, 'nombre' => $x->descripcion, 'cantidad' => $x->cantidad])->values()->all(),
        ];
    }

    /**
     * Lo de un mes, por partida: también sale lo entregado que nadie consumió.
     *
     * @param  Collection<int, int>  $aprobados  reportes aprobados hasta $hasta
     * @param  Collection<int, int>  $delMes  los de ellos que son del mes
     * @return array{insumos: Collection<int, array<string, mixed>>, herramientas: Collection<int, object>}
     */
    public static function delMes(Proyecto $proyecto, Collection $aprobados, Collection $delMes, string $hasta): array
    {
        $partidas = Cronograma::presupuesto($proyecto)->partidas()->where('es_titulo', false)->with('apu.recursos')->orderBy('orden')->get();
        $entregado = self::entregado($proyecto, $partidas->keyBy('id')->map(fn (PresupuestoPartida $p) => self::delApu($p)), $hasta);
        $filas = DB::table('reporte_diario_insumos')->whereIn('reporte_diario_id', $aprobados)->orderBy('reporte_diario_id')->orderBy('orden')->get()->groupBy(['tipo', 'presupuesto_partida_id', 'clave']);
        $suma = fn (Collection $g, string $c, int $d) => $g->reduce(fn ($t, $x) => bcadd($t, $x->$c ?? '0', $d), '0');
        $insumos = $partidas->flatMap(function (PresupuestoPartida $p) use ($filas, $entregado, $delMes, $suma) {
            $usado = $filas['material'][$p->id] ?? collect();

            return $usado->map(fn ($g) => $g[0])->union($entregado[$p->id] ?? [])->map(function ($x, $clave) use ($p, $usado, $entregado, $delMes, $suma) {
                $todo = $usado[$clave] ?? collect();
                $mes = $todo->whereIn('reporte_diario_id', $delMes);

                return ['item' => $p->item, 'partida' => $p->descripcion, 'clave' => $clave, 'descripcion' => $x->descripcion, 'unidad' => $x->unidad,
                    'apu' => $mes->whereNotNull('cantidad_apu')->isEmpty() ? null : $suma($mes, 'cantidad_apu', 4), 'cantidad' => $suma($mes, 'cantidad', 3),
                    'entregado' => $entregado[$p->id][$clave]->cantidad ?? '0', 'total' => $suma($todo, 'cantidad', 3)];
            })->values();
        });
        $herramientas = $partidas->flatMap(fn (PresupuestoPartida $p) => ($filas['herramienta'][$p->id] ?? collect())->map(fn ($g) => $g->whereIn('reporte_diario_id', $delMes))->reject->isEmpty()
            ->map(fn ($g) => ['item' => $p->item, 'partida' => $p->descripcion, 'nombre' => $g->first()->descripcion, 'dias' => $g->count(), 'mayor' => $g->max(fn ($x) => (float) $x->cantidad)])->values());

        return ['insumos' => $insumos->values(), 'herramientas' => $herramientas->values()];
    }

    /** Lo guardado de una partida. @param  Collection<int, object>  $filas */
    public static function vista(Collection $filas): array
    {
        return [
            'insumos' => $filas->where('tipo', 'material')->map(fn ($x) => ['clave' => $x->clave, 'descripcion' => $x->descripcion, 'unidad' => $x->unidad, 'apu' => $x->cantidad_apu, 'cantidad' => $x->cantidad])->values(),
            'herramientas' => $filas->where('tipo', 'herramienta')->map(fn ($x) => ['nombre' => $x->descripcion, 'cantidad' => $x->cantidad])->values(),
        ];
    }

    /**
     * Lo escrito en una partida, limpio. Solo se consume lo que el almacén entregó con vales para ella: sin vale no se acepta
     * ni en borrador, y no se puede enviar más de lo entregado. Al enviar, cada insumo del APU lleva su cantidad (0 si no se
     * usó; sin vale es 0 solo); las herramientas son opcionales.
     *
     * @param  Collection<string, array<string, mixed>>  $suyos  de insumos()
     * @return array{0: list<array<string, mixed>>, 1: ?string} las filas y el error
     */
    public static function revisar(PresupuestoPartida $p, string $metrado, mixed $insumos, mixed $herramientas, Collection $suyos, bool $enviar, bool $todos = true): array
    {
        $texto = fn (mixed $x, string $campo) => is_array($x) && is_scalar($x[$campo] ?? null) ? trim((string) $x[$campo]) : '';
        $van = [];
        foreach (is_array($insumos) ? $insumos : [] as $x) {
            [$clave, $n] = [$texto($x, 'clave'), $texto($x, 'cantidad')];
            if ($n === '') {
                continue;
            }
            $r = $suyos[$clave] ?? null;
            if (! $r || isset($van[$clave])) {
                return [[], 'hay un insumo que no está en el APU ni se entregó con vales para esta partida. Vuelve a cargar la página.'];
            }
            if (! preg_match('/^\d{1,9}(\.\d{1,3})?$/D', $n)) {
                return [[], "la cantidad de {$r['descripcion']} debe ser un número, con 3 decimales como máximo."];
            }
            if ((float) $n > 0 && ! self::conVale($r)) {
                return [[], "{$r['descripcion']} no tiene vale entregado para esta partida: no se puede consumir."];
            }
            $total = bcadd($r['otros_dias'], $n, 3);
            if ($enviar && (float) $n > 0 && bccomp($total, $r['entregado'], 3) > 0) {
                return [[], "de {$r['descripcion']} se entregó con vales ".(float) $r['entregado'].' y con lo de hoy se habrá consumido '.(float) $total.'. Corrige la cantidad o pide otro vale.'];
            }
            $van[$clave] = $n;
        }
        if ($enviar && $todos) {
            $van += $suyos->filter(fn ($r) => $r['obligatorio'] && ! self::conVale($r))->map(fn () => '0')->all();
        }
        $faltan = $suyos->filter(fn ($r, $clave) => $r['obligatorio'] && ! isset($van[$clave]))->map(fn ($r) => "{$r['descripcion']} ({$r['unidad']})");
        if ($enviar && $todos && $faltan->isNotEmpty()) {
            return [[], "falta lo consumido de {$faltan->implode(', ')}. Si no se usó, escribe 0."];
        }
        $filas = $suyos->intersectByKeys($van)->map(fn ($r, $clave) => ['tipo' => 'material', 'clave' => $clave, 'descripcion' => $r['descripcion'], 'unidad' => $r['unidad'],
            'cantidad_apu' => isset($r['cantidad']) ? Apu::redondear(bcmul($r['cantidad'], $metrado, 12), 4) : null, 'cantidad' => $van[$clave]])->values()->all();

        $usadas = [];
        foreach (is_array($herramientas) ? $herramientas : [] as $x) {
            [$nombre, $n] = [mb_strtoupper(preg_replace('/\s+/u', ' ', $texto($x, 'nombre'))), $texto($x, 'cantidad')];
            if ($nombre === '' && $n === '') {
                continue;
            }
            if ($nombre === '' || mb_strlen($nombre) > 100) {
                return [[], $nombre === '' ? 'escribe el nombre de la herramienta.' : 'el nombre de una herramienta es muy largo (máximo 100 letras).'];
            }
            if (! preg_match('/^\d{1,5}(\.\d{1,2})?$/D', $n) || (float) $n <= 0) {
                return [[], "escribe cuántas se usaron de {$nombre}: un número mayor que cero."];
            }
            $clave = ApuComplemento::clave($nombre, 'UND');
            if (isset($usadas[$clave])) {
                return [[], "la herramienta {$nombre} está repetida."];
            }
            $usadas[$clave] = ['tipo' => 'herramienta', 'clave' => $clave, 'descripcion' => $nombre, 'unidad' => 'UND', 'cantidad_apu' => null, 'cantidad' => $n];
        }
        if (count($usadas) > self::MAX_HERRAMIENTAS) {
            return [[], 'hay demasiadas herramientas (máximo '.self::MAX_HERRAMIENTAS.').'];
        }

        return [array_map(fn ($r, $i) => $r + ['presupuesto_partida_id' => $p->id, 'orden' => $i + 1], $todas = [...$filas, ...array_values($usadas)], array_keys($todas)), null];
    }
}
