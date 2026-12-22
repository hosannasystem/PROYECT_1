<?php

namespace App\Services;

use App\Models\Area;
use App\Models\CuentaEmpleado;
use App\Models\Empleado;
use App\Models\Proyecto;
use App\Models\Trabajador;
use Illuminate\Support\Collection;

/**
 * Quién revisa el rooster («Revisar rooster»): los empleados activos de un
 * área de PROYECTO (del proyecto o de un adicional suyo), menos Recursos
 * Humanos, que es quien lo hace. Cada área lo acepta o lo modifica; el
 * Residente de obra aprueba los cambios.
 */
class AccesoRooster
{
    /** @return Collection<int, Empleado> sus lugares que revisan roosters */
    public static function lugares(CuentaEmpleado $cuenta): Collection
    {
        return $cuenta->empleadosActivos()->whereNotNull('proyecto_id')->with('area')->get()
            ->filter(fn (Empleado $e) => $e->area && ! in_array(Trabajador::MODULO, $e->area->modulos ?? [], true))->values();
    }

    /** @return Collection<int, Proyecto> proyectos principales donde revisa, por código */
    public static function proyectos(CuentaEmpleado $cuenta): Collection
    {
        $ids = self::lugares($cuenta)->pluck('proyecto_id');
        $padres = Proyecto::whereIn('id', $ids)->pluck('proyecto_padre_id')->filter();

        return Proyecto::where('empresa_id', $cuenta->empresa_id)->whereNull('proyecto_padre_id')
            ->whereIn('id', $ids->merge($padres)->unique())->orderBy('codigo')->get();
    }

    public static function veAlgo(CuentaEmpleado $cuenta): bool
    {
        return self::lugares($cuenta)->isNotEmpty();
    }

    /**
     * Su lugar en ese proyecto principal (o en un adicional suyo); si tiene
     * varios, primero el de Residente de obra y luego el del proyecto principal.
     */
    public static function lugarEn(CuentaEmpleado $cuenta, int $proyectoPrincipalId): ?Empleado
    {
        $proyectos = Proyecto::where('id', $proyectoPrincipalId)->orWhere('proyecto_padre_id', $proyectoPrincipalId)->pluck('id');

        return self::lugares($cuenta)->filter(fn (Empleado $e) => $proyectos->contains($e->proyecto_id))
            ->sortBy(fn (Empleado $e) => [self::esResidente($e) ? 0 : 1, $e->proyecto_id === $proyectoPrincipalId ? 0 : 1])
            ->first();
    }

    public static function esResidente(?Empleado $e): bool
    {
        return $e?->area && $e->area->tipo === Area::TIPO_PROYECTO && $e->area->nombre === AccesoTareo::AREA_RESIDENTE;
    }
}
