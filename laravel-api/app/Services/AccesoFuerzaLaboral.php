<?php

namespace App\Services;

use App\Models\Area;
use App\Models\CuentaEmpleado;
use App\Models\Proyecto;
use App\Models\Trabajador;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Quién VE la «Fuerza laboral» (solo ver, nadie la modifica):
 * - Gerente y Administrador corporativo: todos los proyectos.
 * - Recursos Humanos: los proyectos de su lista de trabajadores (el
 *   corporativo, todos).
 * - Residente de obra y Producción: el de su proyecto.
 * - Control de proyecto (módulo de área «control_proyecto», aún por crear):
 *   corporativo = todos; de obra = el de su proyecto.
 * Siempre por el proyecto principal (los adicionales usan el de su padre).
 */
class AccesoFuerzaLaboral
{
    /** Áreas de obra que la ven (por nombre). */
    public const AREAS_OBRA = [AccesoTareo::AREA_RESIDENTE, AccesoTareo::AREA_PRODUCCION];

    /** Módulo de área de «Control de proyecto» (cuando se cree, sus empleados ya la ven). */
    public const MODULO_CONTROL = 'control_proyecto';

    /** @return Collection<int, Proyecto> proyectos principales que ve, por código */
    public static function proyectos(CuentaEmpleado|User $actor): Collection
    {
        $principales = Proyecto::where('empresa_id', $actor->empresa_id)->whereNull('proyecto_padre_id')->orderBy('codigo');
        if ($actor instanceof User) {
            return $principales->get();
        }
        if (AprobacionPrecios::administradoresCorporativos($actor->empresa_id)->where('cuenta_empleado_id', $actor->id)->exists()) {
            return $principales->get();
        }

        $ids = Trabajador::proyectosDe($actor)->pluck('id');
        foreach ($actor->empleadosActivos()->with('area')->get() as $e) {
            $area = $e->area;
            if (! $area) {
                continue;
            }
            $control = in_array(self::MODULO_CONTROL, $area->modulos ?? [], true);
            $deObra = $area->tipo === Area::TIPO_PROYECTO && in_array($area->nombre, self::AREAS_OBRA, true);
            if ($control && $e->proyecto_id === null) {
                return $principales->get();
            }
            if (($control || $deObra) && $e->proyecto_id) {
                $ids->push($e->proyecto_id);
            }
        }
        $padres = Proyecto::whereIn('id', $ids)->pluck('proyecto_padre_id')->filter();

        return $principales->whereIn('id', $ids->merge($padres)->unique())->get();
    }

    /** ¿La ve en algún proyecto? (para el menú «Ver fuerza laboral»). */
    public static function veAlgo(CuentaEmpleado $cuenta): bool
    {
        return self::proyectos($cuenta)->isNotEmpty();
    }

    public static function puedeVer(CuentaEmpleado|User $actor, int $proyectoPrincipalId): bool
    {
        return self::proyectos($actor)->contains('id', $proyectoPrincipalId);
    }
}
