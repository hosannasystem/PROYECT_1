<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * Tiempo no productivo de los equipos de un proyecto (FM FALLAS MECÁNICAS).
 * Su código es el estado del equipo cuando el operador lo anota en su parte.
 */
class EquipoTiempo extends Model
{
    use PerteneceAEmpresa;

    public const GRUPOS = ['maquinaria' => 'MAQUINARIA', 'mano_obra' => 'MANO DE OBRA'];

    /** «Trabajando»: el estado por defecto del equipo; ningún tiempo puede usar esta letra. */
    public const TRABAJANDO = 'T';

    /** Los de la hoja: [grupo, código, nombre]. */
    public const INICIALES = [
        ['maquinaria', 'FM', 'FALLAS MECÁNICAS'],
        ['maquinaria', 'RLL', 'REPARACIÓN DE LLANTAS'],
        ['maquinaria', 'EI', 'EQUIPOS INOPERATIVOS'],
        ['maquinaria', 'CE', 'CALENTAMIENTO DE EQUIPOS'],
        ['mano_obra', 'RO', 'RENDIMIENTO BAJO DE OPERADOR'],
        ['mano_obra', 'FO', 'FALTA DE OPERADOR'],
    ];

    protected $fillable = ['orden', 'grupo', 'codigo', 'nombre', 'activo'];

    protected function casts(): array
    {
        return ['orden' => 'integer', 'activo' => 'boolean'];
    }

    /** Los partes diarios donde se anotó. */
    public function partes(): HasMany
    {
        return $this->hasMany(EquipoParteTiempo::class);
    }

    /** Un proyecto que todavía no tiene lista empieza con los de la hoja. */
    public static function asegurarIniciales(Proyecto $proyecto): void
    {
        if (self::where('proyecto_id', $proyecto->id)->exists()) {
            return;
        }
        DB::transaction(function () use ($proyecto) {
            Proyecto::whereKey($proyecto->id)->lockForUpdate()->first();
            if (self::where('proyecto_id', $proyecto->id)->exists()) {
                return;
            }
            foreach (self::INICIALES as $i => [$grupo, $codigo, $nombre]) {
                $t = new self(['orden' => $i + 1, 'grupo' => $grupo, 'codigo' => $codigo, 'nombre' => $nombre, 'activo' => true]);
                $t->empresa_id = $proyecto->empresa_id;
                $t->proyecto_id = $proyecto->id;
                $t->save();
            }
        });
    }
}
