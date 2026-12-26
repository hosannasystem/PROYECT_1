<?php

namespace App\Services;

use App\Models\Area;
use App\Models\CuentaEmpleado;
use App\Models\Proyecto;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Quién VE las actas de inspección de equipos (las llena quien digita los
 * equipos: ver AccesoEquipos::digita):
 * - Gerente y Administrador corporativo: todos los proyectos.
 * - Control de proyecto: el corporativo, todos; el de obra, el suyo.
 * - Personal de equipos, Producción y Administrador de obra: el suyo.
 * El del proyecto principal ve también sus adicionales.
 */
class AccesoActas
{
    /** @return Collection<int, Proyecto> por código */
    public static function proyectos(CuentaEmpleado|User $actor): Collection
    {
        if ($actor instanceof User || self::veTodos($actor)) {
            return Proyecto::where('empresa_id', $actor->empresa_id)->orderBy('codigo')->get();
        }

        return AccesoEquipos::proyectos($actor, [...Area::MODULOS_SOLO_PROYECTO, Area::MODULO_CONTROL_PROYECTO, 'administracion'])
            ->merge(AccesoEquipos::proyectosDeAreas($actor, [AccesoTareo::AREA_PRODUCCION]))
            ->unique('id')->sortBy('codigo')->values();
    }

    public static function llena(CuentaEmpleado|User $actor, Proyecto $proyecto): bool
    {
        return $actor instanceof CuentaEmpleado && AccesoEquipos::digita($actor, $proyecto);
    }

    /** La aprueba o devuelve el jefe de equipos de ese proyecto. */
    public static function aprueba(CuentaEmpleado|User $actor, Proyecto $proyecto): bool
    {
        return $actor instanceof CuentaEmpleado && AccesoEquipos::proyectos($actor, [Area::MODULO_JEFE_EQUIPOS])->contains('id', $proyecto->id);
    }

    private static function veTodos(CuentaEmpleado $cuenta): bool
    {
        return AprobacionPrecios::administradoresCorporativos($cuenta->empresa_id)->where('cuenta_empleado_id', $cuenta->id)->exists()
            || $cuenta->empleadosActivos()->whereNull('proyecto_id')->whereHas('area', fn ($q) => $q->whereJsonContains('modulos', Area::MODULO_CONTROL_PROYECTO))->exists();
    }
}
