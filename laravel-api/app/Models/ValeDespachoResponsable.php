<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Cuánto recibió un trabajador en una entrega de un vale retornable. */
class ValeDespachoResponsable extends Model
{
    protected $table = 'vale_despacho_responsables';

    protected $fillable = [];

    protected function casts(): array
    {
        return ['cantidad' => 'decimal:3'];
    }

    public function despachoItem(): BelongsTo
    {
        return $this->belongsTo(ValeSalidaDespachoItem::class, 'vale_despacho_item_id');
    }

    public function responsable(): BelongsTo
    {
        return $this->belongsTo(ValeSalidaResponsable::class, 'vale_salida_responsable_id');
    }
}
