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
 * El costo de la alimentación y del hospedaje del personal, según las órdenes
 * de servicio de sus valorizaciones, en los gastos generales de la obra.
 * - Cada uno va a la línea que eligió el administrador corporativo; sin elegir,
 *   a la única que habla de eso. Si no hay o hay varias, cuenta en el total de
 *   los gastos generales, sin línea.
 */
class ServicioPersonalGasto
{
    public const SERVICIOS = [
        'alimentacion' => ['tabla' => 'alimentacion_gastos', 'palabras' => '/ALIMENTACION|DESAYUNO|ALMUERZO/', 'orden' => 'valorizacion_alimentacion_id', 'valorizacion' => 'valorizacionAlimentacion', 'texto' => 'ALIMENTACIÓN DEL PERSONAL', 'unidad' => 'PLATO', 'cantidad' => 'platos'],
        'hospedaje' => ['tabla' => 'hospedaje_gastos', 'palabras' => '/HOSPEDAJE|ALOJAMIENTO/', 'orden' => 'valorizacion_hospedaje_id', 'valorizacion' => 'valorizacionHospedaje', 'texto' => 'HOSPEDAJE DEL PERSONAL', 'unidad' => 'NOCHE', 'cantidad' => 'noches_pagadas'],
    ];

    /** @return array{gasto_id: ?int, elegido: bool, lineas: Collection} */
    public static function linea(Presupuesto $presupuesto, string $de): array
    {
        $s = self::SERVICIOS[$de];
        $todas = $presupuesto->gastos()->where('es_titulo', false)->orderBy('orden')->get();
        $elegida = DB::table($s['tabla'])->where('proyecto_id', $presupuesto->proyecto_id)->value('presupuesto_gasto_id');
        $elegido = $elegida !== null && $todas->contains('id', $elegida);
        $porNombre = $todas->filter(fn ($g) => preg_match($s['palabras'], HorasTym::clave($g->descripcion)) === 1);

        return ['gasto_id' => $elegido ? (int) $elegida : ($porNombre->count() === 1 ? $porNombre->first()->id : null), 'elegido' => $elegido, 'lineas' => $todas->map->only(['id', 'item', 'descripcion'])->values()];
    }

    public static function elegir(Presupuesto $presupuesto, string $de, int $gastoId, string $quien): void
    {
        if (! $presupuesto->gastos()->where('es_titulo', false)->whereKey($gastoId)->exists()) {
            throw ValidationException::withMessages(['gasto_id' => ['Elige un gasto general de la lista.']]);
        }
        DB::table(self::SERVICIOS[$de]['tabla'])->upsert([['proyecto_id' => $presupuesto->proyecto_id, 'presupuesto_gasto_id' => $gastoId, 'actualizado_nombre' => mb_strtoupper($quien), 'created_at' => now(), 'updated_at' => now()]], ['proyecto_id'], ['presupuesto_gasto_id', 'actualizado_nombre', 'updated_at']);
    }

    /**
     * Una por orden vigente, con los mismos campos que una compra del control.
     *
     * @param  callable(object): ?string  $monto  lo de la orden sin IGV en la moneda del presupuesto
     * @return Collection<int, object>
     */
    public static function ordenes(Proyecto $proyecto, string $de, ?int $gastoId, callable $monto): Collection
    {
        $s = self::SERVICIOS[$de];

        return Orden::where('proyecto_id', $proyecto->id)->whereNotNull($s['orden'])->where('estado', '<>', Orden::ANULADA)
            ->with([$s['valorizacion'], 'tipoOrden:id,abreviatura', 'moneda:id,codigo', 'proveedor:id,razon_social'])->orderBy('fecha')->orderBy('id')->get()
            ->map(function (Orden $o) use ($s, $de, $gastoId, $monto) {
                $v = $o->{$s['valorizacion']};
                $cantidad = (string) $v->hoja[$s['cantidad']];
                $l = (object) (array_fill_keys(['reparto_id', 'presupuesto_partida_id', 'insumo_clave', 'insumo', 'insumo_unidad', 'recurso_clave', 'recurso', 'recurso_unidad', 'centro', 'centro_id', 'centro_adicional_id',
                    'decision_id', 'destino', 'de', 'recibido', 'detalle', 'precio'], null) + [
                        'id' => $de[0].$o->id, 'presupuesto_gasto_id' => $gastoId, 'valorizacion' => $v->nombreCorto(), 'clase' => Requerimiento::CLASE_SERVICIO, 'descripcion' => $de === 'alimentacion' ? "{$s['texto']}, {$v->mes_texto}" : $s['texto'], 'unidad' => $s['unidad'], 'cantidad' => $cantidad, 'orden_cantidad' => $cantidad,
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
