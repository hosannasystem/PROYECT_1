<?php

namespace App\Services;

use App\Models\Area;
use App\Models\CuentaEmpleado;
use App\Models\Empleado;
use App\Models\Proyecto;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Quién VE el tareo («Ver tareo», solo ver y descargar):
 * - Gerente: todos los proyectos.
 * - Recursos Humanos y administradores (de obra o corporativo): los de
 *   «Trabajadores de obra» (ver AccesoTrabajadores).
 * - Residente de obra: el de su proyecto (lo aprueba o lo devuelve y comenta).
 * - Producción: el de su proyecto (comenta).
 * - Contador (módulo Contabilidad) y planillero pagador (módulo Planillas):
 *   corporativo = todos; de obra = el de su proyecto.
 * Siempre por el proyecto principal (los adicionales usan el de su padre).
 */
class AccesoTareo
{
    public const AREA_RESIDENTE = 'Residente de obra';

    public const AREA_PRODUCCION = 'Producción';

    /** Áreas de obra que comentan el tareo, por tipo de comentario. */
    public const COMENTAN = ['produccion' => self::AREA_PRODUCCION, 'residente' => self::AREA_RESIDENTE];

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
            $residente = $area->tipo === Area::TIPO_PROYECTO && in_array($area->nombre, self::COMENTAN, true);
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

    /**
     * Su lugar en esa área de obra (p. ej. «Residente de obra») del proyecto
     * principal o de uno de sus adicionales; null si no lo es.
     */
    public static function lugarEn(CuentaEmpleado|User $actor, int $proyectoPrincipalId, string $area): ?Empleado
    {
        if ($actor instanceof User) {
            return null;
        }
        $proyectos = Proyecto::where('id', $proyectoPrincipalId)->orWhere('proyecto_padre_id', $proyectoPrincipalId)->pluck('id');

        return $actor->empleadosActivos()->whereIn('proyecto_id', $proyectos)
            ->whereHas('area', fn ($q) => $q->where('tipo', Area::TIPO_PROYECTO)->where('nombre', $area))
            ->orderByRaw('proyecto_id = ? desc', [$proyectoPrincipalId])->first();
    }

    /** Tipos de comentario que puede dejar en ese proyecto ('produccion', 'residente'). */
    public static function comentaComo(CuentaEmpleado|User $actor, int $proyectoPrincipalId): array
    {
        return array_keys(array_filter(self::COMENTAN, fn ($area) => self::lugarEn($actor, $proyectoPrincipalId, $area) !== null));
    }

    public static function puedeVer(CuentaEmpleado|User $actor, int $proyectoPrincipalId): bool
    {
        return self::proyectos($actor)->contains('id', $proyectoPrincipalId);
    }
}
