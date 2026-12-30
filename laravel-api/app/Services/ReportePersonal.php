<?php

namespace App\Services;

use App\Models\Planilla;
use App\Models\PlanillaMensual;
use App\Models\Proyecto;
use App\Models\ReporteDiario;
use App\Models\RrhhLeyendaTareo;
use App\Models\Tareo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Reporte del personal de una obra (la principal) entre dos fechas.
 * - Personas, horas y asistencia salen del tareo, abierto o cerrado, con las
 *   letras que ya usa el historial: trabajó, faltó o ninguna de las dos.
 * - Horas contra APU: las de los reportes diarios aprobados, de la obra y de
 *   sus adicionales, contra las que pide el APU para ese mismo avance.
 * - Una planilla entra entera si su quincena o su mes toca las fechas: no se
 *   parte lo que se pagó a una persona.
 * - Ingreso: su primer día en el tareo de la obra. Salida: el día en que se le
 *   marcó «liquidado», si después no volvió.
 * - Sin $conPagos no sale lo que se pagó a cada persona: el cargo de una sola
 *   se junta con otros. La planilla mensual solo va con $conMensual.
 */
class ReportePersonal
{
    private const CERO = '0.00';

    private const DIAS = 31;

    /** Cargos con columna propia en «personas por día»; los demás se juntan. */
    private const CARGOS = 8;

    public const OTROS = 'OTROS';

