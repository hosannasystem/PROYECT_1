<?php

namespace App\Services;

use App\Models\Area;
use App\Models\CuentaEmpleado;
use App\Models\Proyecto;
use App\Models\Trabajador;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Historial del trabajador (hoja de vida): quién ve a quién.
 * - Gerente, administrador corporativo y Recursos Humanos corporativo: a
 *   todos, de todas las obras. Recursos Humanos de obra: a los de su obra.
 * - Residente: solo a quienes están (activos) en su obra, y de la ficha solo
 *   si cumplieron, sin el detalle.
 * - De cada persona que ven, ven también lo de sus otras obras.
 * - Nadie ve su propio historial. Las demás áreas y el trabajador, ninguno.
 * - La marca «Recomendado» la pone solo Recursos Humanos.
 * Siempre por el proyecto principal (los adicionales usan el de su padre).
 */
class AccesoHistorial
{
    /** @return Collection<int, Proyecto> obras (principales) que ve, por código */
    public static function obras(CuentaEmpleado|User $actor): Collection
    {
        $principales = Proyecto::where('empresa_id', $actor->empresa_id)->whereNull('proyecto_padre_id')->orderBy('codigo');
        if (self::veTodas($actor)) {
            return $principales->get();
        }
        $ids = $actor->empleadosActivos()->whereNotNull('proyecto_id')
            ->whereHas('area', fn ($q) => $q->where('tipo', Area::TIPO_PROYECTO)->where('nombre', AccesoTareo::AREA_RESIDENTE))->pluck('proyecto_id');
        $padres = Proyecto::whereIn('id', $ids)->pluck('proyecto_padre_id')->filter();

        return $principales->whereIn('id', $ids->merge($padres)->merge(Trabajador::proyectosDe($actor)->pluck('id'))->unique())->get();
    }

    public static function veAlgo(CuentaEmpleado $cuenta): bool
    {
        return self::obras($cuenta)->isNotEmpty();
    }

    /** ¿Ve todo en esa obra (inactivos y el detalle de la ficha)? El Residente no. */
    public static function completo(CuentaEmpleado|User $actor, Proyecto $obra): bool
    {
        return $obra->empresa_id === $actor->empresa_id && (self::veTodas($actor) || Trabajador::proyectosDe($actor)->contains('id', $obra->id));
    }

    /**
     * Las personas de esa obra cuyo historial ve (trabajadores y staff, con DNI).
     *
     * @return Collection<string, array<string, mixed>> por DNI (vacío = no ve esa obra)
     */
    public static function personas(CuentaEmpleado|User $actor, Proyecto $obra): Collection
    {
        if (! self::obras($actor)->contains('id', $obra->id)) {
            return collect();
        }

        return AccesoKardexEpp::personasDe($obra)->except(AccesoAcciones::misDni($actor))
            ->when(! self::completo($actor, $obra), fn ($x) => $x->where('activo', true));
    }

    /** Si puede poner la marca «Recomendado» en esa obra: el nombre con que firma. Solo Recursos Humanos. */
    public static function marca(CuentaEmpleado|User $actor, Proyecto $obra): ?string
    {
        if ($actor instanceof User || ! Trabajador::proyectosDe($actor)->contains('id', $obra->id)) {
            return null;
        }
        $suyas = Proyecto::where('id', $obra->id)->orWhere('proyecto_padre_id', $obra->id)->pluck('id');

        return $actor->empleadosActivos()->whereHas('area', fn ($q) => $q->whereJsonContains('modulos', Trabajador::MODULO))
            ->where(fn ($q) => $q->whereNull('proyecto_id')->orWhereIn('proyecto_id', $suyas))->orderBy('id')->value('nombre_completo');
    }

    private static function veTodas(CuentaEmpleado|User $actor): bool
    {
        return $actor instanceof User || AccesoTrabajadores::esRrhhCorporativo($actor)
            || AprobacionPrecios::administradoresCorporativos($actor->empresa_id)->where('cuenta_empleado_id', $actor->id)->exists();
    }
}
