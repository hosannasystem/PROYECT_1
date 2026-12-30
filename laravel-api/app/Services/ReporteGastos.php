<?php

namespace App\Services;

use App\Models\Presupuesto;
use App\Models\Proyecto;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Reporte de gastos de una obra entre dos fechas, con las mismas cuentas de
 * «Control del gasto»: con todas las fechas da el mismo total. Sin IGV.
 * - «En estas fechas» es de DESDE a HASTA; «acumulado», trámite y saldo, desde
 *   el inicio hasta HASTA.
 * - Una línea de gastos generales suele ser una sola persona: sin $conPersonal, lo
 *   pagado en las planillas mensuales va en los totales y no en su línea.
 * - Hasta 31 días el gasto se ve día por día; con más, por mes.
 */
class ReporteGastos
{
    public const GRUPOS = ['mano_obra' => 'Mano de obra', 'material' => 'Materiales', 'equipo' => 'Equipos', 'herramienta' => 'Herramientas', 'subcontrato' => 'Subcontratos',
        'costo_directo' => 'Costo directo', 'reembolsable' => 'Reembolsables', 'sin_apu' => 'Partidas sin APU', 'gastos_generales' => 'Gastos generales', 'fuera' => 'Fuera de presupuesto'];

    public const DESTINOS = ['utilidad' => 'De la utilidad', 'partida' => 'Del saldo de una partida', 'gasto' => 'De un gasto general', 'sin_decidir' => 'Sin decidir'];

    private const DIAS = 31;

    /** @return ?array<string, mixed>  null si la obra no tiene presupuesto */
    public static function de(Proyecto $proyecto, ?string $desde = null, ?string $hasta = null, bool $conPersonal = true): ?array
    {
        $control = ControlGasto::de($proyecto);
        if (! $control) {
            return null;
        }
        ['resumen' => $r, 'movimientos' => $todos, 'sin_cambio' => $sinCambio] = $control->movimientos();
        $hoy = now('America/Lima')->toDateString();
        // Sin fechas, toda la obra: también lo que ya se registró hasta un día más adelante (la planilla del mes).
        $hasta ??= max($desde ?? $hoy, $hoy, $todos->max('fecha') ?? $hoy);
        $desde ??= min($hasta, $todos->min('fecha') ?? substr($hoy, 0, 8).'01');

        $van = $todos->filter(fn ($m) => $m['fecha'] <= $hasta);
        $en = $van->filter(fn ($m) => $m['fecha'] >= $desde);
        $gastado = $en->where('gastado', true);
        $presupuesto = Presupuesto::where('proyecto_id', $proyecto->id)->firstOrFail();
        $grupos = self::grupos($presupuesto, $r, $van, $en);
        $total = array_map(fn ($c) => self::suma($grupos, $c), array_combine($c = ['presupuesto', 'periodo', 'acumulado', 'tramite', 'saldo'], $c));
        [$partidas, $gastos] = self::lineas($r, ...array_map(fn ($c) => $conPersonal ? $c : $c->reject(fn ($m) => $m['gasto_id'] !== null && $m['linea'] === null), [$van, $en]));

        return [
            'proyecto' => $proyecto->only(['id', 'codigo', 'nombre']), 'moneda' => $presupuesto->moneda, 'desde' => $desde, 'hasta' => $hasta,
            'total' => $total + ['avance' => self::parte(self::suma($grupos->where('clave', '<>', 'fuera'), 'acumulado'), $total['presupuesto'])],
            'grupos' => $grupos,
            'por' => $por = Carbon::parse($desde)->diffInDays(Carbon::parse($hasta)) < self::DIAS ? 'dia' : 'mes',
            'tiempo' => self::tiempo($gastado, $van->where('gastado', true)->filter(fn ($m) => $m['fecha'] < $desde), $desde, $hasta, $por),
            'partidas' => $partidas, 'gastos' => $gastos,
            'proveedores' => self::proveedores($en),
            'fuera' => self::fuera($en),
            'avisos' => ['sin_cambio' => $sinCambio->filter(fn ($f) => $f >= $desde && $f <= $hasta)->count(), 'sin_planilla' => $r['planillas']['faltan'] ?? [],
                'sin_enlazar' => collect($r['horas'] ?? [])->sum('sin_enlazar'),
                'personal_en_total' => ! $conPersonal && $van->contains(fn ($m) => $m['grupo'] === 'gastos_generales' && $m['linea'] === null)],
        ];
    }

