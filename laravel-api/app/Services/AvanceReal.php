<?php

namespace App\Services;

use App\Models\Apu;
use App\Models\PresupuestoPartida;
use App\Models\Proyecto;
use App\Models\ReporteDiario;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * El avance real de una obra para la curva S: lo que valen, a costo directo,
 * los metrados de los reportes diarios aprobados. De cada partida se cuenta
 * hasta el metrado del presupuesto: así lo que una pasa no tapa lo que a otra
 * le falta.
 */
class AvanceReal
{
    /**
     * @param  Collection<int, PresupuestoPartida>  $partidas  las del presupuesto
     * @return array{dias: list<array{fecha: string, monto: string}>, topadas: list<string>} lo de cada día y los ítems que pasaron
     */
    public static function de(Proyecto $proyecto, Collection $partidas): array
    {
        $partidas = $partidas->filter(fn (PresupuestoPartida $p) => ! $p->es_titulo && $p->valoriza && $p->metrado !== null && bccomp($p->metrado, '0', 4) > 0)->keyBy('id');
        $filas = DB::table('reporte_diario_partidas as x')->join('reportes_diarios as r', 'r.id', '=', 'x.reporte_diario_id')
            ->where('r.proyecto_id', $proyecto->id)->where('r.estado', ReporteDiario::APROBADO)->orderBy('r.fecha')
            ->get([DB::raw('r.fecha::text AS fecha'), 'x.presupuesto_partida_id as id', 'x.metrado']);
        $van = $valen = $dias = $topadas = [];
        foreach ($filas as $f) {
            $dias[$f->fecha] ??= '0.00';
            if (! $p = $partidas[$f->id] ?? null) {
                continue;
            }
            $van[$p->id] = bcadd($van[$p->id] ?? '0', $f->metrado, 4);
            $pasa = bccomp($van[$p->id], $p->metrado, 4) > 0;
            if ($pasa) {
                $topadas[$p->id] = $p->item;
            }
            // Se redondea lo acumulado: la partida terminada vale justo su parcial.
            $vale = $pasa ? bcadd($p->parcial, '0', 2) : Apu::redondear(bcdiv(bcmul($p->parcial, $van[$p->id], 8), $p->metrado, 8), 2);
            $dias[$f->fecha] = bcadd($dias[$f->fecha], bcsub($vale, $valen[$p->id] ?? '0', 2), 2);
            $valen[$p->id] = $vale;
        }

        return ['dias' => array_map(fn ($fecha, $monto) => ['fecha' => $fecha, 'monto' => $monto], array_keys($dias), $dias), 'topadas' => array_values($topadas)];
    }
}
