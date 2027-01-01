<?php

namespace App\Services;

use App\Models\Orden;
use App\Models\Presupuesto;
use App\Models\Proyecto;
use App\Models\Requerimiento;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * El costo de la alimentación del personal, según las órdenes de servicio de
 * sus valorizaciones, en los gastos generales de la obra.
 * - Va a la línea que eligió el administrador corporativo; sin elegir, a la
 *   única que habla de alimentación. Si no hay o hay varias, cuenta en el
 *   total de los gastos generales, sin línea.
 */
class AlimentacionGasto
{
    /** @return array{gasto_id: ?int, elegido: bool, lineas: Collection} */
    public static function linea(Presupuesto $presupuesto): array
    {
        $todas = $presupuesto->gastos()->where('es_titulo', false)->orderBy('orden')->get();
        $elegida = DB::table('alimentacion_gastos')->where('proyecto_id', $presupuesto->proyecto_id)->value('presupuesto_gasto_id');
        $elegido = $elegida !== null && $todas->contains('id', $elegida);
        $porNombre = $todas->filter(fn ($g) => preg_match('/ALIMENTACION|DESAYUNO|ALMUERZO/', HorasTym::clave($g->descripcion)) === 1);

        return ['gasto_id' => $elegido ? (int) $elegida : ($porNombre->count() === 1 ? $porNombre->first()->id : null), 'elegido' => $elegido, 'lineas' => $todas->map->only(['id', 'item', 'descripcion'])->values()];
    }

    public static function elegir(Presupuesto $presupuesto, int $gastoId, string $quien): void
    {
        if (! $presupuesto->gastos()->where('es_titulo', false)->whereKey($gastoId)->exists()) {
            throw ValidationException::withMessages(['gasto_id' => ['Elige un gasto general de la lista.']]);
        }
        DB::table('alimentacion_gastos')->upsert([['proyecto_id' => $presupuesto->proyecto_id, 'presupuesto_gasto_id' => $gastoId, 'actualizado_nombre' => mb_strtoupper($quien), 'created_at' => now(), 'updated_at' => now()]], ['proyecto_id'], ['presupuesto_gasto_id', 'actualizado_nombre', 'updated_at']);
    }

    /**
     * Una por orden vigente, con los mismos campos que una compra del control.
     *
     * @param  callable(object): ?string  $monto  lo de la orden sin IGV en la moneda del presupuesto
     * @return Collection<int, object>
     */
    public static function ordenes(Proyecto $proyecto, ?int $gastoId, callable $monto): Collection
    {
        return Orden::where('proyecto_id', $proyecto->id)->whereNotNull('valorizacion_alimentacion_id')->where('estado', '<>', Orden::ANULADA)
            ->with(['valorizacionAlimentacion', 'tipoOrden:id,abreviatura', 'moneda:id,codigo', 'proveedor:id,razon_social'])->orderBy('fecha')->orderBy('id')->get()
            ->map(function (Orden $o) use ($gastoId, $monto) {
                $v = $o->valorizacionAlimentacion;
                $l = (object) (array_fill_keys(['reparto_id', 'presupuesto_partida_id', 'insumo_clave', 'insumo', 'insumo_unidad', 'recurso_clave', 'recurso', 'recurso_unidad', 'centro', 'centro_id', 'centro_adicional_id',
                    'decision_id', 'destino', 'de', 'recibido', 'detalle', 'precio'], null) + [
                        'id' => 'a'.$o->id, 'presupuesto_gasto_id' => $gastoId, 'valorizacion' => $v->nombreCorto(), 'clase' => Requerimiento::CLASE_SERVICIO, 'descripcion' => 'ALIMENTACIÓN DEL PERSONAL, '.$v->mes_texto, 'unidad' => 'PLATO', 'cantidad' => (string) $v->hoja['platos'], 'orden_cantidad' => (string) $v->hoja['platos'],
                        'pedida' => '0', 'equivale' => '1', 'fecha' => $o->fecha->toDateString(), 'area_nombre' => 'del '.$v->desde->format('d/m').' al '.$v->hasta->format('d/m/Y'), 'solicitante_nombre' => $v->elaborado_nombre,
                        'orden_id' => $o->id, 'orden_correlativo' => $o->correlativo, 'orden_anio' => $o->anio, 'orden_fecha' => $o->fecha->toDateString(), 'orden_estado' => $o->estado, 'orden_tipo' => $o->tipoOrden->abreviatura,
                        // El subtotal: sin su IGV, sea el que sea.
                        'incluye_igv' => false, 'moneda' => $o->moneda->codigo, 'proveedor' => $o->proveedor->razon_social, 'total' => (string) $o->subtotal, 'monto' => null,
                    ]);
                $l->monto = $monto($l);

                return $l;
            })->toBase();
    }
}
