<?php

namespace App\Services;

use App\Models\Area;
use App\Models\CuentaEmpleado;
use App\Models\Empleado;
use App\Models\Proyecto;
use Illuminate\Support\Collection;

/**
 * Quién trabaja con los equipos de un proyecto (siempre personal de obra;
 * el del proyecto principal atiende también sus adicionales):
 * - Asistente del jefe de equipos: digita (opción B de la hoja).
 * - Jefe de equipos: ve todo; digita solo si el proyecto no tiene asistente
 *   (opción A).
 * - Controlador de equipos: ayuda a digitar partes y paradas.
 */
class AccesoEquipos
{
    /** @return Collection<int, Proyecto> proyectos y adicionales donde tiene alguno de esos módulos, por código */
    public static function proyectos(CuentaEmpleado $cuenta, array $modulos = Area::MODULOS_SOLO_PROYECTO): Collection
    {
        $ids = $cuenta->empleadosActivos()->whereNotNull('proyecto_id')->with('area')->get()
            ->filter(fn (Empleado $e) => self::cuenta($e->area, $modulos))->pluck('proyecto_id');

        return Proyecto::where('empresa_id', $cuenta->empresa_id)
            ->where(fn ($q) => $q->whereIn('id', $ids)->orWhereIn('proyecto_padre_id', $ids))
            ->orderBy('codigo')->get();
    }

    /**
     * Lo mismo para las áreas de obra que se reconocen por su nombre (Producción, Residente).
     *
     * @param  list<string>  $areas
     * @return Collection<int, Proyecto>
     */
    public static function proyectosDeAreas(CuentaEmpleado $cuenta, array $areas): Collection
    {
        $ids = $cuenta->empleadosActivos()->whereNotNull('proyecto_id')
            ->whereHas('area', fn ($q) => $q->where('tipo', Area::TIPO_PROYECTO)->whereIn('nombre', $areas))->pluck('proyecto_id');

        return Proyecto::where('empresa_id', $cuenta->empresa_id)->where(fn ($q) => $q->whereIn('id', $ids)->orWhereIn('proyecto_padre_id', $ids))
            ->orderBy('codigo')->get();
    }

    /** ¿El proyecto (o su principal) tiene un asistente activo y con acceso al sistema? */
    public static function tieneAsistente(Proyecto $proyecto): bool
    {
        return Empleado::where('empresa_id', $proyecto->empresa_id)
            ->whereIn('proyecto_id', array_filter([$proyecto->id, $proyecto->proyecto_padre_id]))
            ->where('activo', true)->whereNotNull('cuenta_empleado_id')
            ->whereHas('area', fn ($q) => $q->where('tipo', Area::TIPO_PROYECTO)->whereJsonContains('modulos', Area::MODULO_ASISTENTE_EQUIPOS))
            ->exists();
    }

    /** ¿Crea y modifica los equipos de ese proyecto? El asistente; el jefe, si no hay asistente. */
    public static function digita(CuentaEmpleado $cuenta, Proyecto $proyecto): bool
    {
        if (self::proyectos($cuenta, [Area::MODULO_ASISTENTE_EQUIPOS])->contains('id', $proyecto->id)) {
            return true;
        }

        return self::proyectos($cuenta, [Area::MODULO_JEFE_EQUIPOS])->contains('id', $proyecto->id) && ! self::tieneAsistente($proyecto);
    }

    private static function cuenta(?Area $area, array $modulos): bool
    {
        return $area?->tipo === Area::TIPO_PROYECTO && array_intersect($modulos, $area->modulos ?? []) !== [];
    }
}
