<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Tiempo no productivo de los equipos de un proyecto (FM FALLAS MECÁNICAS).
 * Su código es el estado del equipo cuando el operador lo anota en su parte.
 * Los digita Control de proyecto; «grupo» es el ítem que los junta, con nombre
 * libre (MAQUINARIA, MANO DE OBRA…).
 */
class EquipoTiempo extends Model
{
    use PerteneceAEmpresa;

    /** «Trabajando»: el estado por defecto del equipo; ningún tiempo puede usar esta letra. */
    public const TRABAJANDO = 'T';

    /** Los de la hoja: [grupo, código, nombre]. */
    public const INICIALES = [
        ['MAQUINARIA', 'FM', 'FALLAS MECÁNICAS'],
        ['MAQUINARIA', 'RLL', 'REPARACIÓN DE LLANTAS'],
        ['MAQUINARIA', 'EI', 'EQUIPOS INOPERATIVOS'],
        ['MAQUINARIA', 'CE', 'CALENTAMIENTO DE EQUIPOS'],
        ['MANO DE OBRA', 'RO', 'RENDIMIENTO BAJO DE OPERADOR'],
        ['MANO DE OBRA', 'FO', 'FALTA DE OPERADOR'],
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

    /** Los del proyecto en su orden, juntos por ítem (cada ítem va donde está su primero). */
    public static function enOrden(Builder $q): Collection
    {
        return $q->orderBy('orden')->orderBy('id')->get()->groupBy('grupo')->flatten(1)->values();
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
