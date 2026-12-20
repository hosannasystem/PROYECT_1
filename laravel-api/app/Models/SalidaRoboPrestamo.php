<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Parte de un robo o extravío que era material prestado por otro almacén (de qué préstamo y cuánto). */
class SalidaRoboPrestamo extends Model
{
    protected $table = 'salida_robo_prestamos';

    /** Todo lo fija el sistema. */
    protected $fillable = [];

    protected function casts(): array
    {
        return ['cantidad' => 'decimal:3'];
    }

    public function salidaRobo(): BelongsTo
    {
        return $this->belongsTo(SalidaRoboAlmacen::class, 'salida_robo_id');
    }

    public function trasladoSalida(): BelongsTo
    {
        return $this->belongsTo(TrasladoAlmacenSalida::class, 'traslado_salida_id');
    }

    public function trasladoItem(): BelongsTo
    {
        return $this->belongsTo(TrasladoAlmacenItem::class, 'traslado_almacen_item_id');
    }
}
