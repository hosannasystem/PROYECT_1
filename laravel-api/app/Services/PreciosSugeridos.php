<?php

namespace App\Services;

use App\Models\Cotizacion;
use App\Models\CotizacionPrecioEnvio;
use App\Models\Moneda;
use Illuminate\Support\Collection;

/**
 * Precio sugerido para una orden: el último precio APROBADO de la lista de
 * precios (Bloque D) de ese proveedor para ese producto. El producto se
 * reconoce por el material del catálogo o, si se escribió a mano, por la
 * misma descripción. Puede haber uno por moneda.
 */
class PreciosSugeridos
{
    /**
     * @param  Collection  $items  productos del requerimiento (RequerimientoItem)
     * @return array<int, array<int, array>>  [requerimiento_item_id => [moneda_id => sugerencia]]
     */
    public static function para(int $empresaId, int $proveedorId, Collection $items): array
    {
        if ($items->isEmpty()) {
            return [];
        }
        $materiales = $items->pluck('material_id')->filter()->unique()->values()->all();
        $descripciones = $items->whereNull('material_id')->pluck('descripcion')->unique()->values()->all();

        $envios = CotizacionPrecioEnvio::query()
            ->where('cotizacion_precio_envios.estado', CotizacionPrecioEnvio::APROBADO)
            ->join('cotizacion_precios as cp', 'cp.id', '=', 'cotizacion_precio_envios.cotizacion_precio_id')
            ->join('cotizacion_proveedores as cpr', 'cpr.id', '=', 'cp.cotizacion_proveedor_id')
            ->join('cotizacion_items as ci', 'ci.id', '=', 'cp.cotizacion_item_id')
            ->join('cotizaciones as c', 'c.id', '=', 'cpr.cotizacion_id')
            ->join('monedas as m', 'm.id', '=', 'c.moneda_id')
            ->where('c.empresa_id', $empresaId)
            ->where('c.estado', '<>', Cotizacion::ANULADA)
            ->where('cpr.proveedor_id', $proveedorId)
            ->where(function ($q) use ($materiales, $descripciones) {
                $q->whereIn('ci.material_id', $materiales ?: [0])
                    ->orWhere(fn ($w) => $w->whereNull('ci.material_id')->whereIn('ci.descripcion', $descripciones ?: ['']));
            })
            ->orderByDesc('cotizacion_precio_envios.decidido_en')
            ->orderByDesc('cotizacion_precio_envios.id')
            ->get([
                'cotizacion_precio_envios.id', 'cotizacion_precio_envios.precio', 'cotizacion_precio_envios.incluye_igv',
                'cotizacion_precio_envios.decidido_en', 'ci.material_id', 'ci.descripcion',
                'c.moneda_id', 'c.correlativo', 'c.anio', 'm.codigo as moneda_codigo',
            ]);

        $resultado = [];
        foreach ($items as $item) {
            $propios = $envios->filter(fn ($e) => $item->material_id
                ? (int) $e->material_id === (int) $item->material_id
                : ($e->material_id === null && $e->descripcion === $item->descripcion));
            foreach ($propios as $e) {
                // El más reciente por moneda.
                if (isset($resultado[$item->id][$e->moneda_id])) {
                    continue;
                }
                $p = Cotizacion::preciosIgv((float) $e->precio, (bool) $e->incluye_igv);
                $resultado[$item->id][$e->moneda_id] = [
                    'cotizacion_precio_envio_id' => $e->id,
                    'moneda_id' => (int) $e->moneda_id,
                    'moneda_codigo' => $e->moneda_codigo,
                    'lista' => Cotizacion::formatoNumero((int) $e->correlativo, (int) $e->anio),
                    'con_igv' => $p['con_igv'],
                    'sin_igv' => $p['sin_igv'],
                    'aprobado_en' => $e->decidido_en?->toIso8601String(),
                ];
            }
        }

        return $resultado;
    }

    /**
     * Moneda que más precios de lista tiene; si empatan, soles (PEN); sin
     * precios de lista, soles. $sugerencias: todas, en una sola lista.
     */
    public static function moneda(int $empresaId, Collection $sugerencias): ?int
    {
        $pen = Moneda::where('empresa_id', $empresaId)->where('activo', true)->where('codigo', 'PEN')->value('id');
        $conteo = $sugerencias->pluck('moneda_id')->countBy();
        if ($conteo->isEmpty()) {
            return $pen ? (int) $pen : null;
        }
        $max = $conteo->max();
        $mejores = $conteo->filter(fn ($n) => $n === $max)->keys();

        return (int) ($mejores->contains($pen) ? $pen : $mejores->first());
    }

    /** ¿Ese envío de precio puede usarse en una orden de ese proveedor y moneda? */
    public static function valido(int $envioId, int $empresaId, int $proveedorId, int $monedaId): bool
    {
        return CotizacionPrecioEnvio::whereKey($envioId)
            ->where('estado', CotizacionPrecioEnvio::APROBADO)
            ->whereHas('cotizacionPrecio.cotizacionProveedor', fn ($q) => $q->where('proveedor_id', $proveedorId)
                ->whereHas('cotizacion', fn ($c) => $c->where('empresa_id', $empresaId)->where('moneda_id', $monedaId)
                    ->where('estado', '<>', Cotizacion::ANULADA)))
            ->exists();
    }
}
