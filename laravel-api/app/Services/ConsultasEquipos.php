<?php

namespace App\Services;

use App\Models\Equipo;
use App\Models\EquipoActa;
use App\Models\EquipoAsignacion;
use App\Models\EquipoCronograma;
use App\Models\EquipoEngrase;
use App\Models\EquipoParada;
use App\Models\EquipoParte;
use App\Models\EquipoReporte;
use App\Models\EstadoPersonal;
use App\Models\Proyecto;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Consultas de equipos: estado, combustible, horas trabajadas (pesado), km
 * recorridos (liviano) e historial de un equipo. Nadie digita nada: salen de
 * los partes diarios y, el estado y el historial, también de las paradas, los
 * mantenimientos, los reportes en trabajo, las actas y los operadores.
 *
 * - Solo cuentan los partes que el operador ya realizó (o aceptó), aunque
 *   falte aprobarlos. «sin_contar» dice cuántos quedaron fuera.
 * - Puntos de engrase: solo las hojas aprobadas; «aviso» dice cuántas faltan.
 * - El resumen de horómetro va aparte (ResumenHorometro).
 * - Todos los demás reportes son una tabla igual (columnas, filas, totales), para que
 *   la pantalla, el PDF y el Excel muestren lo mismo.
 */
class ConsultasEquipos
{
    public const REPORTES = [
        'estado' => 'ESTADO DE EQUIPOS', 'combustible' => 'COMBUSTIBLE', 'horas' => 'HORAS TRABAJADAS (EQUIPO PESADO)',
        'km' => 'KILÓMETROS RECORRIDOS (EQUIPO LIVIANO)', 'engrase' => 'PUNTOS DE ENGRASE', 'historial' => 'HISTORIAL DEL EQUIPO',
    ];

    private const MAX_DIAS = 366;

    /**
     * Columnas: [título, ancho en el PDF, clase]. Clase: texto, numero, fecha
     * (Y-m-d) o minutos (se lee h:mm).
     *
     * @return array{titulo: string, subtitulo: string, columnas: list<array>, filas: list<array{celdas: list<mixed>, alerta: bool}>, totales: list<string>, total: list<list<mixed>>, resumen: list<array>, sin_contar: int, aviso: ?string}
     */
    public static function ver(Proyecto $p, string $reporte, mixed $desde, mixed $hasta, mixed $equipoId): array
    {
        $equipo = self::equipo($p, $equipoId);
        if ($reporte === 'historial' && ! $equipo) {
            self::error('equipo_id', 'Elige un equipo.');
        }
        // El estado es el de hoy: no lleva fechas. El historial puede ir sin ellas.
        [$desde, $hasta] = $reporte === 'estado' ? [null, null] : self::fechas($desde, $hasta, $reporte !== 'historial');
        $r = match ($reporte) {
            'estado' => self::estado($p, $equipo),
            'combustible' => self::combustible(self::partes($p, $equipo, $desde, $hasta)->with('abastecimientos')->get()),
            'horas' => self::recorrido('pesado', self::partes($p, $equipo, $desde, $hasta, 'pesado')->with('tiempos')->get()),
            'km' => self::recorrido('liviano', self::partes($p, $equipo, $desde, $hasta, 'liviano')->with(['tiempos', 'viajes'])->get()),
            'engrase' => self::engrase(self::rango(self::hojasEngrase($p, $equipo)->whereNotNull('aprobado_en'), 'fecha', $desde, $hasta)->with('items')->orderBy('fecha')->orderBy('equipo_codigo')->orderBy('id')->get()),
            'historial' => self::historial($equipo, $desde, $hasta),
        };
        $n = match ($reporte) {
            'estado' => 0,
            'engrase' => self::rango(self::hojasEngrase($p, $equipo)->whereNull('aprobado_en'), 'fecha', $desde, $hasta)->count(),
            default => self::rango(self::base($p, $equipo, ['horas' => 'pesado', 'km' => 'liviano'][$reporte] ?? null)->whereNull('realizado_en'), 'fecha', $desde, $hasta)->count(),
        };
        $cuando = match (true) {
            $reporte === 'estado' => 'Al '.self::dia(ActividadesControl::hoy()),
            $desde !== null => 'Del '.self::dia($desde).' al '.self::dia($hasta),
            default => 'Todas las fechas',
        };

        return $r + [
            'titulo' => self::REPORTES[$reporte],
            'subtitulo' => "{$p->codigo} — {$p->nombre} · $cuando".($equipo ? " · {$equipo->codigo} ".PartesEquipos::nombreEquipo($equipo) : ''),
            'totales' => [], 'total' => [], 'resumen' => [],
            'sin_contar' => $n,
            'aviso' => match (true) {
                $n === 0 => null,
                $reporte === 'engrase' => $n === 1 ? 'No se cuenta 1 hoja de engrase que falta aprobar.' : "No se cuentan $n hojas de engrase que faltan aprobar.",
                default => ($n === 1 ? 'No se cuenta 1 parte' : "No se cuentan $n partes").' que el operador todavía no terminó o no aceptó.',
            },
        ];
    }

