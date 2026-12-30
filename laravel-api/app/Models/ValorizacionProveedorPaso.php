<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Quién envió, aprobó o devolvió la valorización. */
class ValorizacionProveedorPaso extends Model
{
    public const UPDATED_AT = null;

    public const ACCIONES = ['envio' => 'La envió', 'aprobo' => 'La aprobó', 'devolvio' => 'La devolvió'];

    protected $fillable = ['papel', 'accion', 'nombre', 'motivo'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }
}
