<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;

/**
 * Grupo de material de una empresa (CONSTRUCCIÓN, ÚTILES DE OFICINA...),
 * para ordenar el catálogo de materiales. Nombre en mayúsculas, único en
 * la empresa. No se borra: se desactiva. Lo administra Logística.
 */
class GrupoMaterial extends Model
{
    use PerteneceAEmpresa;

    protected $table = 'grupos_material';

    /** Los que trae cada empresa nueva. Se pueden cambiar. */
    public const INICIALES = ['CONSTRUCCIÓN', 'ÚTILES DE OFICINA'];

    /** empresa_id no va aquí: lo fija el sistema. */
    protected $fillable = ['nombre', 'activo'];

    protected $attributes = ['activo' => true];

    protected function casts(): array
    {
        return ['activo' => 'boolean'];
    }

    /** Crea los grupos iniciales en una empresa nueva (no duplica nombres). */
    public static function crearIniciales(int $empresaId): void
    {
        foreach (self::INICIALES as $nombre) {
            if (! static::where('empresa_id', $empresaId)->where('nombre', $nombre)->exists()) {
                $grupo = new static(['nombre' => $nombre]);
                $grupo->empresa_id = $empresaId;
                $grupo->save();
            }
        }
    }
}
