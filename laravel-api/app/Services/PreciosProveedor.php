<?php

namespace App\Services;

use App\Models\Cotizacion;
use App\Models\CotizacionItem;
use App\Models\CotizacionPrecio;
use App\Models\CotizacionPrecioEnvio;
use App\Models\CotizacionProveedor;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Precios que el proveedor pone en una lista que le enviaron («Precios a
 * cotizar»). Por cada ítem, según cómo esté su último envío:
 * - primero:    aún no tiene precio → primer envío (sin motivo);
 * - editar:     su último envío nadie lo ha decidido → se corrige ese mismo
 *               envío («Editar», antes de que lo aprueben);
 * - actualizar: su último envío ya fue aprobado o no aceptado → envío
 *               nuevo con motivo (actualización de precios);
 * - bloqueado:  está a medio aprobar (el administrador ya aprobó y falta el
 *               gerente) → no se puede tocar hasta que terminen.
 * Todo envío nace «enviado» y lo aprueba quien configuró el gerente.
 */
class PreciosProveedor
{
    public const PRIMERO = 'primero';

    public const EDITAR = 'editar';

    public const ACTUALIZAR = 'actualizar';

    public const BLOQUEADO = 'bloqueado';

    public const PRECIO_MAXIMO = 9999999999.9999;

    public static function accion(?CotizacionPrecioEnvio $ultimo): string
    {
        if ($ultimo === null) {
            return self::PRIMERO;
        }
        if ($ultimo->editable()) {
            return self::EDITAR;
        }

        return $ultimo->estado === CotizacionPrecioEnvio::ENVIADO ? self::BLOQUEADO : self::ACTUALIZAR;
    }

    /** Precio escrito («12.5», «12,5») → número con hasta 4 decimales, o null si no es válido. */
    public static function precio(mixed $valor): ?float
    {
        if (is_string($valor)) {
            $valor = str_replace(' ', '', $valor);
            if (preg_match('/^\d+,\d+$/', $valor)) {
                $valor = str_replace(',', '.', $valor);
            }
        }
        if (! is_numeric($valor)) {
            return null;
        }
        $n = round((float) $valor, 4);

        return $n > 0 && $n <= self::PRECIO_MAXIMO ? $n : null;
    }

