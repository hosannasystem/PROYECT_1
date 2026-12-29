<?php

namespace App\Services;

use App\Models\Presupuesto;
use App\Models\PresupuestoPartida;
use App\Models\Proyecto;
use App\Models\ReporteDiario;
use App\Models\Valorizacion;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * «Resumen de metrados»: lo ejecutado de cada partida en cada valorización,
 * sumado de los reportes diarios aprobados. Se valoriza hasta el metrado del
 * presupuesto; lo que pasa se muestra aparte, porque se cobra como adicional.
 */
class ResumenMetrados
{
    /** @param  Collection<int, Valorizacion>  $valorizaciones  de la 1 a la última */
    public static function filas(Proyecto $proyecto, Presupuesto $presupuesto, Collection $valorizaciones): Collection
    {
        $hecho = $valorizaciones->isEmpty() ? collect() : DB::table('reporte_diario_partidas as x')->join('reportes_diarios as r', 'r.id', '=', 'x.reporte_diario_id')
            ->join('valorizaciones as v', fn ($j) => $j->on('v.proyecto_id', '=', 'r.proyecto_id')->whereColumn('r.fecha', '>=', 'v.desde')->whereColumn('r.fecha', '<=', 'v.hasta'))
            ->where('r.proyecto_id', $proyecto->id)->where('r.estado', ReporteDiario::APROBADO)->where('x.metrado', '>', 0)
            ->groupBy('x.presupuesto_partida_id', 'v.numero')->orderBy('v.numero')
            ->selectRaw('x.presupuesto_partida_id AS id, v.numero, SUM(x.metrado) AS metrado')->get()->groupBy('id');

        return $presupuesto->partidas()->get()->filter(fn (PresupuestoPartida $p) => $p->es_titulo || $p->valoriza)
            ->map(fn (PresupuestoPartida $p) => $p->only(['id', 'item', 'nivel', 'es_titulo', 'descripcion', 'unidad', 'metrado'])
                + ($p->es_titulo ? [] : self::deUna($p->metrado ?? '0', $hecho[$p->id] ?? collect())))->values();
    }

    /** @return array{ejecutado: object, acumulado: string, saldo: string, exceso: string} ejecutado: por número de valorización, sin pasar del metrado base */
    private static function deUna(string $base, Collection $suyos): array
    {
        $real = $valorizado = '0.0000';
        $ejecutado = [];
        foreach ($suyos as $x) {
            $real = bcadd($real, $x->metrado, 4);
            $hasta = bccomp($real, $base, 4) > 0 ? bcadd($base, '0', 4) : $real;
            if (bccomp($hasta, $valorizado, 4) > 0) {
                $ejecutado[$x->numero] = bcsub($hasta, $valorizado, 4);
            }
            $valorizado = $hasta;
        }

        return ['ejecutado' => (object) $ejecutado, 'acumulado' => $valorizado, 'saldo' => bcsub($base, $valorizado, 4), 'exceso' => bcsub($real, $valorizado, 4)];
    }

    /**
     * Los reportes diarios contra las valorizaciones: cuántos aprobados tiene cada una, cuántos le faltan aprobar y
     * los aprobados que quedaron fuera de todas.
     *
     * @return array{por_numero: array<int, array{aprobados: int, pendientes: int}>, antes: list<string>, despues: list<string>}
     */
    public static function reportes(Proyecto $proyecto, Collection $valorizaciones): array
    {
        $dias = DB::table('reportes_diarios')->where('proyecto_id', $proyecto->id)->orderBy('fecha')->get([DB::raw('fecha::text AS fecha'), 'estado']);
        $por = [];
        foreach ($valorizaciones as $v) {
            [$si, $no] = $dias->whereBetween('fecha', [$v->desde->toDateString(), $v->hasta->toDateString()])->partition(fn ($d) => $d->estado === ReporteDiario::APROBADO);
            $por[$v->numero] = ['aprobados' => $si->count(), 'pendientes' => $no->count()];
        }
        $aprobados = $dias->where('estado', ReporteDiario::APROBADO)->pluck('fecha');

        return ['por_numero' => $por,
            'antes' => $valorizaciones->isEmpty() ? [] : $aprobados->filter(fn ($f) => $f < $valorizaciones->first()->desde->toDateString())->values()->all(),
            'despues' => $valorizaciones->isEmpty() ? $aprobados->all() : $aprobados->filter(fn ($f) => $f > $valorizaciones->last()->hasta->toDateString())->values()->all()];
    }
}