    /** Lo presupuestado de cada grupo contra lo gastado. */
    private static function grupos(Presupuesto $p, array $r, Collection $van, Collection $en): Collection
    {
        $gg = $r['gastos_generales'];
        $previsto = ['gastos_generales' => bcadd($gg['total']['presupuestado'], $gg['no_se_compran_total'], 2), 'fuera' => '0.00'];
        if ($r['tym']) {
            $previsto += ['costo_directo' => bcadd($r['costo_directo']['total']['presupuestado'], $r['costo_directo']['no_se_compran_total'], 2), 'reembolsable' => $r['costo_directo']['reembolsables']['total']['presupuestado']];
        } else {
            foreach (['mano_obra', 'material', 'equipo', 'herramienta', 'subcontrato'] as $g) {
                $previsto[$g] = self::suma($r['partidas']->map(fn ($f) => $f['grupos'][$g] ?? null)->filter(), 'presupuestado');
            }
            // Lo que ningún APU explica; unos céntimos son redondeo y van al grupo mayor.
            $falta = bcsub($p->total, array_reduce(array_intersect_key($previsto, ['mano_obra' => 1, 'material' => 1, 'equipo' => 1, 'herramienta' => 1, 'subcontrato' => 1]), fn ($s, $x) => bcadd($s, $x, 2), '0'), 2);
            if (abs((float) $falta) >= 1) {
                $previsto['sin_apu'] = $falta;
            }
        }

        return collect(self::GRUPOS)->map(function (string $texto, string $g) use ($previsto, $van, $en) {
            [$suyos, $periodo] = [$van->where('grupo', $g), $en->where('grupo', $g)->where('gastado', true)];
            if (! isset($previsto[$g]) && $suyos->isEmpty()) {
                return null;
            }

            return ['clave' => $g, 'texto' => $texto] + self::cifras($previsto[$g] ?? '0.00', $suyos, $periodo);
        })->filter(fn ($f) => $f && ($f['clave'] !== 'fuera' && bccomp($f['presupuesto'], '0', 2) !== 0 || bccomp($f['acumulado'], '0', 2) !== 0 || bccomp($f['tramite'], '0', 2) !== 0))->values();
    }

    /** Las partidas y los gastos generales con algún gasto hasta HASTA; primero, lo que más gastó en estas fechas. @return array{0: Collection, 1: Collection} */
    private static function lineas(array $r, Collection $van, Collection $en): array
    {
        $previstas = $r['tym'] ? $r['costo_directo']['filas']->concat($r['costo_directo']['reembolsables']['filas'])->map(fn ($f) => $f + ['previsto' => $f['presupuestado']])
            : $r['partidas']->map(fn ($f) => $f + ['previsto' => self::suma($f['grupos'], 'presupuestado')]);
        $ver = function (Collection $filas, string $columna) use ($van, $en) {
            [$suyos, $periodo] = [$van->whereNotNull($columna)->groupBy($columna), $en->where('gastado', true)->whereNotNull($columna)->groupBy($columna)];

            return $filas->filter(fn ($f) => $suyos->has($f['id']))->map(function ($f) use ($suyos, $periodo) {
                $c = self::cifras($f['previsto'], $suyos[$f['id']], $periodo[$f['id']] ?? collect());

                return ['id' => $f['id'], 'item' => $f['item'], 'descripcion' => $f['descripcion']] + $c + ['pasada' => bccomp($c['saldo'], '0', 2) < 0];
            })->sort(fn ($a, $b) => bccomp($b['periodo'], $a['periodo'], 2) ?: bccomp($b['acumulado'], $a['acumulado'], 2))->values();
        };

        return [$ver($previstas, 'partida_id'), $ver($r['gastos_generales']['filas']->map(fn ($f) => $f + ['previsto' => $f['presupuestado']]), 'gasto_id')];
    }

