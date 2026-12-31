<?php

namespace App\Services;

use App\Models\Comprobante;
use App\Models\CuentaEmpleado;
use Illuminate\Support\Facades\DB;

/**
 * El administrador corporativo aprueba o rechaza cada comprobante recibido
 * (de obra o corporativo) antes de que Logística programe su pago. Mientras
 * el pago no se programe, puede cambiar su respuesta.
 */
class RevisionComprobantes
{
    public static function puede(CuentaEmpleado $cuenta): bool
    {
        return AprobacionPrecios::administradoresCorporativos($cuenta->empresa_id)->where('cuenta_empleado_id', $cuenta->id)->exists();
    }

    public static function revisar(CuentaEmpleado $cuenta, Comprobante $comprobante, string $revision, ?string $motivo): Comprobante
    {
        $quien = AprobacionPrecios::administradoresCorporativos($cuenta->empresa_id)->where('cuenta_empleado_id', $cuenta->id)->orderBy('id')->first();
        abort_unless($quien !== null, 403, 'Los comprobantes los revisa el administrador corporativo.');

        return DB::transaction(function () use ($quien, $comprobante, $revision, $motivo) {
            $c = Comprobante::whereKey($comprobante->id)->lockForUpdate()->first();
            abort_unless($c->estado === Comprobante::ENVIADO, 409, 'El proveedor anuló este comprobante.');
            abort_if($c->programacion()->exists(), 409, 'Ya tiene su pago programado: primero Logística debe quitar la programación.');
            $c->forceFill(['revision' => $revision, 'revision_motivo' => $revision === Comprobante::RECHAZADA ? $motivo : null, 'revisado_en' => now(),
                'revisado_por' => $quien->id, 'revisado_nombre' => $quien->nombre_completo])->save();

            return $c;
        });
    }
}
