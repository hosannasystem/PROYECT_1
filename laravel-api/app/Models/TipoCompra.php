<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;

/**
 * Tipo de compra de una empresa (ACTIVOS FIJOS, MERCADERÍAS, BIENES
 * INMUEBLES...). Nombre en mayúsculas y código numérico, únicos en la
 * empresa. No se borra: se desactiva (deja de ofrecerse para registros
 * nuevos).
 */
class TipoCompra extends Model
{
    use PerteneceAEmpresa;

    protected $table = 'tipos_compra';

    /** Los que trae cada empresa nueva: nombre => código. Se pueden cambiar. */
    public const INICIALES = [
        'ACTIVOS FIJOS' => 1,
        'MERCADERÍAS' => 2,
        'BIENES INMUEBLES' => 3,
    ];

    /** Código más alto que se puede escribir. */
    public const CODIGO_MAXIMO = 99999;

    /** empresa_id no va aquí: lo fija el sistema. */
    protected $fillable = ['nombre', 'codigo', 'activo'];

    protected $attributes = ['activo' => true];

    protected function casts(): array
    {
        return ['codigo' => 'integer', 'activo' => 'boolean'];
    }

    /** Crea los tipos iniciales en una empresa nueva (no duplica nombres ni códigos). */
    public static function crearIniciales(int $empresaId): void
    {
        foreach (self::INICIALES as $nombre => $codigo) {
            $existe = static::where('empresa_id', $empresaId)
                ->where(fn ($q) => $q->where('nombre', $nombre)->orWhere('codigo', $codigo))
                ->exists();
            if (! $existe) {
                $tipo = new static(['nombre' => $nombre, 'codigo' => $codigo]);
                $tipo->empresa_id = $empresaId;
                $tipo->save();
            }
        }
    }
}
