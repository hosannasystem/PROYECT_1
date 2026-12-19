<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Historial de un inventario final: enviado, revisado, recibido, devuelto o anulado (ver InventarioFinal). */
class InventarioFinalEvento extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'inventario_final_eventos';

    /** Todo lo fija el sistema. */
    protected $fillable = [];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }
}