    /**
     * Guarda los precios de las filas (cada una: cotizacion_item_id, precio,
     * incluye_igv, sugerencia, motivo). Las filas que no cambian nada se saltan.
     * Errores con claves `precios.{cotizacion_item_id}.campo`.
     *
     * @return array{nuevos:int, editados:int, actualizados:int, sin_cambio:int}
     */
    public static function guardar(CotizacionProveedor $cp, array $filas): array
    {
        return DB::transaction(function () use ($cp, $filas) {
            // Un guardado a la vez por proveedor y lista; y la lista debe seguir enviada.
            CotizacionProveedor::whereKey($cp->id)->lockForUpdate()->first();
            $cotizacion = Cotizacion::whereKey($cp->cotizacion_id)->lockForUpdate()->first();
            abort_unless($cotizacion->estado === Cotizacion::ENVIADA, 409, 'Esta lista fue anulada: ya no se pueden poner precios.');

            $items = CotizacionItem::where('cotizacion_id', $cotizacion->id)->get()->keyBy('id');
            $precios = CotizacionPrecio::where('cotizacion_proveedor_id', $cp->id)->get()->keyBy('cotizacion_item_id');
            $modo = AprobacionPrecios::modo($cotizacion->empresa_id);
            $ahora = now();
            $cuenta = ['nuevos' => 0, 'editados' => 0, 'actualizados' => 0, 'sin_cambio' => 0];
            $errores = [];

            foreach ($filas as $fila) {
                $itemId = (int) ($fila['cotizacion_item_id'] ?? 0);
                $k = "precios.{$itemId}";
                if (! $items->has($itemId)) {
                    $errores["{$k}.cotizacion_item_id"] = ['Ese ítem no es de esta lista.'];

                    continue;
                }
                $valor = self::precio($fila['precio'] ?? null);
                if ($valor === null) {
                    $errores["{$k}.precio"] = ['Escribe un precio mayor que 0 (hasta 4 decimales).'];
                }
                $sugerencia = ReglasCotizacion::texto($fila['sugerencia'] ?? null);
                if ($sugerencia !== null && mb_strlen($sugerencia) > 200) {
                    $errores["{$k}.sugerencia"] = ['La sugerencia puede tener como máximo 200 letras.'];
                }
                $motivo = ReglasCotizacion::texto($fila['motivo'] ?? null);
                if ($motivo !== null && mb_strlen($motivo) > 300) {
                    $errores["{$k}.motivo"] = ['El motivo puede tener como máximo 300 letras.'];
                }
                $igv = (bool) ($fila['incluye_igv'] ?? true);

                $precio = $precios->get($itemId);
                $ultimo = $precio ? CotizacionPrecioEnvio::where('cotizacion_precio_id', $precio->id)
                    ->orderByDesc('envio')->lockForUpdate()->first() : null;
                $accion = self::accion($ultimo);
                if ($accion === self::BLOQUEADO) {
                    $errores["{$k}.precio"] = ['Este precio ya está en aprobación: espera la decisión antes de cambiarlo.'];

                    continue;
                }
                if ($accion === self::ACTUALIZAR && $motivo === null) {
                    $errores["{$k}.motivo"] = ['Escribe el motivo de la actualización (ej.: ALZA DE PRECIO).'];
                }
                if (isset($errores["{$k}.precio"]) || isset($errores["{$k}.sugerencia"]) || isset($errores["{$k}.motivo"])) {
                    continue;
                }

                if ($accion === self::EDITAR) {
                    // Al corregir una actualización, si no reescribe el motivo se queda el de antes.
                    $motivo = $ultimo->envio === 1 ? null : ($motivo ?? $ultimo->motivo);
                    $igual = (float) $ultimo->precio === $valor && $ultimo->incluye_igv === $igv && $ultimo->sugerencia === $sugerencia
                        && $ultimo->motivo === $motivo;
                    if ($igual) {
                        $cuenta['sin_cambio']++;

                        continue;
                    }
                    $ultimo->forceFill([
                        'precio' => $valor,
                        'incluye_igv' => $igv,
                        'sugerencia' => $sugerencia,
                        'motivo' => $motivo,
                        'editado_en' => $ahora,
                    ])->save();
                    $cuenta['editados']++;

                    continue;
                }

                if (! $precio) {
                    $precio = new CotizacionPrecio;
                    $precio->forceFill(['cotizacion_proveedor_id' => $cp->id, 'cotizacion_item_id' => $itemId])->save();
                }
                $envio = new CotizacionPrecioEnvio;
                $envio->forceFill([
                    'cotizacion_precio_id' => $precio->id,
                    'envio' => $ultimo ? $ultimo->envio + 1 : 1,
                    'precio' => $valor,
                    'incluye_igv' => $igv,
                    'sugerencia' => $sugerencia,
                    'motivo' => $ultimo ? $motivo : null,
                    'enviado_en' => $ahora,
                    'estado' => CotizacionPrecioEnvio::ENVIADO,
                    'modo_aprobacion' => $modo,
                ])->save();
                $cuenta[$ultimo ? 'actualizados' : 'nuevos']++;
            }

            if ($errores) {
                throw ValidationException::withMessages($errores);
            }

            return $cuenta;
        });
    }

