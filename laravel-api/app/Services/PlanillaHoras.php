<?php

namespace App\Services;

use App\Models\Apu;
use App\Models\Planilla;
use App\Models\Proyecto;
use App\Models\ReporteDiario;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * «Pagado contra horas»: por cargo, lo pagado en las planillas contra las
 * horas trabajadas del tareo y las de los reportes diarios aprobados.
 * - Solo cuentan las fechas de las quincenas con planilla subida: sin lo
 *   pagado no hay contra qué comparar. Las demás se avisan.
 * - La planilla y el tareo se unen por DNI; el cargo es el de la planilla y,
 *   si no está en ella, el del tareo.
 * - Costo real por hora: lo pagado a quienes tienen horas ÷ esas horas. Lo
 *   pagado a quien no tiene va aparte, para que no encarezca a los demás.
 * - El tareo y la planilla son del proyecto principal; los reportes, de él y
 *   de sus adicionales.
 */
class PlanillaHoras
{
    /** El cargo de los APUs que corresponde a un nombre: «OPERARIO ELECTRICISTA» → OPERARIO; el que no es de los tres queda igual. */
    public static function cargo(string $nombre): string
    {
        $n = HorasTym::clave($nombre);

        return match (true) {
            (bool) preg_match('/^OPERARI/', $n) => 'OPERARIO', (bool) preg_match('/^OFICIAL/', $n) => 'OFICIAL', (bool) preg_match('/^(PEON|AYUDANTE)/', $n) => 'PEON', default => $n === '' ? 'SIN CARGO' : $n,
        };
    }

    /** @param  Collection<int, Planilla>  $planillas  las del periodo  @param  string  $desde  del periodo elegido */
    public static function ver(Proyecto $proyecto, Collection $planillas, string $desde, string $hasta): array
    {
        $pagos = DB::table('planilla_trabajadores')->whereIn('planilla_id', $planillas->pluck('id'))->orderBy('nombre')->get();
        $deLaFecha = fn (string $f) => $planillas->first(fn (Planilla $p) => $p->desde->toDateString() <= $f && $f <= $p->hasta->toDateString())?->id;
        [$tareo, $tareoSuelto] = self::tareo($proyecto, $desde, $hasta)->each(fn ($x) => $x->planilla_id = $deLaFecha($x->fecha))->partition(fn ($x) => $x->planilla_id !== null);
        $reportes = DB::table('reportes_diarios')->whereIn('proyecto_id', Proyecto::where('id', $proyecto->id)->orWhere('proyecto_padre_id', $proyecto->id)->pluck('id'))->whereBetween('fecha', [$desde, $hasta])->get(['id', 'estado', DB::raw('fecha::text AS fecha')]);
        $aprobados = $reportes->where('estado', ReporteDiario::APROBADO)->keyBy('id');
        [$horas, $horasSueltas] = DB::table('reporte_diario_horas')->whereIn('reporte_diario_id', $aprobados->keys())->where('tipo', 'mano_obra')->where('horas', '>', 0)->get(['reporte_diario_id', 'presupuesto_partida_id as partida', 'clave', 'descripcion', 'horas'])
            ->each(fn ($x) => $x->fecha = $aprobados[$x->reporte_diario_id]->fecha)->partition(fn ($x) => $deLaFecha($x->fecha) !== null);

        $personas = self::personas($proyecto, $pagos, $tareo);
        $precios = self::precios($proyecto);
        // Un detalle cuyo cargo nadie tiene va al de su recurso original.
        $originales = HorasApu::originales($horas->pluck('partida')->unique());
        $reportadas = $horas->groupBy(fn ($x) => $personas->contains('cargo', $c = self::cargo($x->descripcion)) ? $c : self::cargo($originales["{$x->partida}|{$x->clave}"] ?? $x->descripcion))->map(fn ($g) => self::suma($g, 'horas'));
        $claves = $personas->pluck('cargo')->merge($reportadas->keys())->unique();
        $orden = array_flip(PlanillaExcel::CATEGORIAS);
        $cargos = $claves->sortBy(fn ($c) => sprintf('%d%s', $orden[$c] ?? 9, $c))->values()->map(fn (string $c) => self::fila($c, $personas->where('cargo', $c), $reportadas[$c] ?? '0.00', $precios[$c] ?? null));
        $conTareo = $tareo->where('horas', '>', 0)->pluck('fecha')->unique();

        return [
            'cargos' => $cargos,
            'total' => array_map(fn ($k) => self::suma($cargos, $k), array_combine($k = ['pagado', 'horas_tareo', 'otras', 'horas_reporte', 'sin_partida', 'al_apu', 'por_sin_partida', 'por_precio', 'sin_horas', 'sin_pago'], $k))
                + ['personas' => $pagos->unique('dni')->count()],
            'personas' => $personas->sortBy('nombre')->map(fn ($p) => array_diff_key($p, ['pagado_con_horas' => 1, 'horas_pagadas' => 1]))->values(),
            'avisos' => [
                'tareo_abierto' => $planillas->isNotEmpty() && DB::table('tareos')->where('proyecto_id', $proyecto->id)->where('estado', '<>', 'cerrado')
                    ->whereRaw('make_date(anio, mes, 1) IN ('.implode(',', array_fill(0, $planillas->count(), '?::date')).')', $planillas->map(fn ($p) => $p->desde->format('Y-m-01'))->all())->exists(),
                'reportes_sin_aprobar' => $reportes->where('estado', '<>', ReporteDiario::APROBADO)->pluck('fecha')->unique()->filter(fn ($f) => $deLaFecha($f) !== null)->sort()->values(),
                // Días con gente trabajando y ningún reporte aprobado.
                'dias_sin_reporte' => $conTareo->diff($aprobados->pluck('fecha'))->sort()->values(),
                'sin_planilla' => $tareoSuelto->map(fn ($x) => ['q' => self::quincena($x->fecha), 'tareo' => $x->horas, 'reporte' => '0'])->merge($horasSueltas->map(fn ($x) => ['q' => self::quincena($x->fecha), 'tareo' => '0', 'reporte' => $x->horas]))
                    ->groupBy('q')->sortKeys()->map(fn ($g, $q) => ['desde' => $q, 'tareo' => HorasTym::sumar($g, 'tareo'), 'reporte' => HorasTym::sumar($g, 'reporte')])->filter(fn ($x) => $x['tareo'] !== '0.00' || $x['reporte'] !== '0.00')->values(),
            ],
        ];
    }

