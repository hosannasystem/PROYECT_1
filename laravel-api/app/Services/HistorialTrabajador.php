<?php

namespace App\Services;

use App\Models\AccionTrabajador;
use App\Models\Empleado;
use App\Models\FichaTrabajador;
use App\Models\Proyecto;
use App\Models\RrhhIndicador;
use App\Models\RrhhLeyendaTareo;
use App\Models\Tareo;
use App\Models\TareoJustificacion;
use App\Models\Trabajador;
use App\Models\TrabajadorRecomendacion;
use App\Models\ValeEntrada;
use App\Models\ValeSalida;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Historial (hoja de vida) de una persona: junta por DNI lo ya registrado en
 * TODAS las obras de la empresa. No guarda nada (salvo la marca, que está en
 * TrabajadorRecomendacion) y no revisa permisos: eso es AccesoHistorial.
 * - Conducta: promedio de TODAS sus acciones, conciliadas o no.
 * - Asistencia: sale del tareo, abierto o cerrado. % = días que asistió entre
 *   los que asistió más las faltas sin justificar; días libres, permisos y
 *   descansos médicos no cuentan ni a favor ni en contra.
 * - Obras: del tareo y de las listas de trabajadores y empleados.
 * - EPP: kardex. Herramientas: vales retornables (como trabajador y como staff). Ficha: requisitos e inducción.
 */
class HistorialTrabajador
{
    /** Letras de la leyenda (por cómo empieza su descripción) que cuentan como asistencia. */
    private const ASISTE = ['ASIST', 'INDUCC', 'TRABAJ', 'PRESENTE', 'LABOR'];

    public const OFICINA = 'Oficina central';

    private const MAX_LINEA = 500;

    /**
     * El resumen de varias personas a la vez (lista de la obra y cabecera).
     *
     * @param  array<int, string>  $dnis
     * @return array<string, array<string, mixed>> por DNI
     */
    public static function resumenes(int $empresaId, array $dnis): array
    {
        $dnis = array_values(array_unique(array_map(strval(...), $dnis)));
        if ($dnis === []) {
            return [];
        }
        $conducta = AccionTrabajador::where('empresa_id', $empresaId)->whereIn('dni', $dnis)->toBase()->groupBy('dni')
            ->selectRaw('dni, COUNT(*) AS acciones, AVG(puntaje) AS promedio, COUNT(*) FILTER (WHERE puntaje <= ?) AS negativas, COUNT(*) FILTER (WHERE conciliado_en IS NULL) AS por_conciliar', [RrhhIndicador::MAX_NEGATIVO])
            ->get()->keyBy('dni');
        $asistencia = self::asistenciaDe($empresaId, $dnis);
        $epp = self::entregasEpp($empresaId, $dnis)->groupBy('k.dni')->selectRaw('k.dni, COUNT(*) AS entregas, MAX(e.fecha) AS ultima')->get()->keyBy('dni');
        $herramientas = self::vales($empresaId, $dnis, true)->groupBy('dni');
        $marcas = TrabajadorRecomendacion::ultimas($empresaId, $dnis);

        $r = [];
        foreach ($dnis as $dni) {
            $c = $conducta->get($dni);
            $h = $herramientas->get($dni, collect());
            $r[$dni] = [
                'conducta' => self::promedio($c?->promedio) + [
                    'acciones' => (int) $c?->acciones, 'positivas' => (int) $c?->acciones - (int) $c?->negativas, 'negativas' => (int) $c?->negativas, 'por_conciliar' => (int) $c?->por_conciliar,
                ],
                'asistencia' => $asistencia[$dni] ?? self::cuentaAsistencia(0, 0, 0),
                'epp' => ['entregas' => (int) $epp->get($dni)?->entregas, 'ultima' => $epp->get($dni)?->ultima],
                'herramientas' => ['pendientes' => $h->count(), 'por_devolver' => round($h->sum('tiene'), 3), 'vencidas' => $h->where('dias_atraso', '>', 0)->count()],
                'marca' => $marcas->get($dni)?->paraPantalla(),
            ];
        }

        return $r;
    }

