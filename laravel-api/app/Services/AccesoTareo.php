<?php

namespace App\Services;

use App\Models\Area;
use App\Models\CuentaEmpleado;
use App\Models\Empleado;
use App\Models\Proyecto;
use App\Models\Tareo;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Quién VE el tareo («Ver tareo», solo ver y descargar):
 * - Gerente: todos los proyectos.
 * - Recursos Humanos y administradores (de obra o corporativo): los de
 *   «Trabajadores de obra» (ver AccesoTrabajadores).
 * - Residente de obra: el de su proyecto (lo aprueba o lo devuelve y comenta).
 * - Producción: el de su proyecto (comenta), pero solo el de construcción
 *   civil: operarios, oficiales y peones (ver regimenes()).
 * - Contador (módulo Contabilidad) y planillero pagador (módulo Planillas):
 *   corporativo = todos; de obra = el de su proyecto.
 * Las demás áreas no lo ven: cada empleado tiene «Mi tareo» con su fila.
 * El CORPORATIVO (oficina central) lo llena y lo cierra el administrador
 * corporativo; lo ven completo, además, Recursos Humanos, Contabilidad y
 * Planillas corporativos y el gerente (ver veCorporativo).
 * Siempre por el proyecto principal (los adicionales usan el de su padre).
 */
class AccesoTareo
{
    public const AREA_RESIDENTE = 'Residente de obra';

    public const AREA_PRODUCCION = 'Producción';

    /** Lo único que ve Producción: el régimen de los operarios, oficiales y peones. */
    public const REGIMENES_PRODUCCION = ['construccion_civil'];

    /** Áreas de obra que comentan el tareo, por tipo de comentario. */
    public const COMENTAN = ['produccion' => self::AREA_PRODUCCION, 'residente' => self::AREA_RESIDENTE];

    /** Módulos que ven el tareo para pagar la planilla. */
    public const MODULOS_PLANILLA = ['contabilidad', 'planillas'];

    /**
     * @param  bool  $conProduccion  contar también los que ve solo por ser de Producción
     * @return Collection<int, Proyecto> proyectos principales que ve, por código
     */
    public static function proyectos(CuentaEmpleado|User $actor, bool $conProduccion = true): Collection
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
            $comenta = $area->tipo === Area::TIPO_PROYECTO && in_array($area->nombre, self::COMENTAN, true)
                && ($conProduccion || $area->nombre !== self::AREA_PRODUCCION);
            if ($planilla && $e->proyecto_id === null) {
                return $principales->get();
            }
            if (($planilla || $comenta) && $e->proyecto_id) {
                $ids->push($e->proyecto_id);
            }
        }
        $padres = Proyecto::whereIn('id', $ids)->pluck('proyecto_padre_id')->filter();

        return $principales->whereIn('id', $ids->merge($padres)->unique())->get();
    }

    /** Su lugar de administrador corporativo: el que llena y cierra el tareo de la oficina central. Null si no lo es. */
    public static function llenaCorporativo(CuentaEmpleado|User $actor): ?Empleado
    {
        return $actor instanceof User ? null
            : AprobacionPrecios::administradoresCorporativos($actor->empresa_id)->where('cuenta_empleado_id', $actor->id)->orderBy('id')->first();
    }

    /** ¿Ve completo el tareo de la oficina central? */
    public static function veCorporativo(CuentaEmpleado|User $actor): bool
    {
        if ($actor instanceof User || self::llenaCorporativo($actor) || AccesoTrabajadores::esRrhhCorporativo($actor)) {
            return true;
        }

        return $actor->empleadosActivos()->whereNull('proyecto_id')->with('area')->get()
            ->contains(fn (Empleado $e) => array_intersect(self::MODULOS_PLANILLA, $e->area?->modulos ?? []) !== []);
    }

    /** ¿Ve algún tareo? (para el menú «Ver tareo»). */
    public static function veAlgo(CuentaEmpleado $cuenta): bool
    {
        return self::proyectos($cuenta)->isNotEmpty() || self::veCorporativo($cuenta);
    }

    /**
     * Su lugar en esa área de obra (p. ej. «Residente de obra») del proyecto
     * principal o de uno de sus adicionales; null si no lo es.
     */
    public static function lugarEn(CuentaEmpleado|User $actor, ?int $proyectoPrincipalId, string $area): ?Empleado
    {
        if ($actor instanceof User || $proyectoPrincipalId === null) {
            return null;
        }
        $proyectos = Proyecto::where('id', $proyectoPrincipalId)->orWhere('proyecto_padre_id', $proyectoPrincipalId)->pluck('id');

        return $actor->empleadosActivos()->whereIn('proyecto_id', $proyectos)
            ->whereHas('area', fn ($q) => $q->where('tipo', Area::TIPO_PROYECTO)->where('nombre', $area))
            ->orderByRaw('proyecto_id = ? desc', [$proyectoPrincipalId])->first();
    }

    /** Tipos de comentario que puede dejar en ese proyecto ('produccion', 'residente'). */
    public static function comentaComo(CuentaEmpleado|User $actor, ?int $proyectoPrincipalId): array
    {
        return array_keys(array_filter(self::COMENTAN, fn ($area) => self::lugarEn($actor, $proyectoPrincipalId, $area) !== null));
    }

    public static function puedeVer(CuentaEmpleado|User $actor, int $proyectoPrincipalId): bool
    {
        return self::proyectos($actor)->contains('id', $proyectoPrincipalId);
    }

    /**
     * Regímenes que ve en ese proyecto (principal): todos o, si entra solo
     * por ser de Producción, el de construcción civil (operarios, oficiales y
     * peones). Vacío = no ve nada.
     *
     * @return array<int, string>
     */
    public static function regimenes(CuentaEmpleado|User $actor, int $proyectoPrincipalId): array
    {
        if (self::proyectos($actor, false)->contains('id', $proyectoPrincipalId)) {
            return array_keys(Tareo::REGIMENES);
        }

        return self::puedeVer($actor, $proyectoPrincipalId) ? self::REGIMENES_PRODUCCION : [];
    }
}
