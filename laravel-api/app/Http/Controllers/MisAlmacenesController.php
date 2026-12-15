<?php

namespace App\Http\Controllers;

use App\Models\Almacen;
use App\Models\CuentaEmpleado;
use App\Models\Empleado;
use Illuminate\Http\Request;

/**
 * «Mis almacenes» del empleado que entró (actor empleado): los almacenes
 * de los que es responsable, por cualquiera de sus lugares de trabajo
 * ACTIVOS cuya área tiene el módulo Almacén. Los cerrados no se muestran.
 * Por ahora solo se ven; los movimientos (ingresos, salidas, stock)
 * llegan con el módulo de almacén.
 */
class MisAlmacenesController extends Controller
{
    public function index(Request $request)
    {
        /** @var CuentaEmpleado $cuenta */
        $cuenta = $request->user();

        // Sus registros activos cuya área usa el módulo Almacén.
        $empleados = $cuenta->empleadosActivos()
            ->with('area:id,nombre,modulos')
            ->get()
            ->filter(fn (Empleado $e) => $e->area?->usaModulo('almacen'))
            ->keyBy('id');

        abort_if($empleados->isEmpty(), 403, 'Tu área no tiene el módulo Almacén.');

        $almacenes = Almacen::where('empresa_id', $cuenta->empresa_id)
            ->whereIn('responsable_id', $empleados->keys())
            ->where('estado', '!=', 'cerrado')
            ->with([
                'distrito.provincia.departamento',
                'proyecto:id,codigo,nombre,estado,proyecto_padre_id',
                'proyecto.padre:id,codigo',
            ])
            ->orderByRaw("CASE tipo WHEN 'proyecto' THEN 1 WHEN 'sede_central' THEN 2 ELSE 3 END")
            ->orderBy('codigo')
            ->get()
            ->map(function (Almacen $a) use ($empleados) {
                $prov = $a->distrito?->provincia;

                return [
                    'id' => $a->id,
                    'codigo' => $a->codigo,
                    'nombre' => $a->nombre,
                    'tipo' => $a->tipo,
                    'tipo_texto' => Almacen::TIPOS[$a->tipo] ?? $a->tipo,
                    'estado' => $a->estado,
                    'estado_texto' => $a->estado_texto,
                    'direccion' => $a->direccion,
                    'referencia' => $a->referencia,
                    'distrito' => $a->distrito?->nombre,
                    'provincia' => $prov?->nombre,
                    'departamento' => $prov?->departamento?->nombre,
                    'codigo_establecimiento' => $a->codigo_establecimiento,
                    'tipo_establecimiento' => $a->tipo_establecimiento,
                    'actividad_economica' => $a->actividad_economica,
                    'proyecto' => $a->proyecto ? [
                        'codigo' => $a->proyecto->codigo,
                        'nombre' => $a->proyecto->nombre,
                        'estado_texto' => $a->proyecto->estado_texto,
                        'es_adicional' => $a->proyecto->esAdicional(),
                        'padre_codigo' => $a->proyecto->padre?->codigo,
                    ] : null,
                    // Con qué área está a cargo (si trabaja en varios lugares).
                    'como' => $empleados->get($a->responsable_id)?->area?->nombre,
                ];
            })
            ->values();

        return response()->json(['data' => $almacenes]);
    }
}