    /** @return array<string, mixed> */
    public static function de(Proyecto $proyecto, ?string $desde = null, ?string $hasta = null, bool $conPagos = false, bool $conMensual = false): array
    {
        $todas = self::casillas($proyecto);
        $horas = self::deLosReportes($proyecto);
        $planillas = Planilla::where('proyecto_id', $proyecto->id)->orderBy('desde')->get();
        $mensuales = $conMensual ? PlanillaMensual::where('proyecto_id', $proyecto->id)->orderBy('mes')->get() : collect();
        $hoy = now('America/Lima')->toDateString();
        $hasta ??= max($desde ?? $hoy, $hoy, $todas->max('fecha') ?? $hoy);
        $desde ??= min($hasta, ...array_filter([$todas->min('fecha'), $horas->min('fecha'), $planillas->first()?->desde->toDateString(), $mensuales->first()?->mes->toDateString()]) ?: [substr($hoy, 0, 8).'01']);
        $en = fn (object $x) => $x->fecha >= $desde && $x->fecha <= $hasta;

        $dias = $todas->filter($en)->values();
        $horas = $horas->filter($en)->values();
        $planillas = $planillas->filter(fn ($p) => $p->desde->toDateString() <= $hasta && $p->hasta->toDateString() >= $desde)->values();
        $mensuales = $mensuales->filter(fn ($p) => $p->mes->toDateString() <= $hasta && $p->mes->copy()->endOfMonth()->toDateString() >= $desde)->values();
        $pagos = DB::table('planilla_trabajadores')->whereIn('planilla_id', $planillas->pluck('id'))->orderBy('orden')->get();
        $sueldos = DB::table('planilla_mensual_personas')->whereIn('planilla_mensual_id', $mensuales->pluck('id'))->orderBy('orden')->get();

        $trabajo = $dias->where('asistio', true);
        $diasConGente = $trabajo->unique('fecha')->count();
        $personaDias = $trabajo->unique(fn ($x) => $x->quien.$x->fecha)->count();
        $cuenta = self::asistencia($dias);
        $columnas = self::columnas($trabajo);
        $porMes = Carbon::parse($desde)->diffInDays($hasta) + 1 > self::DIAS;
        $deObra = $trabajo->where('staff', false);
        $costo = bcadd(self::suma($pagos, 'monto'), self::suma($sueldos, 'monto'), 2);
        $visible = $conPagos || $pagos->unique('dni')->count() !== 1;

        return [
            'proyecto' => $proyecto->only(['id', 'codigo', 'nombre']), 'moneda' => 'PEN', 'desde' => $desde, 'hasta' => $hasta, 'por' => $porMes ? 'mes' : 'dia', 'con_pagos' => $conPagos, 'con_mensual' => $conMensual,
            'total' => ['personas' => $trabajo->unique('quien')->count(), 'en_tareo' => $dias->unique('quien')->count(), 'promedio' => $diasConGente ? round($personaDias / $diasConGente, 1) : null, 'dias' => $diasConGente,
                'horas' => self::suma($trabajo, 'horas'), 'costo' => $visible ? $costo : null] + $cuenta,
            'columnas' => $columnas,
            'tiempo' => self::tiempo($trabajo, $columnas, $desde, $hasta, $porMes),
            'cargos' => self::cargos($trabajo),
            'letras' => RrhhLeyendaTareo::whereIn('id', $dias->pluck('letra')->unique())->orderBy('orden')->get()->map(fn ($l) => $l->only(['id', 'abreviatura', 'descripcion']))->values(),
            'meses' => self::meses($proyecto, $dias),
            'partidas' => self::partidas($horas, $proyecto),
            'horas_cargos' => self::contraApu($horas->groupBy(fn ($x) => PlanillaHoras::cargo($x->cargo)))->map(fn ($x, $c) => ['cargo' => $c] + $x)->sortBy(fn ($x) => self::orden($x['cargo']))->values(),
            'horas_total' => self::contraApu(collect(['' => $horas]))[''],
            'planilla' => [
                'quincenas' => $planillas->map(fn (Planilla $p) => ['desde' => $p->desde->toDateString(), 'hasta' => $p->hasta->toDateString()] + self::pagado($pagos->where('planilla_id', $p->id), $conPagos))->values(),
                'cargos' => $visible ? self::porCargo($pagos, $conPagos) : collect(),
                'mensual' => $mensuales->map(fn (PlanillaMensual $p) => ['mes' => $p->mes->format('Y-m')] + self::pagado($sueldos->where('planilla_mensual_id', $p->id), true))->values(),
            ],
            'personas' => self::personas($dias, $conPagos ? $pagos->concat($sueldos) : collect(), $conPagos),
            'ingresos' => ($movimientos = self::movimientos($todas->filter(fn ($x) => $x->fecha <= $hasta)))->filter(fn ($x) => $x['ingreso'] >= $desde)->sortBy([['ingreso', 'asc'], ['nombre', 'asc']])->values(),
            'salidas' => $movimientos->filter(fn ($x) => $x['salida'] !== null && $x['salida'] >= $desde)->sortBy([['salida', 'asc'], ['nombre', 'asc']])->values(),
            'avisos' => [
                'sin_planilla' => $deObra->pluck('fecha')->merge($horas->pluck('fecha'))->unique()->filter(fn ($f) => ! $planillas->contains(fn ($p) => $p->desde->toDateString() <= $f && $f <= $p->hasta->toDateString()))->map(PlanillaHoras::quincena(...))->unique()->sort()->values(),
                // Días en que solo hay una de las dos cosas: las horas no se pueden comparar.
                'sin_reporte' => $deObra->pluck('fecha')->unique()->diff($horas->pluck('fecha'))->count(), 'sin_tareo' => $horas->pluck('fecha')->unique()->diff($deObra->pluck('fecha'))->count(),
                'horas_tareo' => self::suma($deObra, 'horas'),
            ],
        ];
    }

