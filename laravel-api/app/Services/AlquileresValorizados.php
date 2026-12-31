<?php

namespace App\Services;

use App\Models\Orden;
use App\Models\Proyecto;
use App\Models\Requerimiento;
use Illuminate\Support\Collection;

/**
 * El costo de los equipos alquilados según las órdenes de servicio de sus
 * valorizaciones, para «Control del gasto».
 * - Cada equipo lleva su parte de la orden, según lo que se le paga en la
 *   valorización: así entran la penalidad, las consideraciones y el adelanto.
 * - Va a las partidas de los reportes diarios aprobados que lo trabajaron en
 *   esas fechas, según sus horas. Esas horas ya no cuestan aparte.
 * - Lo de las horas que trabajó y no están en ningún reporte cuenta en el total de la obra, sin partida.
 */
class AlquileresValorizados
{
    /**
     * @param  callable(): Collection<int, object>  $reportadas  las horas de los reportes diarios en las partidas del presupuesto
     * @param  callable(string): ?string  $recursoDe  a qué recurso del APU va ese equipo, si no tiene horas con su nombre
     * @param  callable(object): ?string  $monto  lo de la orden sin IGV en la moneda del presupuesto
     * @return array{lineas: Collection<int, object>, sueltas: Collection<int, object>, cubiertas: array<string, string>}  cubiertas: la orden, por «partida|clave|fecha»
     */
    public static function de(Proyecto $proyecto, callable $reportadas, callable $recursoDe, callable $monto): array
    {
        $r = ['lineas' => collect(), 'sueltas' => collect(), 'cubiertas' => []];
        $ordenes = Orden::where('proyecto_id', $proyecto->id)->whereNotNull('valorizacion_proveedor_id')->where('estado', '<>', Orden::ANULADA)
            ->with(['valorizacion', 'tipoOrden:id,abreviatura', 'moneda:id,codigo', 'proveedor:id,razon_social', 'aprobaciones'])->orderBy('fecha')->orderBy('id')->get();
        if ($ordenes->isEmpty()) {
            return $r;
        }
        $horas = $reportadas()->where('tipo', 'equipo');

        foreach ($ordenes as $o) {
            $h = $o->valorizacion->hoja;
            $base = self::linea($o, $h);
            $total = $monto($base);
            $subtotal = $base->total;
            $equipos = collect($h['equipos'])->filter(fn ($e) => $e['neto'] > 0)->values();
            // Solo un adelanto o un monto agregado: no es de las horas de nadie.
            $partes = self::repartir($subtotal, $equipos->map(fn ($e) => (float) $e['neto'])->all());
            $montos = $total === null ? [] : self::repartir($total, $equipos->map(fn ($e) => (float) $e['neto'])->all());
            if ($partes === []) {
                $r['sueltas']->push(self::con($base, ['monto' => $total]));

                continue;
            }
            foreach ($equipos as $k => $e) {
                $suya = self::con($base, ['descripcion' => "{$e['codigo']} — {$e['equipo']}", 'unidad' => 'HM', 'precio' => $e['precio'], 'orden_cantidad' => (string) $e['horas'], 'cantidad' => (string) $e['horas'],
                    'total' => $partes[$k], 'monto' => $montos[$k] ?? null]);
                $enFechas = $horas->filter(fn ($x) => $x->fecha >= $h['desde'] && $x->fecha <= $h['hasta']);
                $nombre = HorasTym::clave($e['equipo']);
                $trabajo = $enFechas->filter(fn ($x) => HorasTym::clave($x->descripcion) === $nombre);
                if ($trabajo->isEmpty() && ($clave = $recursoDe($nombre)) !== null) {
                    $trabajo = $enFechas->where('clave', $clave);
                }
                if ($trabajo->isEmpty()) {
                    $r['sueltas']->push($suya);

                    continue;
                }
                $grupos = $trabajo->groupBy(fn ($x) => "{$x->partida}|{$x->clave}")->values();
                $pesos = $grupos->map(fn (Collection $g) => (float) $g->sum('horas'))->all();
                // Las que marcó el horómetro o, sin partes, las que se pagan: si faltan reportes, lo suyo no se le carga a las partidas que sí los tienen.
                $faltan = round(($e['trabajadas'] > 0 ? $e['trabajadas'] : $e['horas']) - array_sum($pesos), 2);
                if ($faltan > 0) {
                    $pesos[] = $faltan;
                }
                [$totales, $susMontos] = [self::repartir($suya->total, $pesos), $suya->monto === null ? [] : self::repartir($suya->monto, $pesos)];
                foreach ($grupos as $i => $g) {
                    $r['lineas']->push(self::con($suya, ['presupuesto_partida_id' => $g[0]->partida, 'recurso_clave' => $g[0]->clave, 'recurso' => $g[0]->descripcion, 'recurso_unidad' => $g[0]->unidad,
                        'orden_cantidad' => $g->reduce(fn ($s, $x) => bcadd($s, $x->horas, 2), '0.00'), 'total' => $totales[$i], 'monto' => $susMontos[$i] ?? null]));
                }
                if ($faltan > 0) {
                    $r['sueltas']->push(self::con($suya, ['orden_cantidad' => (string) $faltan, 'cantidad' => (string) $faltan, 'total' => end($totales), 'monto' => $suya->monto === null ? null : end($susMontos)]));
                }
                // Sin tipo de cambio la orden todavía no suma: las horas siguen contando.
                foreach ($suya->monto === null ? [] : $trabajo as $x) {
                    $r['cubiertas']["{$x->partida}|{$x->clave}|{$x->fecha}"] = $base->orden_tipo.' '.$o->numero;
                }
            }
        }

        return $r;
    }

    /** Sin perder ni un céntimo. @param  array<int, float>  $pesos  @return array<int, string> */
    private static function repartir(string $monto, array $pesos): array
    {
        return RepartoPorDias::segun($monto, $pesos);
    }

    /** Con los mismos campos que una compra del control. */
    private static function linea(Orden $o, array $h): object
    {
        return (object) (array_fill_keys(['reparto_id', 'presupuesto_partida_id', 'presupuesto_gasto_id', 'insumo_clave', 'insumo', 'insumo_unidad', 'recurso_clave', 'recurso', 'recurso_unidad', 'centro', 'centro_id', 'centro_adicional_id',
            'decision_id', 'destino', 'de', 'recibido', 'detalle', 'precio'], null) + [
                'id' => 'v'.$o->id, 'valorizacion' => $o->valorizacion->nombreCorto(), 'clase' => Requerimiento::CLASE_SERVICIO, 'descripcion' => 'ALQUILER DE EQUIPOS', 'unidad' => 'GLB', 'cantidad' => '1', 'orden_cantidad' => '1',
                'pedida' => '0', 'equivale' => '1', 'fecha' => $h['fecha'], 'area_nombre' => 'del '.date('d/m', strtotime($h['desde'])).' al '.date('d/m/Y', strtotime($h['hasta'])), 'solicitante_nombre' => $o->valorizacion->elaborado_nombre,
                'orden_id' => $o->id, 'orden_correlativo' => $o->correlativo, 'orden_anio' => $o->anio, 'orden_fecha' => $o->fecha->toDateString(), 'orden_estado' => $o->estado, 'orden_tipo' => $o->tipoOrden->abreviatura,
                'incluye_igv' => false, 'moneda' => $o->moneda->codigo, 'proveedor' => $o->proveedor->razon_social, 'total' => (string) $o->subtotal, 'monto' => null,
            ]);
    }

    private static function con(object $l, array $campos): object
    {
        return (object) ($campos + (array) $l);
    }
}
