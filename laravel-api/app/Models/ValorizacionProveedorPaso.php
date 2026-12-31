<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Quién envió, aprobó, devolvió o anuló la valorización, y qué respondió el proveedor. */
class ValorizacionProveedorPaso extends Model
{
    public const UPDATED_AT = null;

    /** Papel del proveedor cuando responde desde su portal. */
    public const PROVEEDOR = 'proveedor';

    public const ACCIONES = ['envio' => 'La envió', 'aprobo' => 'La aprobó', 'devolvio' => 'La devolvió', 'anulo' => 'La anuló', 'acepto' => 'La aprobó', 'observo' => 'La observó'];

    protected $fillable = ['papel', 'accion', 'nombre', 'motivo'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }
}
