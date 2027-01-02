<?php

namespace App\Services;

use App\Models\Cotizacion;
use App\Models\CotizacionPrecioEnvio;
use App\Models\PedidoHospedaje;

/**
 * El precio por noche de cada tipo de habitación de un hotel: el último
 * APROBADO en «Precios de proveedor». El producto se reconoce por su
 * descripción: dice habitación u hospedaje y un solo tipo («HABITACIÓN DOBLE»).
 */
class PreciosHospedaje
{
    private const PALABRAS = ['simple' => 'SIMPLES?', 'matrimonial' => 'MATRIMONIAL(ES)?', 'doble' => 'DOBLES?'];

    /** @return array<string, array{precio: string, incluye_igv: bool, moneda_id: int, moneda: string, simbolo: string, lista: string, descripcion: string, unidad: string}> por tipo; falta el que no tiene precio */
    public static function de(int $empresaId, int $proveedorId): array
    {
        $envios = CotizacionPrecioEnvio::query()->where('cotizacion_precio_envios.estado', CotizacionPrecioEnvio::APROBADO)
            ->join('cotizacion_precios as cp', 'cp.id', '=', 'cotizacion_precio_envios.cotizacion_precio_id')->join('cotizacion_proveedores as cpr', 'cpr.id', '=', 'cp.cotizacion_proveedor_id')
            ->join('cotizacion_items as ci', 'ci.id', '=', 'cp.cotizacion_item_id')->join('unidades_medida as um', 'um.id', '=', 'ci.unidad_medida_id')
            ->join('cotizaciones as c', 'c.id', '=', 'cpr.cotizacion_id')->join('monedas as m', 'm.id', '=', 'c.moneda_id')
            ->where('c.empresa_id', $empresaId)->where('c.estado', '<>', Cotizacion::ANULADA)->where('cpr.proveedor_id', $proveedorId)
            ->whereRaw("ci.descripcion ~* '(HABITACI|HOSPED|ALOJAM)'")
            ->orderByDesc('cotizacion_precio_envios.decidido_en')->orderByDesc('cotizacion_precio_envios.id')->toBase()
            ->get(['cotizacion_precio_envios.precio', 'cotizacion_precio_envios.incluye_igv', 'ci.descripcion', 'um.nombre as unidad', 'c.moneda_id', 'm.codigo as moneda', 'm.simbolo', 'c.correlativo', 'c.anio']);
        $precios = [];
        foreach ($envios as $e) {
            $dice = array_filter(self::PALABRAS, fn ($p) => preg_match("/\\b$p\\b/iu", $e->descripcion) === 1);
            if (count($dice) === 1) {
                $precios[array_key_first($dice)] ??= ['precio' => $e->precio, 'incluye_igv' => (bool) $e->incluye_igv, 'moneda_id' => (int) $e->moneda_id, 'moneda' => $e->moneda, 'simbolo' => $e->simbolo,
                    'lista' => Cotizacion::formatoNumero((int) $e->correlativo, (int) $e->anio), 'descripcion' => $e->descripcion, 'unidad' => $e->unidad];
            }
        }

        return $precios;
    }

    public static function falta(string $tipo): string
    {
        $t = PedidoHospedaje::TIPOS[$tipo][0];

        return "Falta el precio aprobado de la habitación {$t}. Logística lo pide en «Nueva lista para cotizar» con un producto que diga «HABITACIÓN {$t}», por noche, y se aprueba en «Precios de proveedor».";
    }
}
