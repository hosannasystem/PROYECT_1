<?php

namespace App\Services;

use App\Models\Orden;
use App\Models\Proveedor;
use App\Models\ValorizacionProveedor;
use App\Models\ValorizacionProveedorPaso as Paso;
use App\Models\ContratoAlquiler;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * «Mis valorizaciones» del proveedor: ve las que el logístico le envió y las
 * aprueba o las observa con un comentario.
 *
 * - Son suyas por el RUC con el que se enviaron (el de la hoja guardada), no
 *   por el del contrato, que puede cambiar después de anularla.
 * - Si la observa, vuelve a quien la elabora: mientras la corrigen y aprueban de
 *   nuevo la ve «En corrección», sin montos, y al recibirla responde otra vez.
 * - Si la aprobó, ya no cambia.
 */
class RespuestaValorizacionProveedor
{
    /** Lo de cada equipo que va en su PDF. Los avisos internos no se le mandan. */
    private const EQUIPO = ['item_id', 'codigo', 'equipo', 'precio', 'inicial', 'final', 'horometro', 'calentamiento', 'mantenimiento', 'trabajadas', 'horas', 'dias', 'dias_no_disponibles', 'disponibilidad',
        'monto', 'penalidad_pct', 'penalidad', 'ajuste_monto', 'neto', 'consideraciones', 'observacion'];

    /** Las que tiene enviadas ahora: las que puede abrir, descargar y responder. */
    public static function enviadas(Proveedor $prov): Builder
    {
        return ValorizacionProveedor::where('empresa_id', $prov->empresa_id)->where('hoja->contrato->proveedor_ruc', $prov->ruc)
            ->whereIn('estado', ValorizacionProveedor::TERMINADAS)->whereNotNull('correo_enviado_en');
    }

    /** Las enviadas y las que observó y todavía no le vuelven a enviar. */
    public static function suyas(Proveedor $prov): Builder
    {
        return ValorizacionProveedor::where('empresa_id', $prov->empresa_id)->where(fn ($q) => $q->whereIn('id', self::enviadas($prov)->select('id'))
            ->orWhere(fn ($x) => $x->where('proveedor_respuesta', 'observada')->whereNull('correo_enviado_en')->whereRelation('contrato', 'proveedor_ruc', $prov->ruc)));
    }

    public static function porResponder(Builder $q): Builder
    {
        return $q->where('estado', 'aprobada')->whereNull('proveedor_respuesta');
    }

    public static function buscar(Proveedor $prov, int $id, bool $bloquear = false): ValorizacionProveedor
    {
        return self::enviadas($prov)->when($bloquear, fn ($q) => $q->lockForUpdate())->find($id) ?? abort(404, 'Esa valorización no existe.');
    }

    public static function fila(ValorizacionProveedor $v): array
    {
        // Mientras se corrige, los montos todavía no son para él.
        $h = $v->correo_enviado_en === null ? null : $v->hoja;

        return [
            'id' => $v->id, 'numero' => $v->numero, 'periodo' => $h['periodo'] ?? null, 'desde' => $h['desde'] ?? $v->desde->toDateString(), 'hasta' => $h['hasta'] ?? $v->hasta->toDateString(),
            'proyecto' => $v->proyecto->nombre, 'contrato' => $h['contrato']['numero'] ?? $v->contrato->numero, 'simbolo' => $h['contrato']['simbolo'] ?? null, 'pagar' => $h['pie']['actual']['pagar'] ?? null,
            'enviada_en' => $v->correo_enviado_en?->toIso8601String(),
            // por_responder, aprobada, observada, en_correccion o anulada
            'situacion' => match (true) {
                $v->estado === 'anulada' => 'anulada',
                $h === null => 'en_correccion',
                default => $v->proveedor_respuesta ?? 'por_responder',
            },
            'comentario' => $v->proveedor_comentario, 'respondio_en' => $v->proveedor_respondio_en?->toIso8601String(),
            'puede_responder' => self::puede($v),
            // Cuando se la envían: con ella factura.
            'orden' => $v->ordenes->firstWhere('estado', Orden::ENVIADA)?->numeroConTipo(),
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
            // Primero el contrato, como al guardar: que nadie empiece la siguiente mientras se reabre.
            ContratoAlquiler::whereKey(self::buscar($prov, $id)->contrato_alquiler_id)->lockForUpdate()->first();
            $v = self::buscar($prov, $id, true);
            abort_if($v->estado === 'anulada', 409, 'Esta valorización fue anulada: ya no se responde.');
            abort_unless(self::puede($v), 409, 'Ya aprobaste esta valorización.');
            // Sube la versión: si el gerente la tenía abierta para anularla, verá antes la respuesta.
            $v->forceFill(['proveedor_respuesta' => $respuesta, 'proveedor_comentario' => $texto, 'proveedor_respondio_en' => now(), 'version' => $v->version + 1])->save();
            $v->pasos()->create(['papel' => Paso::PROVEEDOR, 'accion' => $respuesta === 'aprobada' ? 'acepto' : 'observo', 'nombre' => mb_substr($prov->razon_social, 0, 200), 'motivo' => $texto]);
            ValorizacionesProveedor::reabrirObservada($v->contrato_alquiler_id);

            return $v->refresh();
        });
    }

    private static function puede(ValorizacionProveedor $v): bool
    {
        return $v->estado === 'aprobada' && $v->proveedor_respuesta !== 'aprobada';
    }
}