    /** Equipos para el filtro; también los que ya no están activos, porque tienen datos pasados. */
    public static function equipos(Proyecto $p): Collection
    {
        return Equipo::where('proyecto_id', $p->id)->with('dato')->orderBy('codigo')->get()
            ->map(fn (Equipo $e) => ['id' => $e->id, 'codigo' => $e->codigo, 'nombre' => PartesEquipos::nombreEquipo($e), 'tipo' => $e->tipo, 'activo' => $e->activo]);
    }

    /** Una celda como se lee en la pantalla y en el PDF. */
    public static function leer(mixed $v, string $clase): string
    {
        return match (true) {
            $v === null || $v === '' => '',
            $clase === 'fecha' => self::dia($v),
            $clase === 'minutos' => intdiv($v, 60).':'.str_pad((string) ($v % 60), 2, '0', STR_PAD_LEFT),
            $clase === 'numero' => self::num($v),
            default => (string) $v,
        };
    }

    // ── Reportes ──

    private static function estado(Proyecto $p, ?Equipo $equipo): array
    {
        $equipos = Equipo::where('proyecto_id', $p->id)->when($equipo, fn ($q) => $q->whereKey($equipo->id), fn ($q) => $q->where('activo', true))
            ->with(['dato', 'paradaAbierta'])->orderBy('codigo')->get();
        $ids = $equipos->pluck('id');
        $ultimos = EquipoParte::whereIn('equipo_id', $ids)->whereNotNull('realizado_en')->selectRaw('DISTINCT ON (equipo_id) equipo_partes.*')
            ->orderBy('equipo_id')->orderByDesc('fecha')->orderByDesc('turno')->with('tiempos')->get()->keyBy('equipo_id');
        $operadores = EquipoAsignacion::whereIn('equipo_id', $ids)->vigentesEn(ActividadesControl::hoy())->orderBy('turno')->orderBy('id')->get()->groupBy('equipo_id');
        $cuenta = ['parado' => 0, 'trabajando' => 0, 'otro' => 0, 'sin' => 0];
        $filas = [];
        foreach ($equipos as $e) {
            $u = $ultimos->get($e->id);
            $x = $e->paradaAbierta;
            $como = match (true) {
                $x !== null => 'parado',
                $u === null => 'sin',
                $u->estado === 'T' => 'trabajando',
                default => 'otro',
            };
            $cuenta[$como]++;
            $filas[] = ['alerta' => in_array($como, ['parado', 'otro'], true), 'celdas' => [
                $e->codigo, PartesEquipos::nombreEquipo($e), Equipo::TIPOS[$e->tipo],
                ($operadores[$e->id] ?? collect())->map(fn ($a) => "{$a->nombre_completo} (".EquipoAsignacion::TURNOS[$a->turno].')')->implode(', '),
                ['parado' => 'PARADO', 'sin' => 'SIN PARTES', 'trabajando' => 'T · TRABAJANDO', 'otro' => $u ? self::estadoDe($u) : ''][$como],
                $x ? 'Desde '.self::hora($x->inicio).": {$x->motivosTexto()} (hoja n.º {$x->numero})" : '',
                $u?->fecha->toDateString(), $u ? "{$u->numero} · ".EquipoAsignacion::TURNOS[$u->turno] : '',
                $u?->lectura_final, $u ? ($e->tipo === 'pesado' ? 'HORAS' : 'KM') : '',
            ]];
        }

        return [
            'columnas' => self::columnas([['CÓDIGO', 8], ['EQUIPO', 13], ['TIPO', 7], ['OPERADOR (TURNO)', 17], ['ESTADO', 14], ['PARADA', 18], ['ÚLTIMO PARTE', 8, 'fecha'], ['N.º · TURNO', 7], ['HORÓMETRO O KM ACTUAL', 8, 'numero'], ['MEDIDA', 6]]),
            'filas' => $filas,
            'totales' => $filas === [] ? [] : ["Trabajando: {$cuenta['trabajando']} · Parados: {$cuenta['parado']} · Con tiempo no productivo en su último parte: {$cuenta['otro']} · Sin partes: {$cuenta['sin']}"],
        ];
    }