    /** @return array{presupuesto: string, periodo: string, acumulado: string, tramite: string, saldo: string, avance: ?float} */
    private static function cifras(string $presupuesto, Collection $hastaHoy, Collection $periodo): array
    {
        [$gastado, $tramite] = $hastaHoy->partition('gastado')->map(fn ($g) => self::suma($g, 'monto'))->all();

        return ['presupuesto' => $presupuesto, 'periodo' => self::suma($periodo, 'monto'), 'acumulado' => $gastado, 'tramite' => $tramite,
            'saldo' => bcsub($presupuesto, bcadd($gastado, $tramite, 2), 2), 'avance' => self::parte($gastado, $presupuesto)];
    }

    /** Todos los días o meses entre las fechas, también los que no tienen gasto. */
    private static function tiempo(Collection $gastado, Collection $antes, string $desde, string $hasta, string $por): Collection
    {
        $largo = $por === 'dia' ? 10 : 7;
        $suyos = $gastado->groupBy(fn ($m) => substr($m['fecha'], 0, $largo));
        $acumulado = self::suma($antes, 'monto');
        $r = collect();
        for ($d = Carbon::parse($por === 'dia' ? $desde : substr($desde, 0, 7).'-01'); $d->toDateString() <= $hasta; $por === 'dia' ? $d->addDay() : $d->addMonthNoOverflow()) {
            $k = substr($d->toDateString(), 0, $largo);
            $g = $suyos[$k] ?? collect();
            $monto = self::suma($g, 'monto');
            $acumulado = bcadd($acumulado, $monto, 2);
            $r->push(['clave' => $k, 'monto' => $monto, 'acumulado' => $acumulado, 'grupos' => (object) $g->groupBy('grupo')->map(fn ($x) => self::suma($x, 'monto'))->all()]);
        }

        return $r;
    }

    /** Las compras de estas fechas por proveedor, de mayor a menor. */
    private static function proveedores(Collection $en): Collection
    {
        return $en->whereNotNull('linea')->groupBy(fn ($m) => $m['linea']->proveedor ?? 'SIN PROVEEDOR')->map(function (Collection $g, string $nombre) {
            [$gastado, $tramite] = $g->partition('gastado')->all();

            return ['proveedor' => $nombre, 'ordenes' => $g->pluck('linea.orden_id')->filter()->unique()->count(), 'gastado' => self::suma($gastado, 'monto'), 'tramite' => self::suma($tramite, 'monto')];
        })->sort(fn ($a, $b) => bccomp($b['gastado'], $a['gastado'], 2) ?: bccomp($b['tramite'], $a['tramite'], 2))->values();
    }

    /** Lo comprado en estas fechas sin estar en el presupuesto, según de dónde salió. */
    private static function fuera(Collection $en): Collection
    {
        $suyos = $en->filter(fn ($m) => $m['linea'] && ($m['linea']->destino !== null || $m['grupo'] === 'fuera'))->groupBy(fn ($m) => $m['linea']->destino ?? 'sin_decidir');

        return collect(self::DESTINOS)->filter(fn ($t, $d) => $suyos->has($d))->map(function (string $texto, string $d) use ($suyos) {
            [$gastado, $tramite] = $suyos[$d]->partition('gastado')->all();

            return ['clave' => $d, 'texto' => $texto, 'compras' => $suyos[$d]->pluck('linea.id')->unique()->count(), 'gastado' => self::suma($gastado, 'monto'), 'tramite' => self::suma($tramite, 'monto')];
        })->values();
    }

    private static function parte(string $a, string $b): ?float
    {
        return bccomp($b, '0', 2) > 0 ? round((float) $a * 100 / (float) $b, 2) : null;
    }

    private static function suma(iterable $filas, string $campo): string
    {
        return collect($filas)->reduce(fn ($s, $f) => bcadd($s, $f[$campo], 2), '0.00');
    }
}