    /** Cada casilla del tareo de la obra: {quien, nombre, dni, cargo, staff, fecha, letra, horas, asistio, falto, justifico, liquidado}. El DNI es el actual y une a quien fue trabajador y empleado. */
    private static function casillas(Proyecto $p): Collection
    {
        [$asiste, $falta] = HistorialTrabajador::letras($p->empresa_id);
        $sale = RrhhLeyendaTareo::where('empresa_id', $p->empresa_id)->get()->filter(fn ($l) => str_starts_with(mb_strtoupper(Str::ascii($l->descripcion)), 'LIQUIDAD'))->pluck('id')->all();

        return DB::table('tareo_dias as d')->join('tareo_trabajadores as tt', 'tt.id', '=', 'd.tareo_trabajador_id')->join('tareos as t', 't.id', '=', 'tt.tareo_id')
            ->leftJoin('trabajadores as w', 'w.id', '=', 'tt.trabajador_id')->leftJoin('empleados as e', 'e.id', '=', 'tt.empleado_id')->leftJoin('tareo_justificaciones as j', 'j.tareo_dia_id', '=', 'd.id')
            ->where('t.proyecto_id', $p->id)->orderBy('d.fecha')->orderBy('d.id')
            ->selectRaw("tt.trabajador_id, tt.empleado_id, COALESCE(w.dni, e.dni, tt.dni) AS dni, tt.nombre_completo AS nombre, COALESCE(NULLIF(tt.cargo, ''), tt.categoria, '') AS cargo, t.regimen, d.fecha::text AS fecha, d.rrhh_leyenda_tareo_id AS letra, d.horas, COALESCE(j.estado = 'aceptada', false) AS justifico")->get()
            ->each(function ($x) use ($asiste, $falta, $sale) {
                $x->quien = $x->dni ?: ($x->trabajador_id ? "t{$x->trabajador_id}" : "e{$x->empleado_id}");
                $x->nombre = mb_strtoupper($x->nombre);
                $x->staff = $x->trabajador_id === null;
                $x->cargo = PlanillaHoras::cargo($x->cargo);
                [$x->asistio, $x->falto, $x->liquidado] = [in_array($x->letra, $asiste, true), in_array($x->letra, $falta, true), in_array($x->letra, $sale, true)];
            });
    }

    /** Las horas de mano de obra de los reportes aprobados. */
    private static function deLosReportes(Proyecto $p): Collection
    {
        $horas = DB::table('reporte_diario_horas as h')->join('reportes_diarios as r', 'r.id', '=', 'h.reporte_diario_id')->join('presupuesto_partidas as x', 'x.id', '=', 'h.presupuesto_partida_id')->join('proyectos as o', 'o.id', '=', 'r.proyecto_id')
            ->where(fn ($q) => $q->where('o.id', $p->id)->orWhere('o.proyecto_padre_id', $p->id))->where('r.estado', ReporteDiario::APROBADO)->where('h.tipo', 'mano_obra')->orderBy('o.id')->orderBy('x.orden')
            ->get(['x.id', 'x.item', 'x.descripcion', 'o.id as obra_id', 'o.codigo as obra', 'h.clave', 'h.descripcion as cargo', 'h.horas', 'h.horas_apu', DB::raw('r.fecha::text AS fecha')]);
        $originales = HorasApu::originales($horas->pluck('id')->unique());

        // Las horas de un detalle van contra las del APU de su original.
        return $horas->each(fn ($h) => $h->cargo = $originales["{$h->id}|{$h->clave}"] ?? $h->cargo);
    }

    /** Como en el historial: cada persona cuenta una vez al día y la falta justificada no baja su porcentaje. */
    private static function asistencia(Collection $dias): array
    {
        $c = ['asistio' => 0, 'faltas' => 0, 'justificadas' => 0];
        foreach ($dias->groupBy(fn ($x) => $x->quien.'|'.$x->fecha) as $g) {
            if ($g->contains('asistio', true)) {
                $c['asistio']++;
            } elseif ($g->contains('justifico', true)) {
                $c['justificadas']++;
            } elseif ($g->contains('falto', true)) {
                $c['faltas']++;
            }
        }
        $cuentan = $c['asistio'] + $c['faltas'];

        return $c + ['porcentaje' => $cuentan ? round($c['asistio'] * 100 / $cuentan, 1) : null];
    }

    /** Operario, oficial, peón y después las demás. */
    private static function orden(string $cargo): string
    {
        return sprintf('%d%s', array_flip(PlanillaExcel::CATEGORIAS)[$cargo] ?? 9, $cargo);
    }