    private static function combustible(Collection $partes): array
    {
        $filas = [];
        foreach ($partes as $p) {
            // Una fila por abastecimiento; el inicio y el final del turno, solo en la primera.
            foreach ($p->abastecimientos->isEmpty() ? [null] : $p->abastecimientos as $i => $a) {
                $filas[] = ['alerta' => false, 'celdas' => [
                    ...self::cabeza($p),
                    ...($i === 0 ? [$p->combustible_inicio_galon, $p->combustible_inicio_tablero, $p->combustible_final_galon, $p->combustible_final_tablero] : [null, null, null, null]),
                    $a?->fecha->toDateString(), $a ? (float) $a->cantidad : null, $a?->unidad, $a?->interno, $a?->externo, $a?->vale,
                ]];
            }
        }
        // «GALON» y «GALÓN» son la misma unidad; no se suman unidades distintas.
        $suma = fn (Collection $x) => $x->flatMap->abastecimientos->groupBy(fn ($a) => Str::ascii($a->unidad))
            ->map(fn ($g) => self::num($g->sum(fn ($a) => (float) $a->cantidad)).' '.$g->first()->unidad)->implode(' + ') ?: 'nada';

        return [
            'columnas' => self::columnas([...self::CABEZA, ['INICIO GALÓN', 5], ['INICIO TABLERO', 5], ['FINAL GALÓN', 5], ['FINAL TABLERO', 5], ['ABASTECIDO EL', 6, 'fecha'], ['CANTIDAD', 6, 'numero'], ['U.M.', 5], ['INTERNO', 7], ['EXTERNO', 7], ['N.º VALE', 5]]),
            'filas' => $filas,
            'totales' => $partes->isEmpty() ? [] : ['Total abastecido: '.$suma($partes)],
            'resumen' => self::porEquipo($partes, fn (Collection $x) => $suma($x)),
        ];
    }

    /** Horas (pesado) o km (liviano). */
    private static function recorrido(string $tipo, Collection $partes): array
    {
        $pesado = $tipo === 'pesado';
        $unidad = $pesado ? 'horas' : 'km';
        $total = fn (Collection $x) => round($x->sum(fn (EquipoParte $p) => $p->total()), 2);
        $parado = fn (Collection $x) => (int) $x->sum(fn (EquipoParte $p) => $p->tiempos->sum('minutos'));
        $texto = fn (Collection $x) => self::num($total($x))." $unidad".($parado($x) ? ' · no productivo '.self::leer($parado($x), 'minutos').' h' : '');

        return [
            'columnas' => self::columnas([...self::CABEZA, [$pesado ? 'HORÓMETRO INICIAL' : 'KM INICIAL', 8, 'numero'], [$pesado ? 'HORÓMETRO FINAL' : 'KM FINAL', 8, 'numero'], [$pesado ? 'TOTAL HORAS' : 'TOTAL KM', 7, 'numero'],
                ...($pesado ? [] : [['VIAJES', 5, 'numero']]), ['TIEMPO NO PRODUCTIVO', 7, 'minutos'], ['ESTADO', 13], ['APROBACIÓN', 7]]),
            'filas' => $partes->map(fn (EquipoParte $p) => ['alerta' => $p->estado !== 'T', 'celdas' => [
                ...self::cabeza($p), $p->lectura_inicial, $p->lectura_final, $p->total(),
                ...($pesado ? [] : [(int) $p->viajes->sum('viajes')]),
                (int) $p->tiempos->sum('minutos') ?: null, self::estadoDe($p), EquipoParte::SITUACIONES[$p->situacion()],
            ]])->all(),
            'totales' => $partes->isEmpty() ? [] : ['Total: '.$texto($partes)],
            'resumen' => self::porEquipo($partes, $texto),
        ];
    }

