<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Parte de un préstamo de otro almacén que salió con un vale (ya no se devuelve). */
class ValeDespachoPrestamo extends Model
{
    protected $table = 'vale_despacho_prestamos';

    protected $fillable = [];

    protected function casts(): array
    {
        return ['cantidad' => 'decimal:3'];
    }

    public function despachoItem(): BelongsTo
    {
        return $this->belongsTo(ValeSalidaDespachoItem::class, 'vale_despacho_item_id');
    }

    public function trasladoItem(): BelongsTo
    {
        return $this->belongsTo(TrasladoAlmacenItem::class, 'traslado_almacen_item_id');
    }
}
