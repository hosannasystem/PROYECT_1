<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use App\Services\AprobacionPrecios;
use App\Services\PlanillaExcel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * La planilla de una quincena de una obra (del proyecto principal): lo que
 * costó cada trabajador a la empresa. La sube y la quita solo el administrador
 * corporativo. Los montos por persona los ven, además, el gerente y Recursos
 * Humanos (el de obra, los de su proyecto).
 */
class Planilla extends Model
{
    use PerteneceAEmpresa;

    /** Todo lo fija guardar(). */
    protected $fillable = [];

    protected function casts(): array
    {
        return ['desde' => 'date:Y-m-d', 'hasta' => 'date:Y-m-d', 'total' => 'decimal:2'];
    }

    // ───────── Quién ─────────

    /** Su lugar de administrador corporativo; null si no lo es. */
    public static function sube(CuentaEmpleado|User $actor): ?Empleado
    {
        return $actor instanceof User ? null : AprobacionPrecios::administradoresCorporativos($actor->empresa_id)->where('cuenta_empleado_id', $actor->id)->orderBy('id')->first();
    }

    /** @return Collection<int, Proyecto> proyectos principales cuyas planillas ve, por código */
    public static function proyectos(CuentaEmpleado|User $actor): Collection
    {
        return $actor instanceof User || self::sube($actor) ? Proyecto::where('empresa_id', $actor->empresa_id)->whereNull('proyecto_padre_id')->orderBy('codigo')->get() : Trabajador::proyectosDe($actor);
    }

    // ───────── Guardar ─────────

    /** Deja la quincena como en el Excel; si ya había una, la reemplaza. @param  array<string, mixed>  $leido  de PlanillaExcel::revisar(), sin errores */
    public static function guardar(Empleado $quien, Proyecto $proyecto, array $leido, string $archivo): self
    {
        return DB::transaction(function () use ($quien, $proyecto, $leido, $archivo) {
            Proyecto::whereKey($proyecto->id)->lockForUpdate()->first();
            self::where('proyecto_id', $proyecto->id)->whereDate('desde', $leido['desde'])->delete();
            $p = new self;
            $p->forceFill(['empresa_id' => $proyecto->empresa_id, 'proyecto_id' => $proyecto->id, 'desde' => $leido['desde'], 'hasta' => $leido['hasta'], 'nomina' => $leido['nomina'], 'total' => $leido['total'],
                'archivo' => mb_substr($archivo, 0, 200), 'subido_por' => $quien->id, 'subido_nombre' => mb_strtoupper($quien->nombre_completo)])->save();
            DB::table('planilla_trabajadores')->insert(array_map(fn ($f, $i) => ['planilla_id' => $p->id, 'orden' => $i + 1] + array_intersect_key($f, array_flip(PlanillaExcel::DATOS)), $leido['filas'], array_keys($leido['filas'])));

            return $p;
        });
    }
}
