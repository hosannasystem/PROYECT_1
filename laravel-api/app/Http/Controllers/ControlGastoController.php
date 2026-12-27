<?php

namespace App\Http\Controllers;

use App\Models\CuentaEmpleado;
use App\Models\Presupuesto;
use App\Models\Proyecto;
use App\Models\User;
use App\Services\AprobacionPrecios;
use App\Services\ControlGasto;
use Illuminate\Http\Request;

/**
 * «Control del gasto»: solo el administrador corporativo
 * (/empleado/control-gasto) y el gerente (/staff/control-gasto), porque muestra precios. Lo presupuestado en los APUs contra las órdenes de cada obra.
 */
class ControlGastoController extends Controller
{
    /** Los proyectos y adicionales que ya tienen presupuesto. */
    public function opciones(Request $request)
    {
        $empresaId = $this->empresa($request);
        $proyectos = Proyecto::where('empresa_id', $empresaId)->whereIn('id', Presupuesto::where('empresa_id', $empresaId)->select('proyecto_id'))
            ->orderByRaw('COALESCE(proyecto_padre_id, id)')->orderByRaw('proyecto_padre_id IS NOT NULL')->orderBy('codigo')->get();
        $codigos = Proyecto::whereIn('id', $proyectos->pluck('proyecto_padre_id')->filter())->pluck('codigo', 'id');

        return response()->json(['proyectos' => $proyectos->map(fn (Proyecto $p) => PresupuestoController::proyecto($p, $codigos[$p->proyecto_padre_id] ?? null))]);
    }

    public function show(Request $request, Proyecto $proyecto)
    {
        return response()->json($this->control($request, $proyecto)->resumen());
    }

    public function partida(Request $request, Proyecto $proyecto, int $partida)
    {
        $datos = $this->control($request, $proyecto)->partida($partida);
        abort_unless($datos, 404);

        return response()->json($datos);
    }

    private function control(Request $request, Proyecto $proyecto): ControlGasto
    {
        abort_unless($proyecto->empresa_id === $this->empresa($request), 404);
        $control = ControlGasto::de($proyecto);
        abort_unless($control, 404, 'Ese proyecto todavía no tiene presupuesto.');

        return $control;
    }

    private function empresa(Request $request): int
    {
        $actor = $request->user();
        $puede = $actor instanceof User
            ? $actor->esGerente() && $actor->empresa_id !== null
            : $actor instanceof CuentaEmpleado && AprobacionPrecios::administradoresCorporativos($actor->empresa_id)->where('cuenta_empleado_id', $actor->id)->exists();
        abort_unless($puede, 403, 'Solo el gerente y el administrador corporativo ven el control del gasto.');

        return $actor->empresa_id;
    }
}
