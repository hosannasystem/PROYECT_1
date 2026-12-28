<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Producto de una orden: sale de un producto del requerimiento que el
 * proveedor atendió. Un producto está a lo más en una orden vigente
 * (`vigente` = false cuando la orden se anula). Si la orden se hace con lo
 * recibido, sale de un producto de la guía y la regla es por ese producto.
 */
class OrdenItem extends Model
{
    protected $table = 'orden_items';

    /** Todo lo fija el sistema. */
    protected $fillable = [];

    protected $attributes = ['vigente' => true];

    protected function casts(): array
    {
        return [
            'orden_id' => 'integer',
            'item' => 'integer',
            'requerimiento_item_id' => 'integer',
            'requerimiento_item_asignacion_id' => 'integer',
            'envio_almacen_item_id' => 'integer',
            'material_id' => 'integer',
            'unidad_medida_id' => 'integer',
            'cotizacion_precio_envio_id' => 'integer',
            'cantidad' => 'decimal:3',
            'precio' => 'decimal:4',
            'total' => 'decimal:2',
            'vigente' => 'boolean',
        ];
    }

    public function orden(): BelongsTo
    {
        return $this->belongsTo(Orden::class);
    }

    public function requerimientoItem(): BelongsTo
    {
        return $this->belongsTo(RequerimientoItem::class);
    }

    public function asignacion(): BelongsTo
    {
        return $this->belongsTo(RequerimientoItemAsignacion::class, 'requerimiento_item_asignacion_id');
    }

    public function unidadMedida(): BelongsTo
    {
        return $this->belongsTo(UnidadMedida::class);
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }

    /** Precio aprobado de la lista de precios del que salió (si salió de ahí). */
    public function precioLista(): BelongsTo
    {
        return $this->belongsTo(CotizacionPrecioEnvio::class, 'cotizacion_precio_envio_id');
    }

    /** El producto recibido del que salió (órdenes «después de recibir»). */
    public function envioAlmacenItem(): BelongsTo
    {
        return $this->belongsTo(EnvioAlmacenItem::class);
    }

    /** Envíos de este producto al almacén (Bloque F). */
    public function enviosAlmacen(): HasMany
    {
        return $this->hasMany(EnvioAlmacenItem::class);
    }
}
