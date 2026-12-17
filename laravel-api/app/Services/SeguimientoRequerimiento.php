<?php

namespace App\Services;

use App\Models\Requerimiento;
use App\Models\RequerimientoItemAsignacion;

/**
 * Calcula el estado de un requerimiento aprobado según sus productos
 * enviados a proveedores (el logístico ya no lo cambia a mano):
 *
 *  1. algún producto sin proveedor vigente → aprobado (pendiente por enviar)
 *  2. algún producto observado por el proveedor → observado
 *  3. todos los productos con OK del proveedor → atendido
 *  4. algunos con OK y otros sin respuesta → parcial (atendido parcialmente)
 *  5. ninguno con OK → enviado
 *
 * Llamarlo dentro de la misma transacción que cambia las asignaciones.
 */
class SeguimientoRequerimiento
{
    /** Devuelve el estado nuevo (no toca pendientes, rechazados ni anulados). */
    public function recalcular(Requerimiento $requerimiento): string
    {
        $req = Requerimiento::whereKey($requerimiento->id)->lockForUpdate()->firstOrFail();
        if (! in_array($req->estado, Requerimiento::ESTADOS_LOGISTICA, true)) {
            return $req->estado;
        }

        $estados = $req->items()->with('asignacionVigente:id,requerimiento_item_id,estado')->get()
            ->map(fn ($item) => $item->asignacionVigente?->estado);

        $nuevo = match (true) {
            $estados->isEmpty() || $estados->contains(null) => Requerimiento::APROBADO,
            $estados->contains(RequerimientoItemAsignacion::OBSERVADO) => Requerimiento::OBSERVADO,
            $estados->every(fn ($e) => $e === RequerimientoItemAsignacion::ATENDIDO) => Requerimiento::ATENDIDO,
            $estados->contains(RequerimientoItemAsignacion::ATENDIDO) => Requerimiento::PARCIAL,
            default => Requerimiento::ENVIADO,
        };

        $cambios = ['estado' => $nuevo];
        if ($nuevo !== Requerimiento::APROBADO && $req->enviado_en === null) {
            $cambios['enviado_en'] = now();
        }
        if ($nuevo === Requerimiento::ATENDIDO && $req->estado !== Requerimiento::ATENDIDO) {
            $cambios['atendido_en'] = now();
            $cambios['atendido_por'] = null; // lo atendió el proveedor, no un logístico
        } elseif ($nuevo !== Requerimiento::ATENDIDO) {
            $cambios['atendido_en'] = null;
            $cambios['atendido_por'] = null;
        }

        $req->forceFill($cambios)->save();
        $requerimiento->setRawAttributes($req->getAttributes(), true);

        return $nuevo;
    }
}
