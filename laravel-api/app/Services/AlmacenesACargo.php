<?php

namespace App\Services;

use App\Models\Almacen;
use App\Models\CuentaEmpleado;
use App\Models\Empleado;
use App\Models\EnvioAlmacen;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Los almacenes a cargo de un almacenero: los NO cerrados de los que es
 * responsable alguno de sus registros activos cuya área usa el módulo
 * Almacén. Lo usan el ingreso a almacén (Bloque F) y «Requerimientos del
 * proyecto» (Almacén, paso 1.2).
 */
class AlmacenesACargo
{
    /** Mis registros activos cuya área usa el módulo Almacén, por id. */
    public static function empleados(CuentaEmpleado $cuenta): Collection
    {
        return $cuenta->empleadosActivos()->with('area:id,nombre,modulos')->get()
            ->filter(fn (Empleado $e) => $e->area?->usaModulo('almacen'))->keyBy('id');
    }

    /** Almacenes (no cerrados) de los que soy responsable, por id. */
    public static function almacenes(CuentaEmpleado $cuenta, ?Collection $empleados = null): Collection
    {
        $empleados ??= self::empleados($cuenta);

        return Almacen::where('empresa_id', $cuenta->empresa_id)
            ->whereIn('responsable_id', $empleados->keys())->where('estado', '!=', 'cerrado')
            ->with(['proyecto:id,codigo,nombre', 'responsable:id,nombre_completo'])
            ->orderByRaw("CASE tipo WHEN 'proyecto' THEN 1 WHEN 'sede_central' THEN 2 ELSE 3 END")->orderBy('codigo')
            ->get()->keyBy('id');
    }

    /**
     * Requerimientos que ve el almacenero (decisión del usuario, opción c):
     * - almacén de proyecto: todos los requerimientos de ese proyecto;
     * - almacén de sede central: todos los corporativos;
     * - además, cualquier requerimiento cuyo material el logístico ya envió
     *   (guía en ruta) a uno de sus almacenes, también el de tránsito.
     * Sin almacenes a cargo no ve ninguno.
     */
    public static function alcanceRequerimientos(Builder $q, Collection $almacenes): Builder
    {
        if ($almacenes->isEmpty()) {
            return $q->whereRaw('1 = 0');
        }
        $proyectos = $almacenes->where('tipo', 'proyecto')->pluck('proyecto_id')->filter()->unique()->values();
        $sede = $almacenes->contains('tipo', 'sede_central');
        $tabla = $q->getModel()->getTable();

        return $q->where(function ($w) use ($proyectos, $sede, $almacenes, $tabla) {
            $w->when($proyectos->isNotEmpty(), fn ($w) => $w->orWhereIn("$tabla.proyecto_id", $proyectos))
                ->when($sede, fn ($w) => $w->orWhereNull("$tabla.proyecto_id"))
                ->orWhereExists(fn ($e) => $e->select(DB::raw(1))->from('envios_almacen as ea')
                    ->whereColumn('ea.requerimiento_id', "$tabla.id")
                    ->whereIn('ea.almacen_id', $almacenes->keys())
                    ->where('ea.estado', EnvioAlmacen::EN_RUTA));
        });
    }
}
