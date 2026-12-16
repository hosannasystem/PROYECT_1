<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Fila de la lista para cotizar: del catálogo (material_id) o a mano
 * (material_id null). La descripción siempre se guarda (copia). El
 * comentario es del logístico; el proveedor lo ve bloqueado.
 */
class CotizacionItem extends Model
{
    protected $table = 'cotizacion_items';

    protected $fillable = ['item', 'material_id', 'descripcion', 'unidad_medida_id', 'cantidad', 'comentario'];

    protected function casts(): array
    {
        return [
            'item' => 'integer',
            'material_id' => 'integer',
            'unidad_medida_id' => 'integer',
            'cantidad' => 'decimal:3',
        ];
    }

    public function cotizacion(): BelongsTo
    {
        return $this->belongsTo(Cotizacion::class);
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }

    public function unidadMedida(): BelongsTo
    {
        return $this->belongsTo(UnidadMedida::class);
    }

    public function precios(): HasMany
    {
        return $this->hasMany(CotizacionPrecio::class);
    }
}
