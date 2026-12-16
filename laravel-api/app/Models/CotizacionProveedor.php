<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Un proveedor al que se envió (o se enviará) una lista para cotizar. */
class CotizacionProveedor extends Model
{
    protected $table = 'cotizacion_proveedores';

    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'cotizacion_id' => 'integer',
            'proveedor_id' => 'integer',
            'enviado_en' => 'datetime',
        ];
    }

    public function cotizacion(): BelongsTo
    {
        return $this->belongsTo(Cotizacion::class);
    }

    public function proveedor(): BelongsTo
    {
        return $this->belongsTo(Proveedor::class);
    }

    public function precios(): HasMany
    {
        return $this->hasMany(CotizacionPrecio::class);
    }

    public function fueEnviado(): bool
    {
        return $this->enviado_en !== null;
    }
}
