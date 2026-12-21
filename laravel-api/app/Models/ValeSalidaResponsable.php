<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Trabajador responsable de una parte de un ítem de un vale RETORNABLE:
 * cuánto se lleva y cuánto ya recibió del almacén.
 */
class ValeSalidaResponsable extends Model
{
    protected $table = 'vale_salida_responsables';

    protected $fillable = [];

    protected function casts(): array
    {
        return ['cantidad' => 'decimal:3', 'cantidad_entregada' => 'decimal:3'];
    }

    public function valeItem(): BelongsTo
    {
        return $this->belongsTo(ValeSalidaItem::class, 'vale_salida_item_id');
    }

    public function trabajador(): BelongsTo
    {
        return $this->belongsTo(Trabajador::class);
    }

    public function entregas(): HasMany
    {
        return $this->hasMany(ValeDespachoResponsable::class, 'vale_salida_responsable_id');
    }

    public function pendiente(): float
    {
        return round((float) $this->cantidad - (float) $this->cantidad_entregada, 3);
    }
}
