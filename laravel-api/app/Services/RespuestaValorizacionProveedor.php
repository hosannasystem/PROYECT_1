<?php

namespace App\Services;

use App\Models\Proveedor;
use App\Models\ValorizacionProveedor;
use App\Models\ValorizacionProveedorPaso as Paso;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * «Mis valorizaciones» del proveedor: ve las que el logístico le envió y las
 * aprueba o las observa con un comentario.
 *
 * - Son suyas por el RUC con el que se enviaron (el de la hoja guardada), no
 *   por el del contrato, que puede cambiar después de anularla.
 * - Si la observó, puede volver a responder. Si la aprobó, ya no.
 * - Su respuesta no cambia los montos ni las aprobaciones de la empresa: si
 *   tiene razón, el gerente la anula y se vuelve a hacer.
 */
class RespuestaValorizacionProveedor
{
    /** Lo de cada equipo que va en su PDF. Los avisos internos no se le mandan. */
    private const EQUIPO = ['item_id', 'codigo', 'equipo', 'precio', 'inicial', 'final', 'horometro', 'calentamiento', 'mantenimiento', 'trabajadas', 'horas', 'dias', 'dias_no_disponibles', 'disponibilidad',
        'monto', 'penalidad_pct', 'penalidad', 'ajuste_monto', 'neto', 'consideraciones', 'observacion'];

    public static function suyas(Proveedor $prov): Builder
    {
        return ValorizacionProveedor::where('empresa_id', $prov->empresa_id)->where('hoja->contrato->proveedor_ruc', $prov->ruc)
            ->whereIn('estado', ValorizacionProveedor::TERMINADAS)->whereNotNull('correo_enviado_en');
    }

    public static function porResponder(Builder $q): Builder
    {
        return $q->where('estado', 'aprobada')->whereNull('proveedor_respuesta');
    }

    public static function buscar(Proveedor $prov, int $id, bool $bloquear = false): ValorizacionProveedor
    {
        return self::suyas($prov)->when($bloquear, fn ($q) => $q->lockForUpdate())->find($id) ?? abort(404, 'Esa valorización no existe.');
    }

    public static function fila(ValorizacionProveedor $v): array
    {
        $h = $v->hoja;

        return [
            'id' => $v->id, 'numero' => $v->numero, 'periodo' => $h['periodo'], 'desde' => $h['desde'], 'hasta' => $h['hasta'], 'fecha' => $h['fecha'],
            'proyecto' => $v->proyecto->nombre, 'contrato' => $h['contrato']['numero'], 'simbolo' => $h['contrato']['simbolo'], 'pagar' => $h['pie']['actual']['pagar'],
            'enviada_en' => $v->correo_enviado_en->toIso8601String(),
            // por_responder, aprobada, observada o anulada
            'situacion' => $v->estado === 'anulada' ? 'anulada' : ($v->proveedor_respuesta ?? 'por_responder'),
            'comentario' => $v->proveedor_comentario, 'respondio_en' => $v->proveedor_respondio_en?->toIso8601String(),
            'puede_responder' => self::puede($v),
        ];
    }

    public static function detalle(ValorizacionProveedor $v): array
    {
        $h = $v->hoja;

        return self::fila($v) + ['hoja' => array_intersect_key($h, array_flip(['numero', 'dias', 'contrato', 'resumen', 'pie']))
            + ['equipos' => array_map(fn ($e) => array_intersect_key($e, array_flip(self::EQUIPO)), $h['equipos'])]];
    }

    public static function responder(Proveedor $prov, int $id, mixed $respuesta, mixed $comentario): ValorizacionProveedor
    {
        if (! in_array($respuesta, ['aprobada', 'observada'], true)) {
            throw ValidationException::withMessages(['respuesta' => 'Elige si la apruebas o la observas.']);
        }
        $texto = MasterEquipos::texto($comentario);
        if ($texto === null && $respuesta === 'observada') {
            throw ValidationException::withMessages(['comentario' => 'Escribe qué observas.']);
        }
        if ($texto !== null && mb_strlen($texto) > 500) {
            throw ValidationException::withMessages(['comentario' => 'Máximo 500 letras.']);
        }

        return DB::transaction(function () use ($prov, $id, $respuesta, $texto) {
            $v = self::buscar($prov, $id, true);
            abort_if($v->estado === 'anulada', 409, 'Esta valorización fue anulada: ya no se responde.');
            abort_unless(self::puede($v), 409, 'Ya aprobaste esta valorización.');
            // Sube la versión: si el gerente la tenía abierta para anularla, verá antes la respuesta.
            $v->forceFill(['proveedor_respuesta' => $respuesta, 'proveedor_comentario' => $texto, 'proveedor_respondio_en' => now(), 'version' => $v->version + 1])->save();
            $v->pasos()->create(['papel' => Paso::PROVEEDOR, 'accion' => $respuesta === 'aprobada' ? 'acepto' : 'observo', 'nombre' => mb_substr($prov->razon_social, 0, 200), 'motivo' => $texto]);

            return $v;
        });
    }

    private static function puede(ValorizacionProveedor $v): bool
    {
        return $v->estado === 'aprobada' && $v->proveedor_respuesta !== 'aprobada';
    }
}
