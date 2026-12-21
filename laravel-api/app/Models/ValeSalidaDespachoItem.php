<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Cuánto se entregó de un ítem del vale en una entrega (baja el stock). */
class ValeSalidaDespachoItem extends Model
{
    protected $table = 'vale_salida_despacho_items';

    protected $fillable = [];

    protected function casts(): array
    {
        return ['cantidad' => 'decimal:3'];
    }

    public function despacho(): BelongsTo
    {
        return $this->belongsTo(ValeSalidaDespacho::class, 'vale_salida_despacho_id');
    }

    public function valeItem(): BelongsTo
    {
        return $this->belongsTo(ValeSalidaItem::class, 'vale_salida_item_id');
    }
}
