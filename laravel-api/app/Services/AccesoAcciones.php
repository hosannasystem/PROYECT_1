<?php

namespace App\Services;

use App\Models\AccionTrabajador;
use App\Models\Area;
use App\Models\CuentaEmpleado;
use App\Models\Empleado;
use App\Models\Proyecto;
use App\Models\Trabajador;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Acciones del trabajador (conducta): quién registra y quién ve.
 * - REGISTRA: cualquier área de la obra, a su personal; el gerente, el
 *   administrador corporativo y Recursos Humanos corporativo, en todas.
 * - VE TODO lo de la obra: Residente y Recursos Humanos de la obra; gerente,
 *   administrador corporativo y Recursos Humanos corporativo, todas.
 * - Producción registra y ve solo construcción civil (operarios, oficiales y
 *   peones), igual que en el tareo.
 * - Las demás áreas ven solo lo que registró su área en esa obra.
 * - Nadie se evalúa a sí mismo ni ve lo registrado sobre él.
 * Siempre por el proyecto principal (los adicionales usan el de su padre).
 */
class AccesoAcciones
{
    /** Nombre del área cuando registra el gerente. */
    public const GERENCIA = 'Gerencia';

    /**
     * Desde qué áreas actúa en cada obra (principal).
     *
     * @return Collection<int, array<int, array{area_id: ?int, area: string, nombre: string, ve_todo: bool, produccion: bool}>> por id del proyecto
     */
    public static function lugares(CuentaEmpleado|User $actor): Collection
    {
        $obras = Proyecto::where('empresa_id', $actor->empresa_id)->whereNull('proyecto_padre_id')->pluck('id');
        if ($actor instanceof User) {
            $yo = ['area_id' => null, 'area' => self::GERENCIA, 'nombre' => $actor->name, 've_todo' => true, 'produccion' => false];

            return $obras->mapWithKeys(fn ($id) => [$id => [$yo]]);
        }

        $empleados = $actor->empleadosActivos()->with(['area', 'proyecto:id,proyecto_padre_id'])->orderBy('id')->get()->filter(fn (Empleado $e) => $e->area !== null);
        $lugar = fn (Empleado $e, bool $veTodo) => [
            'area_id' => $e->area_id, 'area' => $e->area->nombre, 'nombre' => $e->nombre_completo,
            've_todo' => $veTodo, 'produccion' => $e->area->nombre === AccesoTareo::AREA_PRODUCCION,
        ];
        $r = [];
        foreach ($empleados as $e) {
            if ($e->proyecto_id !== null) {
                if ($e->area->tipo === Area::TIPO_PROYECTO) {
                    $obra = $e->proyecto->proyecto_padre_id ?? $e->proyecto_id;
                    $r[$obra][$e->area_id] ??= $lugar($e, $e->area->nombre === AccesoTareo::AREA_RESIDENTE || $e->area->usaModulo('recursos_humanos'));
                }
            } elseif ($e->area->usaModulo('recursos_humanos') || AprobacionPrecios::esAdministradorCorporativo($e)) {
                foreach ($obras as $obra) {
                    $r[$obra][$e->area_id] ??= $lugar($e, true);
                }
            }
        }

        // Primero el lugar con el que ve todo.
        return collect($r)->map(fn ($x) => collect($x)->sortByDesc('ve_todo')->values()->all());
    }

    /** @return Collection<int, Proyecto> obras (principales) donde actúa, por código */
    public static function proyectos(CuentaEmpleado|User $actor): Collection
    {
        return Proyecto::whereIn('id', self::lugares($actor)->keys())->orderBy('codigo')->get();
    }

    /** El lugar desde el que registra en esa obra: el del área pedida o, sin pedir ninguna, el primero. Null si no puede. */
    public static function lugar(CuentaEmpleado|User $actor, Proyecto $obra, ?int $areaId): ?array
    {
        $lugares = collect(self::lugares($actor)->get($obra->id, []));

        return $areaId === null ? $lugares->first() : $lugares->firstWhere('area_id', $areaId);
    }

    /**
     * A quiénes puede registrar desde esa área: trabajadores y staff de la
     * obra con DNI, menos él mismo.
     *
     * @return Collection<string, array<string, mixed>> por DNI
     */
    public static function personas(CuentaEmpleado|User $actor, Proyecto $obra, ?int $areaId): Collection
    {
        $lugar = self::lugar($actor, $obra, $areaId);
        if (! $lugar) {
            return collect();
        }

        return AccesoKardexEpp::personasDe($obra)->except(self::misDni($actor))
            ->when($lugar['produccion'], fn ($x) => $x->filter(fn ($p) => in_array($p['regimen'], AccesoTareo::REGIMENES_PRODUCCION, true)));
    }

    /** Trabajadores activos que no se pueden evaluar por no tener DNI. $lugares = los suyos en esa obra. */
    public static function sinDni(Proyecto $obra, array $lugares): int
    {
        return Trabajador::where('proyecto_id', $obra->id)->where('activo', true)->whereNull('dni')
            ->when(! collect($lugares)->contains('produccion', false), fn ($q) => $q->whereIn('regimen', AccesoTareo::REGIMENES_PRODUCCION))->count();
    }

    /** Las acciones de esa obra que ve. */
    public static function visibles(CuentaEmpleado|User $actor, Proyecto $obra): Builder
    {
        $lugares = collect(self::lugares($actor)->get($obra->id, []));
        $q = AccionTrabajador::where('proyecto_id', $obra->id)->whereNotIn('dni', self::misDni($actor));
        if ($lugares->contains('ve_todo', true)) {
            return $q;
        }

        return $q->where(fn ($w) => $w->whereIn('area_id', $lugares->pluck('area_id'))
            ->when($lugares->contains('produccion', true), fn ($w) => $w->orWhereIn('regimen', AccesoTareo::REGIMENES_PRODUCCION)));
    }

    /** Si la acción es de su área en esa obra (y no es sobre él): el nombre con que firma. Si no, null. */
    public static function deSuArea(CuentaEmpleado|User $actor, AccionTrabajador $a): ?string
    {
        if ($a->empresa_id !== $actor->empresa_id || in_array($a->dni, self::misDni($actor), true)) {
            return null;
        }

        return collect(self::lugares($actor)->get($a->proyecto_id, []))->first(fn ($l) => $l['area_id'] === $a->area_id)['nombre'] ?? null;
    }

    /** @return array<int, string> los DNI de quien entró (el gerente no tiene) */
    private static function misDni(CuentaEmpleado|User $actor): array
    {
        return $actor instanceof User ? [] : $actor->empleados()->whereNotNull('dni')->pluck('dni')->unique()->values()->all();
    }
}
