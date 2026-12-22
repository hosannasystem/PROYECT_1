<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;

/**
 * Categoría de un trabajador de construcción civil (OPERARIO, OFICIAL,
 * PEÓN…). La lista la edita Recursos Humanos; sale en el tareo de
 * construcción civil.
 */
class RrhhCategoria extends Model
{
    use PerteneceAEmpresa;

    protected $table = 'rrhh_categorias';

    protected $fillable = [];

    public const INICIALES = ['OPERARIO', 'OFICIAL', 'PEÓN'];

    protected function casts(): array
    {
        return ['activo' => 'boolean'];
    }

    /** Carga las categorías del modelo si la empresa todavía no tiene ninguna. */
    public static function crearIniciales(int $empresaId): void
    {
        if (static::where('empresa_id', $empresaId)->exists()) {
            return;
        }
        foreach (self::INICIALES as $i => $nombre) {
            $c = new static;
            $c->empresa_id = $empresaId;
            $c->orden = $i + 1;
            $c->nombre = $nombre;
            $c->activo = true;
            $c->save();
        }
    }

    /** ¿Algún trabajador la tiene? Entonces no se borra: se desactiva. */
    public function enUso(): bool
    {
        return Trabajador::where('rrhh_categoria_id', $this->id)->exists();
    }

    public function paraLista(): array
    {
        return ['id' => $this->id, 'nombre' => $this->nombre, 'activo' => $this->activo];
    }
}