    /** Promedio con un decimal y su texto y tipo (los del puntaje más cercano). */
    private static function promedio(mixed $v): array
    {
        if ($v === null) {
            return ['promedio' => null, 'texto' => null, 'tipo' => null];
        }
        $p = round((float) $v, 1);
        $n = (int) round($p);

        return ['promedio' => $p, 'texto' => RrhhIndicador::PUNTAJES[$n], 'tipo' => RrhhIndicador::tipoDe($n)];
    }

    // ───────── Conducta ─────────

    public static function conducta(int $empresaId, string $dni): array
    {
        $acciones = AccionTrabajador::where('empresa_id', $empresaId)->where('dni', $dni)->with(['indicador', 'proyecto:id,codigo,nombre'])
            ->orderByDesc('fecha')->orderByDesc('id')->get()->toBase();

        return [
            'por_indicador' => $acciones->groupBy('rrhh_indicador_id')->map(fn ($g) => [
                'indicador' => $g[0]->indicador->nombre, 'orden' => $g[0]->indicador->orden, 'acciones' => $g->count(),
            ] + self::promedio($g->avg('puntaje')))->sortBy('orden')->values()->all(),
            'acciones' => $acciones->map(fn (AccionTrabajador $a) => [
                'id' => $a->id, 'fecha' => $a->fecha->toDateString(), 'obra' => $a->proyecto->codigo, 'indicador' => $a->indicador->nombre,
                'puntaje' => $a->puntaje, 'puntaje_texto' => RrhhIndicador::PUNTAJES[$a->puntaje], 'tipo' => $a->tipo(), 'tipo_texto' => RrhhIndicador::TIPOS[$a->tipo()],
                'observacion' => $a->observacion, 'documento' => $a->documento, 'conciliada' => $a->conciliada(),
                'accion_tomada' => $a->accion_tomada, 'respuesta' => $a->respuesta, 'comentario' => $a->comentario,
                'registrado_nombre' => $a->registrado_nombre, 'registrado_area' => $a->registrado_area,
            ])->all(),
        ];
    }

    // ───────── Asistencia ─────────

    /**
     * Las casillas del tareo de esas personas. El DNI es el actual del
     * trabajador o empleado (el copiado en un tareo cerrado puede ser viejo).
     */
    private static function casillas(int $empresaId, array $dnis): Builder
    {
        return DB::table('tareo_dias as d')
            ->join('tareo_trabajadores as tt', 'tt.id', '=', 'd.tareo_trabajador_id')
            ->join('tareos as ta', 'ta.id', '=', 'tt.tareo_id')
            ->leftJoin('trabajadores as t', 't.id', '=', 'tt.trabajador_id')
            ->leftJoin('empleados as e', 'e.id', '=', 'tt.empleado_id')
            ->leftJoin('tareo_justificaciones as j', 'j.tareo_dia_id', '=', 'd.id')
            ->where('ta.empresa_id', $empresaId)
            ->whereIn(DB::raw('COALESCE(t.dni, e.dni, tt.dni)'), $dnis);
    }