    /** Puntos de engrase aprobados, con la fila TOTAL (una por unidad de medida). */
    private static function engrase(Collection $hojas): array
    {
        $filas = [];
        foreach ($hojas as $h) {
            foreach ($h->items as $i) {
                $filas[] = ['alerta' => false, 'celdas' => [
                    count($filas) + 1, $h->fecha->toDateString(), $h->equipo_codigo, $h->equipo_nombre, $i->material_codigo, $i->material, $i->unidad, $i->cantidad,
                    $i->descripcion, self::hora12($i->hora_inicio), self::hora12($i->hora_final), $i->lectura, $h->tipo === 'pesado' ? 'HORAS' : 'KM',
                ]];
            }
        }

        return [
            'columnas' => self::columnas([['ÍTEM', 4, 'numero'], ['FECHA DE REALIZACIÓN', 8, 'fecha'], ['CÓDIGO', 8], ['TIPO DE EQUIPO', 13], ['CÓD. MATERIAL', 8], ['MATERIALES', 14], ['U.M.', 5], ['CANTIDAD', 7, 'numero'],
                ['DESCRIPCIÓN DEL TRABAJO', 18], ['HRS. INICIO', 7], ['HRS. FINAL', 7], ['HORÓMETRO O KM', 8, 'numero'], ['MEDIDA', 6]]),
            'filas' => $filas,
            'total' => $hojas->flatMap->items->groupBy('unidad')->sortKeys()
                ->map(fn ($g, $u) => ['TOTAL', null, null, null, null, null, $u, round($g->sum('cantidad'), 2), null, null, null, null, null])->values()->all(),
        ];
    }

