<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;

/**
 * Correo de una empresa que recibe las facturas y/o guías de los
 * proveedores (más adelante, Logística enviará ahí el XML y el PDF que
 * suba el proveedor). En minúsculas y único en la empresa. No se borra:
 * se desactiva (deja de recibir envíos).
 */
class CorreoRecepcion extends Model
{
    use PerteneceAEmpresa;

    protected $table = 'correos_recepcion';

    /** Qué documentos recibe: valor guardado => texto en pantalla. */
    public const RECIBE = [
        'facturas' => 'Facturas',
        'guias' => 'Guías',
        'ambos' => 'Facturas y guías',
    ];

    /** empresa_id no va aquí: lo fija el sistema. */
    protected $fillable = ['correo', 'recibe', 'activo'];

    protected $attributes = ['recibe' => 'ambos', 'activo' => true];

    protected function casts(): array
    {
        return ['activo' => 'boolean'];
    }

    /** Correos activos que reciben facturas (o guías): los usará Logística. */
    public function scopeQueRecibe($query, string $documento)
    {
        return $query->where('activo', true)->whereIn('recibe', [$documento, 'ambos']);
    }
}