    /**
     * Cabecera + cada ítem con su precio, estados e historial. Lo ve el
     * proveedor; con $interno (gerente, administrador, Logística) cada envío
     * trae además su id y quién lo decidió o a quién le toca.
     */
    public static function detalle(CotizacionProveedor $cp, bool $interno = false): array
    {
        $cp->load(['cotizacion.moneda:id,codigo,nombre,simbolo', 'cotizacion.empresa:id,razon_social', 'cotizacion.items.unidadMedida:id,nombre,abreviatura']);
        $c = $cp->cotizacion;
        $envios = CotizacionPrecioEnvio::whereIn('cotizacion_precio_id', CotizacionPrecio::where('cotizacion_proveedor_id', $cp->id)->select('id'))
            ->with('cotizacionPrecio:id,cotizacion_item_id')
            ->orderBy('envio')->get()
            ->groupBy(fn ($e) => $e->cotizacionPrecio->cotizacion_item_id);

        $resumen = ['items' => $c->items->count(), 'cotizados' => 0, 'por_aprobar' => 0, 'aprobados' => 0, 'no_aceptados' => 0];
        $items = $c->items->map(function (CotizacionItem $i) use ($envios, &$resumen, $interno) {
            $lista = $envios->get($i->id, collect())->values();
            $ultimo = $lista->last();
            $primero = $lista->first();
            $vigente = $lista->where('estado', CotizacionPrecioEnvio::APROBADO)->last();
            if ($ultimo) {
                $resumen['cotizados']++;
                $resumen[match ($ultimo->estado) {
                    CotizacionPrecioEnvio::APROBADO => 'aprobados',
                    CotizacionPrecioEnvio::NO_ACEPTADO => 'no_aceptados',
                    default => 'por_aprobar',
                }]++;
            }

            return [
                'id' => $i->id,
                'item' => $i->item,
                'descripcion' => $i->descripcion,
                'unidad' => $i->unidadMedida?->nombre,
                'cantidad' => $i->cantidad,
                'comentario' => $i->comentario,
                'accion' => self::accion($ultimo),
                'primero' => $primero ? self::envio($primero, $interno) : null,
                'ultimo' => $ultimo ? self::envio($ultimo, $interno) : null,
                'vigente' => $vigente ? self::envio($vigente, $interno) : null,
                'historial' => $lista->map(fn ($e) => self::envio($e, $interno))->values(),
            ];
        })->values();

        return [
            'id' => $c->id,
            'numero' => $c->numero,
            'fecha' => $c->fecha?->toDateString(),
            'estado' => $c->estado,
            'motivo_anulacion' => $c->motivo_anulacion,
            'anulada_en' => $c->anulada_en,
            'empresa' => $c->empresa?->razon_social,
            'moneda' => $c->moneda,
            'enviado_en' => $cp->enviado_en,
            'igv' => Cotizacion::IGV,
            'resumen' => $resumen,
            'items' => $items,
        ];
    }

    /**
     * Por proveedor de la lista (cotizacion_proveedor_id): cuántos ítems
     * cotizó y cómo está el último envío de cada uno.
     */
    public static function avance(array $cpIds): array
    {
        $r = [];
        if (! $cpIds) {
            return $r;
        }
        CotizacionPrecio::whereIn('cotizacion_proveedor_id', $cpIds)->with('ultimoEnvio')->get()
            ->each(function (CotizacionPrecio $p) use (&$r) {
                if (! $p->ultimoEnvio) {
                    return;
                }
                $r[$p->cotizacion_proveedor_id] ??= self::avanceVacio();
                $r[$p->cotizacion_proveedor_id]['cotizados']++;
                $r[$p->cotizacion_proveedor_id][match ($p->ultimoEnvio->estado) {
                    CotizacionPrecioEnvio::APROBADO => 'aprobados',
                    CotizacionPrecioEnvio::NO_ACEPTADO => 'no_aceptados',
                    default => 'por_aprobar',
                }]++;
            });

        return $r;
    }

    public static function avanceVacio(): array
    {
        return ['cotizados' => 0, 'por_aprobar' => 0, 'aprobados' => 0, 'no_aceptados' => 0];
    }

    private static function envio(CotizacionPrecioEnvio $e, bool $interno = false): array
    {
        $interna = $interno ? [
            'id' => $e->id,
            'modo_aprobacion' => $e->modo_aprobacion,
            'pendiente_de' => $e->pendienteDe(),
            'admin_estado' => $e->admin_estado,
            'admin_nombre' => $e->admin_nombre,
            'admin_en' => $e->admin_en,
            'gerente_estado' => $e->gerente_estado,
            'gerente_nombre' => $e->gerente_nombre,
            'gerente_en' => $e->gerente_en,
        ] : [];

        return $interna + [
            'envio' => $e->envio,
            'precio' => $e->precio,
            'incluye_igv' => $e->incluye_igv,
            'sugerencia' => $e->sugerencia,
            'motivo' => $e->motivo,
            'estado' => $e->estado,
            'estado_texto' => CotizacionPrecioEnvio::ESTADOS[$e->estado] ?? $e->estado,
            'enviado_en' => $e->enviado_en,
            'editado_en' => $e->editado_en,
            'decidido_en' => $e->decidido_en,
            'editable' => $e->editable(),
        ];
    }
}
