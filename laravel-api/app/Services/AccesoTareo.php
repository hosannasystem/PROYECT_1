<?php

namespace App\Services;

use App\Models\Area;
use App\Models\CuentaEmpleado;
use App\Models\Proyecto;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Quién VE el tareo («Ver tareo», solo ver y descargar):
 * - Gerente: todos los proyectos.
 * - Recursos Humanos y administradores (de obra o corporativo): los de
 *   «Trabajadores de obra» (ver AccesoTrabajadores).
 * - Residente de obra: el de su proyecto.
 * - Contador (módulo Contabilidad) y planillero pagador (módulo Planillas):
 *   corporativo = todos; de obra = el de su proyecto.
 * Siempre por el proyecto principal (los adicionales usan el de su padre).
 */
class AccesoTareo
{
    public const AREA_RESIDENTE = 'Residente de obra';

    /** Módulos que ven el tareo para pagar la planilla. */
    public const MODULOS_PLANILLA = ['contabilidad', 'planillas'];

    /** @return Collection<int, Proyecto> proyectos principales que ve, por código */
    public static function proyectos(CuentaEmpleado|User $actor): Collection
    {
        $principales = Proyecto::where('empresa_id', $actor->empresa_id)->whereNull('proyecto_padre_id')->orderBy('codigo');
        if ($actor instanceof User) {
            return $principales->get();
        }

        $ids = AccesoTrabajadores::de($actor)->ver->pluck('id');
        foreach ($actor->empleadosActivos()->with('area')->get() as $e) {
            $area = $e->area;
            if (! $area) {
                continue;
            }
            $planilla = array_intersect(self::MODULOS_PLANILLA, $area->modulos ?? []) !== [];
            $residente = $area->tipo === Area::TIPO_PROYECTO && $area->nombre === self::AREA_RESIDENTE;
            if ($planilla && $e->proyecto_id === null) {
                return $principales->get();
            }
            if (($planilla || $residente) && $e->proyecto_id) {
                $ids->push($e->proyecto_id);
            }
        }
        $padres = Proyecto::whereIn('id', $ids)->pluck('proyecto_padre_id')->filter();

        return $principales->whereIn('id', $ids->merge($padres)->unique())->get();
    }

    /** ¿Ve algún tareo? (para el menú «Ver tareo»). */
    public static function veAlgo(CuentaEmpleado $cuenta): bool
    {
        return self::proyectos($cuenta)->isNotEmpty();
    }

    public static function puedeVer(CuentaEmpleado|User $actor, int $proyectoPrincipalId): bool
    {
        return self::proyectos($actor)->contains('id', $proyectoPrincipalId);
    }
}
