<?php

namespace App\Services;

use App\Models\Cronograma;
use App\Models\Presupuesto;
use App\Models\Proyecto;
use App\Models\Valorizacion;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Lo que tocaba avanzar en cada valorización según el cronograma contra lo que
 * se valorizó, sin IGV y en % del presupuesto.
 *
 * - Lo programado sigue la curva S: dentro de un periodo del cronograma, en
 *   proporción a sus días; cuando el cronograma termina, 100 %.
 * - Una valorización cerrada se compara con el cronograma que valía al cerrarla;
 *   las demás, con el vigente.
 */
class ProgramadoEjecutado
{
    /**
     * @param  Collection<int, Valorizacion>  $todas  de la 1 a la última
     * @param  Collection<int, array<string, mixed>>  $pagos  de PagoValorizacion::todas()
     * @return list<array<string, mixed>> por valorización; vacía si la obra no tiene cronograma conforme
     */
    public static function de(Proyecto $proyecto, Presupuesto $presupuesto, Collection $todas, Collection $pagos): array
    {
        $versiones = Cronograma::where('proyecto_id', $proyecto->id)->whereNotNull('conforme_en')->orderByDesc('version')->get();
        $total = $presupuesto->resumen()['subtotal'];
        if ($versiones->isEmpty() || bccomp($total, '0', 2) <= 0) {
            return [];
        }
        $curvas = [];
        $acumulado = '0.00';
        $filas = [];
        foreach ($todas as $v) {
            $c = ($v->cerrado_en ? $versiones->first(fn ($x) => $x->conforme_en <= $v->cerrado_en) : null) ?? $versiones->first();
            $curva = $curvas[$c->id] ??= self::curva($c);
            $hasta = self::al($curva, $v->hasta);
            $antes = self::al($curva, $v->desde->copy()->subDay());
            $hecho = $pagos[$v->id]['valorizacion'];
            $acumulado = bcadd($acumulado, $hecho, 2);
            $monto = fn (float $pct) => number_format((float) $total * $pct / 100, 2, '.', '');
            $pct = fn (string $n) => (float) $n * 100 / (float) $total;
            $diferencia = round($pct($acumulado) - $hasta, 2);
            $filas[] = [
                'id' => $v->id, 'numero' => $v->numero, 'cronograma' => $c->version,
                'programado' => ['periodo' => round($hasta - $antes, 2), 'acumulado' => round($hasta, 2), 'monto' => bcsub($monto($hasta), $monto($antes), 2), 'monto_acumulado' => $monto($hasta)],
                'ejecutado' => ['periodo' => round($pct($hecho), 2), 'acumulado' => round($pct($acumulado), 2), 'monto' => $hecho, 'monto_acumulado' => $acumulado],
                'diferencia' => $diferencia, 'diferencia_monto' => bcsub($acumulado, $monto($hasta), 2),
                'estado' => $diferencia > 0 ? 'adelantada' : ($diferencia < 0 ? 'atrasada' : 'al_dia'),
            ];
        }

        return $filas;
    }

    /** @return list<array{desde: Carbon, hasta: Carbon, acumulado: float}> cada periodo con el % al que se llega */
    private static function curva(Cronograma $c): array
    {
        $montos = DB::table('cronograma_partidas')->whereIn('cronograma_periodo_id', $c->periodos->pluck('id'))->groupBy('cronograma_periodo_id')
            ->selectRaw('cronograma_periodo_id AS id, SUM(monto) AS monto')->pluck('monto', 'id');
        $total = (float) $montos->sum();
        $va = 0.0;

        return $c->periodos->map(function ($p) use ($montos, $total, &$va) {
            $va += (float) ($montos[$p->id] ?? 0);

            return ['desde' => $p->desde, 'hasta' => $p->hasta, 'acumulado' => $total > 0 ? $va * 100 / $total : 0.0];
        })->all();
    }

    /** El % programado al terminar ese día. */
    private static function al(array $curva, Carbon $fecha): float
    {
        $antes = 0.0;
        foreach ($curva as $p) {
            if ($fecha->lt($p['desde'])) {
                return $antes;
            }
            if ($fecha->lt($p['hasta'])) {
                return $antes + ($p['acumulado'] - $antes) * ($p['desde']->diffInDays($fecha) + 1) / ($p['desde']->diffInDays($p['hasta']) + 1);
            }
            $antes = $p['acumulado'];
        }

        return $antes;
    }
}