    /** Todo lo que pasó con un equipo, lo último primero. */
    private static function historial(Equipo $e, ?string $desde, ?string $hasta): array
    {
        $mide = $e->tipo === 'pesado' ? 'horas' : 'km';
        $h = [];
        $poner = function (?string $fecha, string $que, string $detalle, ?string $quien = null, string $situacion = '', bool $alerta = false) use (&$h, $desde, $hasta) {
            if ($fecha !== null && ($desde === null || ($fecha >= $desde && $fecha <= $hasta))) {
                $h[] = ['alerta' => $alerta, 'celdas' => [$fecha, $que, $detalle, $quien ?? '', $situacion]];
            }
        };
        $poner($e->fecha_llegada?->toDateString(), 'LLEGADA', 'Llegó al proyecto', $e->proveedor);
        foreach (EquipoAsignacion::where('equipo_id', $e->id)->orderBy('id')->get() as $a) {
            $turno = 'turno '.EquipoAsignacion::TURNOS[$a->turno];
            $poner($a->desde->toDateString(), 'OPERADOR', "Empieza a manejarlo, $turno", $a->nombre_completo);
            $poner($a->hasta?->toDateString(), 'OPERADOR', "Deja de manejarlo, $turno", $a->nombre_completo);
        }
        foreach ($e->cronograma?->borrador ?? [] as $m) {
            $nombre = EquipoCronograma::CLASES[$m['clase']].": {$m['descripcion']}";
            foreach ([$m['ingreso'], ...$m['hechos']] as $i => $x) {
                $poner($x['fecha'] ?? null, 'MANTENIMIENTO', $nombre.(isset($x['lectura']) ? ', a '.self::num($x['lectura'])." $mide" : '').($i === 0 ? ' (con el que ingresó)' : ''));
            }
        }
        foreach (EquipoActa::where('equipo_id', $e->id)->orderBy('id')->get() as $a) {
            $poner($a->fecha->toDateString(), 'ACTA DE INSPECCIÓN', EquipoActa::CLASES[$a->clase]." n.º {$a->numero}", $a->enviado_nombre ?? $a->elaborado_nombre, ['borrador' => 'Borrador', 'devuelta' => 'Devuelta', 'por_aprobar' => 'Por aprobar', 'aprobada' => 'Aprobada'][$a->situacion()]);
        }
        foreach (EquipoParte::where('equipo_id', $e->id)->whereNotNull('realizado_en')->with('tiempos')->orderBy('fecha')->orderBy('turno')->get() as $p) {
            $poner($p->fecha->toDateString(), 'PARTE DIARIO', "N.º {$p->numero}, turno ".EquipoAsignacion::TURNOS[$p->turno].': de '.self::num($p->lectura_inicial).' a '.self::num($p->lectura_final).' ('.self::num($p->total())." $mide). ".self::estadoDe($p).($p->observaciones ? ". {$p->observaciones}" : ''), $p->operador, EquipoParte::SITUACIONES[$p->situacion()], $p->estado !== 'T');
        }
        foreach (EquipoEngrase::where('equipo_id', $e->id)->with('items')->orderBy('id')->get() as $x) {
            $poner($x->fecha->toDateString(), 'ENGRASE', $x->items->map(fn ($i) => "{$i->descripcion}: {$i->material} ".self::num($i->cantidad)." {$i->unidad}, a ".self::num($i->lectura)." $mide")->implode('. '), $x->digitado_nombre, $x->aprobado_en ? 'Aprobado' : 'Por aprobar');
        }
        foreach (EquipoReporte::where('equipo_id', $e->id)->orderBy('id')->get() as $r) {
            $poner($r->fecha->toDateString(), 'REPORTE EN TRABAJO', collect($r->items)->map(fn ($i) => $i['descripcion'].' ('.self::num($i['cantidad'])." {$i['unidad']})")->implode(', ').($r->respuesta ? ". Respuesta: {$r->respuesta}" : ''), $r->operador, $r->atendido_en ? 'Atendido' : 'Pendiente', $r->atendido_en === null);
        }
        foreach (EquipoParada::where('equipo_id', $e->id)->with('items')->orderBy('inicio')->get() as $x) {
            $soluciones = $x->items->whereNotNull('solucion')->map(fn ($i) => "{$i->descripcion}: {$i->solucion}")->implode(', ');
            $poner($x->dia->toDateString(), 'PARADA', "N.º {$x->numero}, {$x->motivosTexto()}. Desde ".self::hora($x->inicio).($x->fin ? ' hasta '.self::hora($x->fin) : ', sigue parado').($soluciones ? ". Solución: $soluciones" : ''), $x->operador, EquipoParada::SITUACIONES[$x->situacion()], true);
        }
        // Primero lo más nuevo; en el mismo día, en el orden de arriba al revés.
        $h = array_reverse($h);
        usort($h, fn ($a, $b) => $b['celdas'][0] <=> $a['celdas'][0]);

        return ['columnas' => self::columnas([['FECHA', 8, 'fecha'], ['QUÉ', 14], ['DETALLE', 50], ['QUIÉN', 18], ['SITUACIÓN', 10]]), 'filas' => $h];
    }

    // ── Ayudas ──

    private const CABEZA = [['FECHA', 6, 'fecha'], ['TURNO', 5], ['PARTE N.º', 4, 'numero'], ['CÓDIGO', 7], ['EQUIPO', 9], ['OPERADOR', 11]];

    private static function cabeza(EquipoParte $p): array
    {
        return [$p->fecha->toDateString(), EquipoAsignacion::TURNOS[$p->turno], $p->numero, $p->equipo_codigo, $p->equipo_nombre, $p->operador];
    }