    /** @return Collection<int, string> los cargos con columna: los que más días trabajaron y, si no caben, «OTROS» */
    private static function columnas(Collection $trabajo): Collection
    {
        $c = $trabajo->countBy('cargo')->sortDesc()->keys();
        $van = $c->count() > self::CARGOS ? $c->take(self::CARGOS - 1) : $c;

        return $van->sortBy(self::orden(...))->values()->when($c->count() > self::CARGOS, fn ($x) => $x->push(self::OTROS));
    }

    /** Personas que trabajaron cada día o, por mes, el promedio de los días con gente. */
    private static function tiempo(Collection $trabajo, Collection $columnas, string $desde, string $hasta, bool $porMes): Collection
    {
        $grupos = $trabajo->groupBy(fn ($x) => $porMes ? substr($x->fecha, 0, 7) : $x->fecha);
        $claves = $porMes ? $grupos->keys()->sort() : collect(range(0, (int) Carbon::parse($desde)->diffInDays($hasta)))->map(fn ($i) => Carbon::parse($desde)->addDays($i)->toDateString());

        return $claves->values()->map(function (string $k) use ($grupos, $columnas, $porMes) {
            $g = $grupos[$k] ?? collect();
            $dias = max(1, $g->unique('fecha')->count());
            $cuantas = fn (Collection $x) => $porMes ? round($x->unique(fn ($y) => $y->quien.$y->fecha)->count() / $dias, 1) : $x->unique('quien')->count();
            // Quien está dos veces el mismo día cuenta en un solo cargo.
            $una = $g->unique(fn ($y) => $y->quien.$y->fecha)->groupBy(fn ($y) => $columnas->contains($y->cargo) ? $y->cargo : self::OTROS);

            return ['clave' => $k, 'personas' => $cuantas($g), 'horas' => self::suma($g, 'horas'), 'dias' => $g->unique('fecha')->count(),
                'cargos' => $columnas->map(fn ($c) => $cuantas($una[$c] ?? collect()))->all()];
        });
    }

    private static function cargos(Collection $trabajo): Collection
    {
        return $trabajo->groupBy('cargo')->map(fn ($g, $c) => ['cargo' => $c, 'personas' => $g->unique('quien')->count(), 'dias' => $g->unique(fn ($x) => $x->quien.$x->fecha)->count(), 'horas' => self::suma($g, 'horas')])
            ->sortBy(fn ($x) => self::orden($x['cargo']))->values();
    }

    /** Mes por mes: los días de cada letra (de todas las personas) y su asistencia. `abierto`: su tareo todavía puede cambiar. */
    private static function meses(Proyecto $p, Collection $dias): Collection
    {
        $abiertos = Tareo::where('proyecto_id', $p->id)->where('estado', '<>', 'cerrado')->get()->map(fn ($t) => sprintf('%d-%02d', $t->anio, $t->mes));

        return $dias->groupBy(fn ($x) => substr($x->fecha, 0, 7))->map(fn (Collection $g, string $mes) => [
            'mes' => $mes, 'abierto' => $abiertos->contains($mes), 'personas' => $g->unique('quien')->count(),
            'letras' => $g->unique(fn ($x) => "{$x->quien}|{$x->fecha}|{$x->letra}")->countBy('letra')->all(),
        ] + self::asistencia($g))->values();
    }

    /** Horas reales y las que pide el APU para ese avance. @return Collection<array-key, array<string, mixed>> */
    private static function contraApu(Collection $grupos): Collection
    {
        return $grupos->map(function (Collection $g) {
            [$reales, $apu] = [self::suma($g, 'horas'), self::suma($g, 'horas_apu')];

            return ['reales' => $reales, 'apu' => $apu, 'diferencia' => bcsub($reales, $apu, 2), 'uso' => bccomp($apu, '0', 2) > 0 ? round((float) $reales * 100 / (float) $apu, 1) : null];
        });
    }

    /** Primero, la que más horas usó de más. */
    private static function partidas(Collection $horas, Proyecto $p): Collection
    {
        return self::contraApu($horas->groupBy('id'))->map(function ($x, $id) use ($horas, $p) {
            $f = $horas->firstWhere('id', $id);

            return ['id' => $id, 'item' => $f->item, 'descripcion' => $f->descripcion, 'obra' => $f->obra_id === $p->id ? null : $f->obra] + $x;
        })->filter(fn ($x) => $x['reales'] !== self::CERO || $x['apu'] !== self::CERO)->sort(fn ($a, $b) => bccomp($b['diferencia'], $a['diferencia'], 2))->values();
    }

