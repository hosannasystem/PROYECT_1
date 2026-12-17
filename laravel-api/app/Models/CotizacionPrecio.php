<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Precio de un proveedor para un ítem de la lista. Cada vez que lo envía
 * (primer envío o actualización con motivo) queda un registro en
 * `envios`: ese es el historial. Lo que se muestra es el último envío;
 * el precio vigente es el último aprobado.
 */
class CotizacionPrecio extends Model
{
    protected $table = 'cotizacion_precios';

    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'cotizacion_proveedor_id' => 'integer',
            'cotizacion_item_id' => 'integer',
        ];
    }

    public function cotizacionProveedor(): BelongsTo
    {
        return $this->belongsTo(CotizacionProveedor::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(CotizacionItem::class, 'cotizacion_item_id');
    }

    public function envios(): HasMany
    {
        return $this->hasMany(CotizacionPrecioEnvio::class)->orderBy('envio');
    }

    public function ultimoEnvio(): HasOne
    {
        return $this->hasOne(CotizacionPrecioEnvio::class)->ofMany('envio', 'max');
    }

    /** Último envío aprobado (el precio que vale hoy). */
    public function envioVigente(): HasOne
    {
        return $this->hasOne(CotizacionPrecioEnvio::class)->ofMany(
            ['envio' => 'max'],
            fn ($q) => $q->where('estado', CotizacionPrecioEnvio::APROBADO),
        );
    }

    /** Número que le toca al próximo envío. */
    public function siguienteEnvio(): int
    {
        return ((int) $this->envios()->max('envio')) + 1;
    }
}