    /** Por persona y día: si asistió, si faltó y si se justificó (si está en dos tareos el mismo día, cuenta un día). */
    private static function diasDe(int $empresaId, array $dnis): Builder
    {
        [$asiste, $falta] = self::letras($empresaId);

        return self::casillas($empresaId, $dnis)->groupByRaw('COALESCE(t.dni, e.dni, tt.dni), d.fecha')
            ->selectRaw("COALESCE(t.dni, e.dni, tt.dni) AS dni, d.fecha, BOOL_OR(d.rrhh_leyenda_tareo_id = ANY(?)) AS asistio,
                BOOL_OR(d.rrhh_leyenda_tareo_id = ANY(?)) AS falto, BOOL_OR(COALESCE(j.estado = 'aceptada', false)) AS justifico", ['{'.implode(',', $asiste).'}', '{'.implode(',', $falta).'}']);
    }

    private const CUENTAS = 'COUNT(*) FILTER (WHERE asistio) AS asistio, COUNT(*) FILTER (WHERE falto AND NOT asistio AND NOT justifico) AS faltas, COUNT(*) FILTER (WHERE justifico AND NOT asistio) AS justificadas';

    /** @return array<string, array<string, mixed>> por DNI */
    private static function asistenciaDe(int $empresaId, array $dnis): array
    {
        return DB::query()->fromSub(self::diasDe($empresaId, $dnis), 'x')->groupBy('dni')->selectRaw('dni, '.self::CUENTAS)->get()
            ->mapWithKeys(fn ($f) => [$f->dni => self::cuentaAsistencia((int) $f->asistio, (int) $f->faltas, (int) $f->justificadas)])->all();
    }

    private static function cuentaAsistencia(int $asistio, int $faltas, int $justificadas): array
    {
        return [
            'asistio' => $asistio, 'faltas' => $faltas, 'justificadas' => $justificadas,
            'porcentaje' => $asistio + $faltas > 0 ? round($asistio * 100 / ($asistio + $faltas), 1) : null,
        ];
    }

    /** @return array{0: array<int, int>, 1: array<int, int>} ids de las letras de asistencia y de falta */
    private static function letras(int $empresaId): array
    {
        $l = RrhhLeyendaTareo::where('empresa_id', $empresaId)->get()->toBase();

        return [
            $l->filter(fn ($x) => Str::startsWith(mb_strtoupper(Str::ascii($x->descripcion)), self::ASISTE))->pluck('id')->values()->all(),
            $l->filter(fn ($x) => TareoJustificacion::esFalta($x))->pluck('id')->values()->all(),
        ];
    }

    /** Mes por mes (el último primero), con los días de cada letra, y el detalle de las faltas. */
    public static function asistencia(int $empresaId, string $dni): array
    {
        $letras = self::casillas($empresaId, [$dni])->join('rrhh_leyenda_tareo as l', 'l.id', '=', 'd.rrhh_leyenda_tareo_id')
            ->groupByRaw("to_char(d.fecha, 'YYYY-MM'), l.id")->orderBy('l.orden')
            ->selectRaw("to_char(d.fecha, 'YYYY-MM') AS mes, l.abreviatura, l.descripcion, COUNT(DISTINCT d.fecha) AS dias, SUM(d.horas) AS horas")->get()->groupBy('mes');
        $abiertos = self::casillas($empresaId, [$dni])->where('ta.estado', '<>', 'cerrado')->selectRaw("DISTINCT to_char(d.fecha, 'YYYY-MM') AS mes")->pluck('mes')->all();
        $meses = DB::query()->fromSub(self::diasDe($empresaId, [$dni]), 'x')->groupByRaw("to_char(fecha, 'YYYY-MM')")->orderByDesc('mes')
            ->selectRaw("to_char(fecha, 'YYYY-MM') AS mes, ".self::CUENTAS)->get();

        return [
            'meses' => $meses->map(fn ($m) => [
                'mes' => $m->mes,
                // El tareo de ese mes todavía puede cambiar.
                'abierto' => in_array($m->mes, $abiertos, true),
                'horas' => round((float) $letras[$m->mes]->sum('horas'), 2),
                'letras' => $letras[$m->mes]->map(fn ($l) => ['abreviatura' => $l->abreviatura, 'descripcion' => $l->descripcion, 'dias' => (int) $l->dias])->values()->all(),
            ] + self::cuentaAsistencia((int) $m->asistio, (int) $m->faltas, (int) $m->justificadas))->all(),
            'faltas' => self::faltas($empresaId, $dni),
        ];
    }

    /** Sus faltas y las que ya le justificaron, la última primero. */
    private static function faltas(int $empresaId, string $dni): array
    {
        [$asiste, $falta] = self::letras($empresaId);

        return self::casillas($empresaId, [$dni])->leftJoin('proyectos as p', 'p.id', '=', 'ta.proyecto_id')->join('rrhh_leyenda_tareo as l', 'l.id', '=', 'd.rrhh_leyenda_tareo_id')
            ->where(fn ($q) => $q->whereIn('d.rrhh_leyenda_tareo_id', $falta)->orWhere('j.estado', 'aceptada'))->whereNotIn('d.rrhh_leyenda_tareo_id', $asiste)
            ->orderByDesc('d.fecha')->get(['d.fecha', 'd.motivo', 'l.descripcion', 'p.codigo as obra', 'j.estado'])->unique('fecha')
            ->map(fn ($f) => [
                'fecha' => $f->fecha, 'letra' => $f->descripcion, 'obra' => $f->obra ?? self::OFICINA, 'motivo' => $f->motivo,
                'justificada' => $f->estado === 'aceptada', 'justificacion' => $f->estado ? TareoJustificacion::ESTADOS[$f->estado] : null,
            ])->values()->all();
    }

    // ───────── Obras ─────────

    /** Dónde estuvo: del tareo y de las listas. Los adicionales van en su proyecto principal. La más reciente primero. */
    public static function obras(int $empresaId, string $dni): array
    {
        [$asiste] = self::letras($empresaId);
        $r = [];
        $sumar = function (?int $proyectoId, ?string $cargo, ?string $desde, ?string $hasta, bool $activo = false, int $dias = 0) use (&$r) {
            $o = $r[$proyectoId ?? 0] ?? ['cargos' => [], 'desde' => null, 'hasta' => null, 'activo' => false, 'dias' => 0];
            if ($cargo && ! in_array($cargo = mb_strtoupper($cargo), $o['cargos'], true)) {
                $o['cargos'][] = $cargo;
            }
            $o['desde'] = collect([$o['desde'], $desde])->filter()->min();
            $o['hasta'] = collect([$o['hasta'], $hasta])->filter()->max();
            $o['activo'] = $o['activo'] || $activo;
            $o['dias'] += $dias;
            $r[$proyectoId ?? 0] = $o;
        };
        $tareo = self::casillas($empresaId, [$dni])->groupBy('ta.proyecto_id', 'tt.cargo')->orderByRaw('MIN(d.fecha)')
            ->selectRaw('ta.proyecto_id, tt.cargo, MIN(d.fecha) AS desde, MAX(d.fecha) AS hasta')->get();
        foreach ($tareo as $t) {
            $sumar($t->proyecto_id, $t->cargo, $t->desde, $t->hasta);
        }
        $dias = self::casillas($empresaId, [$dni])->whereIn('d.rrhh_leyenda_tareo_id', $asiste)->groupBy('ta.proyecto_id')
            ->selectRaw('ta.proyecto_id, COUNT(DISTINCT d.fecha) AS dias')->get();
        foreach ($dias as $t) {
            $sumar($t->proyecto_id, null, null, null, false, (int) $t->dias);
        }
        foreach (Trabajador::where('empresa_id', $empresaId)->where('dni', $dni)->orderBy('id')->get() as $t) {
            $sumar($t->proyecto_id, $t->cargo, null, null, $t->activo);
        }
        foreach (Empleado::where('empresa_id', $empresaId)->where('dni', $dni)->with(['area', 'proyecto:id,proyecto_padre_id'])->orderBy('id')->get() as $e) {
            $sumar($e->proyecto?->proyecto_padre_id ?? $e->proyecto_id, $e->area?->nombre, $e->fecha_ingreso?->toDateString(), $e->fecha_salida?->toDateString(), $e->activo);
        }
        $proyectos = Proyecto::whereIn('id', array_keys($r))->get(['id', 'codigo', 'nombre'])->keyBy('id');

        return collect($r)->map(fn ($o, $id) => [
            'proyecto_id' => $id ?: null, 'codigo' => $id ? $proyectos[$id]->codigo : null, 'nombre' => $id ? $proyectos[$id]->nombre : self::OFICINA,
            'cargos' => $o['cargos'], 'desde' => $o['desde'], 'hasta' => $o['hasta'], 'dias' => $o['dias'], 'activo' => $o['activo'],
        ])->sortBy([['activo', 'desc'], ['hasta', 'desc'], ['desde', 'desc']])->values()->all();
    }

    // ───────── EPP y herramientas ─────────

    private static function entregasEpp(int $empresaId, array $dnis): Builder
    {
        return DB::table('epp_entregas as e')->join('epp_items as i', 'i.id', '=', 'e.epp_item_id')->join('epp_folios as f', 'f.id', '=', 'i.epp_folio_id')
            ->join('epp_kardex as k', 'k.id', '=', 'f.epp_kardex_id')->where('k.empresa_id', $empresaId)->whereIn('k.dni', $dnis);
    }

    public static function epp(int $empresaId, string $dni): array
    {
        return self::entregasEpp($empresaId, [$dni])->join('proyectos as p', 'p.id', '=', 'f.proyecto_id')
            ->orderByDesc('e.fecha')->orderBy('f.numero')->orderBy('i.orden')->orderBy('e.numero')
            ->get(['e.fecha', 'i.descripcion', 'f.numero as folio', 'e.numero as entrega', 'e.condicion', 'e.vale', 'p.codigo as obra'])->map(fn ($x) => (array) $x)->all();
    }

    /** Lo recibido con vales retornables por esas personas, como trabajador o como staff, cada fila con su DNI. */
    private static function vales(int $empresaId, array $dnis, bool $soloPendientes): Collection
    {
        $trabajadores = Trabajador::where('empresa_id', $empresaId)->whereIn('dni', $dnis)->pluck('dni', 'id');
        $empleados = Empleado::where('empresa_id', $empresaId)->whereIn('dni', $dnis)->pluck('dni', 'id');

        return $trabajadores->isEmpty() && $empleados->isEmpty() ? collect()
            : ValeEntrada::pendientesDe(ValeSalida::where('empresa_id', $empresaId), $trabajadores->keys()->all(), $soloPendientes, $empleados->keys()->all())
                ->map(fn ($f) => $f + ['dni' => $f['es_staff'] ? $empleados[$f['empleado_id']] : $trabajadores[$f['trabajador_id']]]);
    }

    /** Todo lo que recibió con vales retornables: lo pendiente primero y luego lo último que recibió. */
    public static function herramientas(int $empresaId, string $dni): array
    {
        return self::vales($empresaId, [$dni], false)
            ->map(fn ($f) => collect($f)->only(['vale_salida_responsable_id', 'vale_numero', 'proyecto', 'area', 'codigo', 'descripcion', 'unidad', 'codigo_inventario',
                'fecha_entrega', 'fecha_devolucion', 'entregado', 'devuelto', 'en_tramite', 'tiene', 'dias_atraso'])->all())
            ->sort(fn ($a, $b) => [$b['tiene'] > 0, $b['fecha_entrega']] <=> [$a['tiene'] > 0, $a['fecha_entrega']])->values()->all();
    }

    // ───────── Ficha ─────────

    /** Requisitos e inducción. Sin $completo (Residente), solo si cumplió. Nunca datos personales. */
    public static function ficha(int $empresaId, string $dni, bool $completo): array
    {
        $f = FichaTrabajador::deDocumento($empresaId, $dni);
        if (! $f) {
            return ['tiene' => false];
        }
        $requisitos = collect($f->requisitos())->where('activo', true);
        $avance = $f->avanceInduccion();
        $r = [
            'tiene' => true,
            'conforme' => $f->revision_estado === 'conforme',
            'requisitos' => ['entregados' => $requisitos->where('recibido', true)->count(), 'total' => $requisitos->count()],
            'induccion' => ['hechas' => $avance['hechas'], 'total' => $avance['total']],
        ];

        return ! $completo ? $r : $r + [
            'revision' => $f->revision(),
            'lista_requisitos' => $requisitos->map(fn ($x) => ['nombre' => $x['nombre'], 'recibido' => $x['recibido'], 'en' => $x['recibido_en']])->values()->all(),
            'lista_induccion' => array_map(fn ($x) => ['area' => $x['nombre'], 'fecha' => $x['fecha']], $f->induccion()),
        ];
    }

    // ───────── Marca y línea de tiempo ─────────

    /** Todas las marcas «Recomendado», la última primero. */
    public static function marcas(int $empresaId, string $dni): array
    {
        return TrabajadorRecomendacion::where('empresa_id', $empresaId)->where('dni', $dni)->orderByDesc('id')->get()->map(fn ($r) => $r->paraPantalla())->all();
    }

    /**
     * Todo en orden de fecha, lo último primero (hasta MAX_LINEA).
     *
     * @return array{data: array<int, array{fecha: string, tema: string, texto: string, detalle: ?string, tono: ?string}>, total: int}
     */
    public static function linea(int $empresaId, string $dni, bool $completo): array
    {
        $lima = fn (string $iso) => CarbonImmutable::parse($iso)->setTimezone(Tareo::ZONA)->toDateString();
        $num = fn (float $n) => rtrim(rtrim(number_format($n, 3, '.', ''), '0'), '.');
        $x = collect();
        $add = fn (?string $fecha, string $tema, string $texto, ?string $detalle = null, ?string $tono = null) => $fecha === null ? null
            : $x->push(['fecha' => $fecha, 'tema' => $tema, 'texto' => $texto, 'detalle' => $detalle, 'tono' => $tono]);

        foreach (self::conducta($empresaId, $dni)['acciones'] as $a) {
            $add($a['fecha'], 'conducta', "{$a['indicador']} · {$a['puntaje']} {$a['puntaje_texto']} · {$a['registrado_area']}", $a['observacion'], $a['tipo']);
        }
        foreach (self::faltas($empresaId, $dni) as $f) {
            $add($f['fecha'], 'asistencia', $f['justificada'] ? "{$f['letra']} · falta justificada" : $f['letra'], $f['motivo'], $f['justificada'] ? null : 'negativo');
        }
        foreach (self::obras($empresaId, $dni) as $o) {
            $lugar = $o['codigo'] ? "la obra {$o['codigo']}" : 'la oficina central';
            $add($o['desde'], 'obras', "Empezó en {$lugar}", implode(', ', $o['cargos']) ?: null);
            if (! $o['activo'] && $o['hasta'] !== $o['desde']) {
                $add($o['hasta'], 'obras', "Último día en {$lugar}");
            }
        }
        foreach (collect(self::epp($empresaId, $dni))->groupBy(fn ($e) => $e['fecha'].'|'.$e['vale'].'|'.$e['obra']) as $g) {
            $add($g[0]['fecha'], 'epp', 'Recibió '.$g->pluck('descripcion')->unique()->implode(', '), $g[0]['vale'] ? "Vale {$g[0]['vale']}" : null);
        }
        $herramientas = self::herramientas($empresaId, $dni);
        foreach ($herramientas as $h) {
            $add($h['fecha_entrega'], 'herramientas', "Recibió {$num($h['entregado'])} {$h['descripcion']}", "Vale {$h['vale_numero']}".($h['tiene'] > 0 ? " · tiene {$num($h['tiene'])}" : ''), $h['dias_atraso'] > 0 ? 'negativo' : null);
        }
        $devueltas = DB::table('vale_entrada_items as ei')->join('vales_entrada as e', 'e.id', '=', 'ei.vale_entrada_id')->join('vale_salida_items as si', 'si.id', '=', 'ei.vale_salida_item_id')
            ->whereIn('ei.vale_salida_responsable_id', array_column($herramientas, 'vale_salida_responsable_id'))->where('e.estado', ValeEntrada::RECIBIDO)->where('ei.cantidad_recibida', '>', 0)
            ->orderBy('ei.id')->get(['e.fecha_devolucion', 'si.descripcion', 'ei.cantidad_recibida', 'ei.condicion']);
        foreach ($devueltas as $d) {
            $mal = $d->condicion !== ValeEntrada::OPERATIVO;
            $add($d->fecha_devolucion, 'herramientas', "Devolvió {$num((float) $d->cantidad_recibida)} {$d->descripcion}", $mal ? 'Estado: '.$d->condicion : null, $mal ? 'negativo' : null);
        }
        $ficha = self::ficha($empresaId, $dni, true);
        if ($completo && $ficha['tiene']) {
            foreach ($ficha['lista_induccion'] as $i) {
                $add($i['fecha'], 'ficha', "Inducción de {$i['area']}");
            }
            if ($ficha['conforme'] && $ficha['revision']['revisado_en']) {
                $add($lima($ficha['revision']['revisado_en']), 'ficha', 'Recursos Humanos dio la conformidad a su ficha');
            }
        }
        foreach (self::marcas($empresaId, $dni) as $m) {
            $add($lima($m['en']), 'marca', $m['valor'] === TrabajadorRecomendacion::SIN_MARCA ? 'Le quitaron la marca de recomendación' : "Marca: {$m['texto']}", $m['motivo'],
                ['recomendado' => 'positivo', 'no_recomendado' => 'negativo'][$m['valor']] ?? null);
        }

        return ['data' => $x->sortByDesc('fecha')->values()->take(self::MAX_LINEA)->all(), 'total' => $x->count()];
    }
}
