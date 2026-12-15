<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;

/**
 * Tipo de orden de una empresa (COMPRA, SERVICIO, MANTENIMIENTO...).
 * Nombre y abreviatura en mayúsculas, únicos en la empresa. No se borra:
 * se desactiva (deja de ofrecerse para órdenes nuevas).
 */
class TipoOrden extends Model
{
    use PerteneceAEmpresa;

    protected $table = 'tipos_orden';

    /** Los que trae cada empresa nueva: nombre => abreviatura. Se pueden cambiar. */
    public const INICIALES = [
        'COMPRA' => 'OC',
        'SERVICIO' => 'OS',
        'MANTENIMIENTO' => 'OM',
    ];

    /** empresa_id no va aquí: lo fija el sistema. */
    protected $fillable = ['nombre', 'abreviatura', 'activo'];

    protected $attributes = ['activo' => true];

    protected function casts(): array
    {
        return ['activo' => 'boolean'];
    }

    /** Crea los tipos iniciales en una empresa nueva (no duplica nombres ni abreviaturas). */
    public static function crearIniciales(int $empresaId): void
    {
        foreach (self::INICIALES as $nombre => $abreviatura) {
            $existe = static::where('empresa_id', $empresaId)
                ->where(fn ($q) => $q->where('nombre', $nombre)->orWhere('abreviatura', $abreviatura))
                ->exists();
            if (! $existe) {
                $tipo = new static(['nombre' => $nombre, 'abreviatura' => $abreviatura]);
                $tipo->empresa_id = $empresaId;
                $tipo->save();
            }
        }
    }
}
