<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;

/**
 * Fase de proyecto de una empresa (ESTUDIO, EJECUCIÓN, LIQUIDACIÓN...).
 * Nombre en mayúsculas y código numérico, únicos en la empresa. No se
 * borra: se desactiva (deja de ofrecerse para registros nuevos).
 */
class FaseProyecto extends Model
{
    use PerteneceAEmpresa;

    protected $table = 'fases_proyecto';

    /** Las que trae cada empresa nueva: nombre => código. Se pueden cambiar. */
    public const INICIALES = [
        'ESTUDIO' => 1,
        'EJECUCIÓN' => 2,
        'LIQUIDACIÓN' => 3,
        'OBSERVACIÓN' => 4,
        'REVISIÓN' => 5,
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

    /** Crea las fases iniciales en una empresa nueva (no duplica nombres ni códigos). */
    public static function crearIniciales(int $empresaId): void
    {
        foreach (self::INICIALES as $nombre => $codigo) {
            $existe = static::where('empresa_id', $empresaId)
                ->where(fn ($q) => $q->where('nombre', $nombre)->orWhere('codigo', $codigo))
                ->exists();
            if (! $existe) {
                $fase = new static(['nombre' => $nombre, 'codigo' => $codigo]);
                $fase->empresa_id = $empresaId;
                $fase->save();
            }
        }
    }
}
