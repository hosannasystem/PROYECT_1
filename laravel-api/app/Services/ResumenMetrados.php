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
 * «Resumen de metrados»: lo que se valoriza de cada partida en cada
 * valorización. Se propone lo hecho hasta su cierre, según los reportes diarios
 * aprobados, menos lo ya valorizado; Control de proyecto puede ajustarlo con su
 * motivo, y lo que deja de valorizar se propone en la siguiente. Nunca pasa del
 * metrado del presupuesto: el exceso se muestra aparte, porque se cobra como
 * adicional. Las cerradas tienen sus metrados fijos (valorizacion_metrados).
 */
class ResumenMetrados
{
    /** @param  Collection<int, Valorizacion>  $valorizaciones  de la 1 a la última */
    public static function filas(Proyecto $proyecto, Presupuesto $presupuesto, Collection $valorizaciones): Collection
    {
        $hecho = $valorizaciones->isEmpty() ? collect() : DB::table('reporte_diario_partidas as x')->join('reportes_diarios as r', 'r.id', '=', 'x.reporte_diario_id')
            ->join('valorizaciones as v', fn ($j) => $j->on('v.proyecto_id', '=', 'r.proyecto_id')->whereColumn('r.fecha', '>=', 'v.desde')->whereColumn('r.fecha', '<=', 'v.hasta'))
            ->where('r.proyecto_id', $proyecto->id)->where('r.estado', ReporteDiario::APROBADO)->where('x.metrado', '>', 0)
            ->groupBy('x.presupuesto_partida_id', 'v.id')
            ->selectRaw('x.presupuesto_partida_id AS id, v.id AS val, SUM(x.metrado) AS metrado')->get()->groupBy('id')->map(fn ($g) => $g->pluck('metrado', 'val'));
        $ajustes = self::porPartida('valorizacion_ajustes', $valorizaciones);
        $fijos = self::porPartida('valorizacion_metrados', $valorizaciones);

        return $presupuesto->partidas()->get()->filter(fn (PresupuestoPartida $p) => $p->es_titulo || $p->valoriza)
            ->map(fn (PresupuestoPartida $p) => $p->only(['id', 'item', 'nivel', 'es_titulo', 'descripcion', 'unidad', 'metrado'])
                + ($p->es_titulo ? [] : self::deUna($p->metrado ?? '0', $valorizaciones, $hecho[$p->id] ?? collect(), $ajustes[$p->id] ?? collect(), $fijos[$p->id] ?? collect())))->values();
    }

    /** id de la partida => id de la valorización => su fila. */
    private static function porPartida(string $tabla, Collection $valorizaciones): Collection
    {
        return DB::table($tabla)->whereIn('valorizacion_id', $valorizaciones->pluck('id'))->get()->groupBy('presupuesto_partida_id')->map->keyBy('valorizacion_id');
    }

    /**
     * Por número de valorización: propuesto (según los reportes) y ejecutado (lo que se valoriza), sin los ceros, y ajustes.
     *
     * @return array{propuesto: object, ejecutado: object, ajustes: object, acumulado: string, saldo: string, exceso: string}
     */
    private static function deUna(string $base, Collection $valorizaciones, Collection $hecho, Collection $ajustes, Collection $fijos): array
    {
        $menor = fn (string $a, string $b) => bccomp($a, $b, 4) < 0 ? $a : $b;
        $mas = fn (string $a) => bccomp($a, '0', 4) > 0 ? $a : '0.0000';
        $base = bcadd($base, '0', 4);
        $real = $valorizado = '0.0000';
        [$propuesto, $ejecutado, $suyos] = [[], [], []];
        foreach ($valorizaciones as $v) {
            $real = bcadd($real, $hecho[$v->id] ?? '0', 4);
            $ajuste = $ajustes[$v->id] ?? null;
            if ($v->cerrado_en) {
                $segun = $fijos[$v->id]->propuesto ?? '0.0000';
                $va = $fijos[$v->id]->metrado ?? '0.0000';
            } else {
                $segun = $mas(bcsub($menor($real, $base), $valorizado, 4));
                $va = $ajuste ? $menor($ajuste->metrado, $mas(bcsub($base, $valorizado, 4))) : $segun;
            }
            if (bccomp($segun, '0', 4) > 0) {
                $propuesto[$v->numero] = $segun;
            }
            if (bccomp($va, '0', 4) > 0) {
                $ejecutado[$v->numero] = $va;
            }
            if ($ajuste) {
                $suyos[$v->numero] = ['motivo' => $ajuste->motivo, 'nombre' => $ajuste->ajustado_nombre];
            }
            $valorizado = bcadd($valorizado, $va, 4);
        }

        return ['propuesto' => (object) $propuesto, 'ejecutado' => (object) $ejecutado, 'ajustes' => (object) $suyos,
            'acumulado' => $valorizado, 'saldo' => bcsub($base, $valorizado, 4), 'exceso' => $mas(bcsub($real, $base, 4))];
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