    /**
     * Las quincenas con planilla de esa obra (de la principal) y lo que costó de verdad la hora de cada cargo en ellas:
     * el mismo «Costo real por hora» de ver(), sin redondear. El cargo sin horas en el tareo no tiene costo.
     *
     * @return Collection<int, array{desde: string, hasta: string, costos: array<string, string>, pagos: Collection}>
     */
    public static function tarifas(Proyecto $proyecto): Collection
    {
        $principal = $proyecto->proyecto_padre_id ? Proyecto::find($proyecto->proyecto_padre_id) : $proyecto;
        $planillas = Planilla::where('proyecto_id', $principal->id)->orderBy('desde')->get();
        if ($planillas->isEmpty()) {
            return collect();
        }
        $pagos = DB::table('planilla_trabajadores')->whereIn('planilla_id', $planillas->pluck('id'))->orderBy('nombre')->get()->groupBy('planilla_id');
        $tareo = self::tareo($principal, $planillas->first()->desde->toDateString(), $planillas->last()->hasta->toDateString());

        return $planillas->map(function (Planilla $p) use ($principal, $pagos, $tareo) {
            [$desde, $hasta] = [$p->desde->toDateString(), $p->hasta->toDateString()];
            $suyo = $tareo->filter(fn ($x) => $desde <= $x->fecha && $x->fecha <= $hasta)->each(fn ($x) => $x->planilla_id = $p->id);
            $costos = self::personas($principal, $pagos[$p->id] ?? collect(), $suyo)->groupBy('cargo')->map(function (Collection $g) {
                $horas = HorasTym::sumar($g, 'horas_pagadas');

                return bccomp($horas, '0', 2) > 0 ? bcdiv(HorasTym::sumar($g, 'pagado_con_horas'), $horas, 10) : null;
            })->filter()->all();

            return ['desde' => $desde, 'hasta' => $hasta, 'costos' => $costos, 'pagos' => $pagos[$p->id] ?? collect()];
        });
    }

