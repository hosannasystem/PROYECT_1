<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;

/**
 * Unidad de medida de una empresa (UNIDAD, BOLSA, MILLAR, KILOGRAMO...),
 * para el catálogo de materiales. Nombre y abreviatura en mayúsculas,
 * únicos en la empresa. No se borra: se desactiva (deja de ofrecerse
 * para materiales nuevos). La administra Logística.
 */
class UnidadMedida extends Model
{
    use PerteneceAEmpresa;

    protected $table = 'unidades_medida';

    /** La de la mano de obra de los presupuestos corporativos. */
    public const PERSONA = 'PERSONA';

    /** Las que trae cada empresa nueva: nombre => abreviatura. Se pueden cambiar. */
    public const INICIALES = [
        'UNIDAD' => 'UND',
        'BOLSA' => 'BLS',
        'MILLAR' => 'MLL',
        'KILOGRAMO' => 'KG',
        'TONELADA' => 'TN',
        'METRO' => 'M',
        'METRO CUADRADO' => 'M2',
        'METRO CÚBICO' => 'M3',
        'LITRO' => 'L',
        'GALÓN' => 'GLN',
        'GLOBAL' => 'GLB',
        'PIEZA' => 'PZA',
        'CAJA' => 'CJA',
        'ROLLO' => 'RLL',
        'JUEGO' => 'JGO',
        'PAR' => 'PAR',
        'PLANCHA' => 'PLN',
        'VARILLA' => 'VAR',
        self::PERSONA => 'PER',
    ];

    /** empresa_id no va aquí: lo fija el sistema. */
    protected $fillable = ['nombre', 'abreviatura', 'activo'];

    protected $attributes = ['activo' => true];

    protected function casts(): array
    {
        return ['activo' => 'boolean'];
    }

    /** Crea las unidades iniciales en una empresa nueva (no duplica nombres ni abreviaturas). */
    public static function crearIniciales(int $empresaId): void
    {
        foreach (self::INICIALES as $nombre => $abreviatura) {
            $existe = static::where('empresa_id', $empresaId)
                ->where(fn ($q) => $q->where('nombre', $nombre)->orWhere('abreviatura', $abreviatura))
                ->exists();
            if (! $existe) {
                $unidad = new static(['nombre' => $nombre, 'abreviatura' => $abreviatura]);
                $unidad->empresa_id = $empresaId;
                $unidad->save();
            }
        }
    }
}
