<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un cambio de «cuándo se genera la orden» en un requerimiento: de qué a
 * qué, por qué y quién de Logística lo hizo.
 */
class RequerimientoOrdenCambio extends Model
{
    protected $table = 'requerimiento_orden_cambios';

    /** Todo lo llena el sistema. */
    protected $fillable = [];

    public function requerimiento(): BelongsTo
    {
        return $this->belongsTo(Requerimiento::class);
    }
}