    /** La quincena con planilla de una fecha. @param  Collection  $tarifas  de tarifas() */
    public static function deFecha(Collection $tarifas, string $fecha): ?array
    {
        return $tarifas->first(fn ($t) => $t['desde'] <= $fecha && $fecha <= $t['hasta']);
    }

    /** Horas de cada trabajador por día: trabajadas y, aparte, las pagadas de días libres y permisos. */
    private static function tareo(Proyecto $p, string $desde, string $hasta): Collection
    {
        $asiste = HistorialTrabajador::letras($p->empresa_id)[0] ?: [0];
        $marcas = implode(',', array_fill(0, count($asiste), '?'));

        return DB::table('tareo_dias as d')->join('tareo_trabajadores as tt', 'tt.id', '=', 'd.tareo_trabajador_id')->join('tareos as t', 't.id', '=', 'tt.tareo_id')->join('trabajadores as w', 'w.id', '=', 'tt.trabajador_id')
            ->where('t.proyecto_id', $p->id)->where('d.horas', '>', 0)->whereBetween('d.fecha', [$desde, $hasta])
            ->selectRaw("d.fecha::text AS fecha, w.id AS trabajador_id, w.dni, tt.nombre_completo AS nombre, COALESCE(NULLIF(tt.cargo, ''), tt.categoria, '') AS cargo,
                CASE WHEN d.rrhh_leyenda_tareo_id IN ($marcas) THEN d.horas ELSE 0 END AS horas, CASE WHEN d.rrhh_leyenda_tareo_id IN ($marcas) THEN 0 ELSE d.horas END AS otras", [...$asiste, ...$asiste])->get();
    }

    /** Una fila por persona y cargo: lo pagado y sus horas, unidos dentro de cada quincena. */
    private static function personas(Proyecto $proyecto, Collection $pagos, Collection $tareo): Collection
    {
        $registrados = DB::table('trabajadores')->where('proyecto_id', $proyecto->id)->whereIn('dni', $pagos->pluck('dni')->unique())->pluck('id', 'dni');
        $suyas = $tareo->groupBy(fn ($x) => $x->planilla_id.'|'.($x->dni ?: "t{$x->trabajador_id}"));
        $filas = $pagos->map(function ($p) use ($suyas) {
            $g = $suyas->pull("{$p->planilla_id}|{$p->dni}") ?? collect();
            $horas = self::suma($g, 'horas');
            $con = bccomp($horas, '0', 2) > 0;

            return ['quien' => $p->dni, 'dni' => $p->dni, 'nombre' => $p->nombre, 'cargo' => self::cargo($p->categoria), 'pagado' => $p->monto, 'horas' => $horas, 'otras' => self::suma($g, 'otras'),
                'pagado_con_horas' => $con ? $p->monto : '0.00', 'horas_pagadas' => $horas, 'en_planilla' => true];
        })->concat($suyas->map(function ($g, $k) {
            $u = $g->last();

            return ['quien' => explode('|', $k)[1], 'dni' => $u->dni, 'nombre' => mb_strtoupper($u->nombre), 'cargo' => self::cargo($u->cargo), 'pagado' => '0.00', 'horas' => self::suma($g, 'horas'), 'otras' => self::suma($g, 'otras'),
                'pagado_con_horas' => '0.00', 'horas_pagadas' => '0.00', 'en_planilla' => false];
        })->values());

        return $filas->groupBy(fn ($f) => $f['quien'].'|'.$f['cargo'])->map(function ($g) use ($registrados) {
            $s = array_map(fn ($c) => HorasTym::sumar($g, $c), array_combine($c = ['pagado', 'horas', 'otras', 'pagado_con_horas', 'horas_pagadas'], $c));
            $avisos = [];
            if ($g->contains(fn ($f) => ! $f['en_planilla'] && bccomp($f['horas'], '0', 2) > 0)) {
                $avisos[] = 'sin_pago'; // trabajó en una quincena y no está en su planilla
            }
            if ($g->contains(fn ($f) => $f['en_planilla'] && bccomp($f['pagado'], '0', 2) > 0 && bccomp($f['horas'], '0', 2) === 0)) {
                $avisos[] = ! $registrados->has($g[0]['quien']) ? 'sin_registrar' : (bccomp($s['otras'], '0', 2) > 0 ? 'solo_permisos' : 'sin_tareo');
            }

            return ['dni' => $g[0]['dni'], 'nombre' => $g[0]['nombre'], 'cargo' => $g[0]['cargo']] + $s + ['costo_hora' => self::entre($s['pagado_con_horas'], $s['horas_pagadas']), 'avisos' => $avisos];
        })->values();
    }

    /**
     * Un cargo. Lo pagado se explica en partes que siempre suman lo pagado:
     * al_apu (horas en partidas × precio del APU) + por_sin_partida + por_precio
     * (la hora costó más o menos que en el APU) + sin_horas (pagado a quien no
     * tiene horas) + sin_pago (horas de quien no está en la planilla: resta).
     */
    private static function fila(string $cargo, Collection $personas, string $reporte, ?string $precio): array
    {
        [$pagado, $tareo, $conHoras, $horasPagadas] = array_map(fn ($c) => HorasTym::sumar($personas, $c), ['pagado', 'horas', 'pagado_con_horas', 'horas_pagadas']);
        $sinPartida = bcsub($tareo, $reporte, 2);
        $hay = bccomp($horasPagadas, '0', 2) > 0;
        // redondear() es para positivos: el signo va aparte.
        $por = fn (string $horas) => ! $hay ? '0.00' : (bccomp($horas, '0', 2) < 0 ? bcsub('0', Apu::redondear(bcdiv(bcmul(ltrim($horas, '-'), $conHoras, 10), $horasPagadas, 10), 2), 2) : Apu::redondear(bcdiv(bcmul($horas, $conHoras, 10), $horasPagadas, 10), 2));
        // Sin precio en los APUs, las horas en partidas se ponen a su costo real.
        $alApu = $precio === null ? $por($reporte) : Apu::redondear(bcmul($reporte, $precio, 10), 2);
        $porSinPartida = $por($sinPartida);
        $sinPago = bcsub('0', $por(bcsub($tareo, $horasPagadas, 2)), 2);
        $sinHoras = $hay ? bcsub($pagado, $conHoras, 2) : bcsub($pagado, $alApu, 2);

        return [
            'cargo' => $cargo, 'personas' => $personas->where('pagado', '>', 0)->count(), 'pagado' => $pagado, 'horas_tareo' => $tareo, 'otras' => HorasTym::sumar($personas, 'otras'),
            'horas_reporte' => $reporte, 'sin_partida' => $sinPartida, 'costo_hora' => self::entre($conHoras, $horasPagadas), 'precio_apu' => $precio,
            'al_apu' => $alApu, 'por_sin_partida' => $porSinPartida, 'sin_horas' => $sinHoras, 'sin_pago' => $sinPago,
            'por_precio' => $hay ? array_reduce([$alApu, $porSinPartida, $sinHoras, $sinPago], fn ($r, $x) => bcsub($r, $x, 2), $pagado) : '0.00',
        ];
    }

    /** El precio por hora de cada cargo en los APUs: el promedio según sus horas en la obra. @return array<string, string> */
    private static function precios(Proyecto $proyecto): array
    {
        return ControlGasto::manoDeObra($proyecto)->groupBy(fn ($r) => self::cargo($r['recurso']))->map(function (Collection $g) {
            $horas = $g->reduce(fn ($s, $r) => bcadd($s, $r['presupuestadas'], 2), '0');

            return bccomp($horas, '0', 2) > 0 ? Apu::redondear(bcdiv($g->reduce(fn ($s, $r) => bcadd($s, bcmul($r['presupuestadas'], $r['precio'], 6), 6), '0'), $horas, 10), 2) : $g->first()['precio'];
        })->all();
    }

    /** El primer día de su quincena. */
    public static function quincena(string $fecha): string
    {
        return substr($fecha, 0, 8).((int) substr($fecha, 8) <= 15 ? '01' : '16');
    }

    private static function entre(string $monto, string $horas): ?string
    {
        return bccomp($horas, '0', 2) > 0 ? Apu::redondear(bcdiv($monto, $horas, 10), 2) : null;
    }

    private static function suma(iterable $filas, string $campo): string
    {
        return collect($filas)->reduce(fn ($s, $f) => bcadd($s, (string) data_get($f, $campo), 2), '0.00');
    }
}
