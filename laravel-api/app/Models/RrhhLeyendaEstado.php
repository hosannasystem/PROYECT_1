<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;

/**
 * Un ítem de la leyenda de «Estado de personal» (T Trabajando, S Sin frente
 * de trabajo, SIN Sin equipo). Uno solo por empresa es «trabajando»: es el
 * estado por defecto y no se quita ni se desactiva. La edita Recursos
 * Humanos (RrhhConfiguracion); la usa EstadoPersonal.
 */
class RrhhLeyendaEstado extends Model
{
    use PerteneceAEmpresa;

    protected $table = 'rrhh_leyenda_estado';

    protected $fillable = [];

    /** De la hoja del usuario: [código, nombre, ¿es trabajando?]. */
    public const INICIALES = [
        ['T', 'TRABAJANDO', true],
        ['S', 'SIN FRENTE DE TRABAJO', false],
        ['SIN', 'SIN EQUIPO', false],
    ];

    protected function casts(): array
    {
        return ['activo' => 'boolean', 'trabajando' => 'boolean'];
    }

    /** Carga los de la hoja si la empresa todavía no tiene ninguno. */
    public static function crearIniciales(int $empresaId): void
    {
        if (static::where('empresa_id', $empresaId)->exists()) {
            return;
        }
        foreach (self::INICIALES as $i => [$codigo, $nombre, $trabajando]) {
            $x = new static;
            $x->empresa_id = $empresaId;
            $x->orden = $i + 1;
            $x->codigo = $codigo;
            $x->nombre = $nombre;
            $x->trabajando = $trabajando;
            $x->activo = true;
            $x->save();
        }
    }

    /** ¿Alguna parada lo usa (aunque esté anulada)? Entonces no se borra: se desactiva. */
    public function enUso(): bool
    {
        return EstadoPersonal::where('rrhh_leyenda_estado_id', $this->id)->exists();
    }

    public function paraLista(): array
    {
        return ['id' => $this->id, 'codigo' => $this->codigo, 'nombre' => $this->nombre, 'trabajando' => $this->trabajando, 'activo' => $this->activo];
    }
}