    private static function pagado(Collection $pagos, bool $conPagos): array
    {
        $n = $pagos->unique('dni')->count();

        return ['personas' => $n, 'monto' => $conPagos || $n !== 1 ? self::suma($pagos, 'monto') : null];
    }

    /** Lo pagado a cada cargo. Sin $conPagos, el de una sola persona se junta con otros para que no se lea lo suyo. */
    private static function porCargo(Collection $pagos, bool $conPagos): Collection
    {
        $g = $pagos->groupBy(fn ($x) => PlanillaHoras::cargo($x->categoria))->sortBy(fn ($x, $c) => self::orden($c));
        if (! $conPagos) {
            $solos = $g->filter(fn ($x) => $x->unique('dni')->count() === 1);
            if ($solos->isNotEmpty() && $solos->flatten(1)->unique('dni')->count() === 1) {
                $otro = $g->diffKeys($solos)->sortBy(fn ($x) => $x->unique('dni')->count())->keys()->first();
                $solos = $g->filter(fn ($x, $c) => $c === $otro || $solos->has($c));
            }
            if ($solos->isNotEmpty()) {
                $g = $g->diffKeys($solos)->put($solos->keys()->join(', ', ' y '), $solos->flatten(1));
            }
        }

        return $g->map(fn ($x, $c) => ['cargo' => $c] + self::pagado($x, true))->values();
    }

    /** Cada persona con sus días, horas y lo pagado; también la que está en una planilla y no en el tareo. */
    private static function personas(Collection $dias, Collection $pagos, bool $conPagos): Collection
    {
        $pagado = $pagos->groupBy('dni');
        $filas = $dias->groupBy('quien')->map(function (Collection $g, $quien) use ($pagado, $conPagos) {
            $u = $g->last();

            return ['quien' => (string) $quien, 'nombre' => $u->nombre, 'dni' => $u->dni, 'cargo' => $u->cargo, 'staff' => $u->staff, 'horas' => self::suma($g->where('asistio', true), 'horas')]
                + self::asistencia($g) + ['pagado' => $conPagos ? self::suma($pagado[$u->dni ?? ''] ?? [], 'monto') : null, 'en_tareo' => true];
        });
        $solas = $pagado->reject(fn ($g, $dni) => $dias->contains('dni', (string) $dni))->map(fn (Collection $g, $dni) => ['quien' => (string) $dni, 'nombre' => mb_strtoupper($g->last()->nombre), 'dni' => (string) $dni, 'cargo' => PlanillaHoras::cargo((string) ($g->last()->categoria ?? $g->last()->cargo ?? '')),
            'staff' => ! isset($g->last()->categoria), 'horas' => self::CERO, 'asistio' => 0, 'faltas' => 0, 'justificadas' => 0, 'porcentaje' => null, 'pagado' => self::suma($g, 'monto'), 'en_tareo' => false]);

        return $filas->values()->concat($solas->values())->sortBy('nombre')->values();
    }

    /** El ingreso y la salida de cada persona, con todo su tareo en la obra. */
    private static function movimientos(Collection $dias): Collection
    {
        return $dias->groupBy('quien')->map(function (Collection $g) {
            $ultimo = $g->where('liquidado', false)->last()?->fecha ?? '';
            $u = $g->last();

            return ['nombre' => $u->nombre, 'dni' => $u->dni, 'cargo' => $u->cargo, 'ingreso' => $g->first()->fecha, 'salida' => $g->first(fn ($x) => $x->liquidado && $x->fecha > $ultimo)?->fecha];
        })->values();
    }

    private static function suma(iterable $filas, string $campo): string
    {
        return collect($filas)->reduce(fn ($s, $f) => bcadd($s, (string) data_get($f, $campo), 2), self::CERO);
    }
}