    private static function columnas(array $columnas): array
    {
        return array_map(fn ($c) => ['titulo' => $c[0], 'ancho' => $c[1], 'clase' => $c[2] ?? 'texto'], $columnas);
    }

    /** Un renglón por equipo: código, equipo, cuántos partes y su total. */
    private static function porEquipo(Collection $partes, callable $total): array
    {
        return $partes->groupBy('equipo_id')->map(fn (Collection $x) => [
            'codigo' => $x->last()->equipo_codigo, 'equipo' => $x->last()->equipo_nombre, 'partes' => $x->count(), 'total' => $total($x),
        ])->sortBy('codigo')->values()->all();
    }

    private static function estadoDe(EquipoParte $p): string
    {
        return $p->estado === 'T' ? 'T · TRABAJANDO' : implode(' · ', array_filter([$p->estado, $p->tiempos->firstWhere('codigo', $p->estado)?->nombre]));
    }

    private static function partes(Proyecto $p, ?Equipo $e, string $desde, string $hasta, ?string $tipo = null)
    {
        return self::rango(self::base($p, $e, $tipo)->whereNotNull('realizado_en'), 'fecha', $desde, $hasta)->orderBy('fecha')->orderBy('equipo_codigo')->orderBy('turno');
    }

    private static function hojasEngrase(Proyecto $p, ?Equipo $e)
    {
        return EquipoEngrase::where('proyecto_id', $p->id)->when($e, fn ($q) => $q->where('equipo_id', $e->id));
    }

    /** «13:10:00» → «1:10 p. m.» */
    private static function hora12(string $h): string
    {
        $n = (int) substr($h, 0, 2);

        return (($n % 12) ?: 12).':'.substr($h, 3, 2).($n < 12 ? ' a. m.' : ' p. m.');
    }

    private static function base(Proyecto $p, ?Equipo $e, ?string $tipo)
    {
        return EquipoParte::where('proyecto_id', $p->id)->when($e, fn ($q) => $q->where('equipo_id', $e->id))->when($tipo, fn ($q) => $q->where('tipo', $tipo));
    }

    private static function rango($q, string $campo, ?string $desde, ?string $hasta)
    {
        return $desde === null ? $q : $q->whereBetween($campo, [$desde, $hasta]);
    }

    public static function equipo(Proyecto $p, mixed $id): ?Equipo
    {
        if (MasterEquipos::texto($id) === null) {
            return null;
        }
        $e = ctype_digit((string) $id) && strlen((string) $id) < 18 ? Equipo::where('proyecto_id', $p->id)->with(['dato', 'cronograma'])->find((int) $id) : null;

        return $e ?? self::error('equipo_id', 'Ese equipo no es de este proyecto.');
    }

    /** @return array{0: ?string, 1: ?string} */
    public static function fechas(mixed $desde, mixed $hasta, bool $obligatorias): array
    {
        if (! $obligatorias && MasterEquipos::texto($desde) === null && MasterEquipos::texto($hasta) === null) {
            return [null, null];
        }
        [$d, $h] = [MasterEquipos::fecha($desde), MasterEquipos::fecha($hasta)];
        if ($d === null || $h === null) {
            self::error('fechas', 'Elige desde y hasta qué fecha.');
        }
        if ($d > $h) {
            self::error('fechas', 'La primera fecha debe ser antes que la segunda.');
        }
        if ((strtotime($h) - strtotime($d)) / 86400 >= self::MAX_DIAS) {
            self::error('fechas', 'Elige como máximo un año.');
        }

        return [$d, $h];
    }

    private static function dia(string $f): string
    {
        return date('d/m/Y', strtotime($f));
    }

    private static function hora($t): string
    {
        return $t->copy()->setTimezone(EstadoPersonal::ZONA)->format('d/m/Y H:i');
    }

    /** 19600.0 → «19600»; 7.50 → «7.5». */
    private static function num(mixed $n): string
    {
        return $n === null ? '' : (string) round((float) $n, 2);
    }

    public static function error(string $campo, string $mensaje): never
    {
        throw ValidationException::withMessages([$campo => $mensaje]);
    }
}
