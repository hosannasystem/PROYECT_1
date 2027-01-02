<?php

namespace App\Http\Controllers;

use App\Models\CuentaEmpleado;
use App\Models\Presupuesto;
use App\Models\Proyecto;
use App\Models\User;
use App\Services\AprobacionPrecios;
use App\Services\ControlGasto;
use App\Services\ValorizacionesAlimentacion;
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

    /** Horas reales de la mano de obra y los equipos, y su costo (los presupuestos TYM tienen las suyas). */
    public function horas(Request $request, Proyecto $proyecto)
    {
        return response()->json($this->conApus($request, $proyecto)->horas());
    }

    /** A qué recurso va cada cargo o equipo y cuánto cuesta su hora: solo el administrador corporativo. */
    public function guardarHoras(Request $request, Proyecto $proyecto)
    {
        $control = $this->conApus($request, $proyecto);
        $datos = $request->validate([
            'filas' => ['required', 'array', 'max:500'],
            'filas.*.tipo' => ['required', 'in:hh,hm'],
            'filas.*.clave' => ['required', 'string', 'max:220'],
            'filas.*.recurso_clave' => ['nullable', 'string', 'max:345'],
            'filas.*.no_cuenta' => ['nullable', 'boolean'],
            'filas.*.costo' => ['nullable', 'numeric', 'decimal:0,4', 'gt:0', 'max:999999'],
        ], ['filas.required' => 'Elige al menos un cargo o equipo.', 'filas.max' => 'Guarda como máximo 500 a la vez.',
            'filas.*.costo.*' => 'El costo por hora debe ser un número mayor que 0, con hasta 4 decimales.']);
        $actor = $request->user();
        $quien = $actor instanceof CuentaEmpleado ? AprobacionPrecios::administradoresCorporativos($actor->empresa_id)->firstWhere('cuenta_empleado_id', $actor->id) : null;
        abort_unless($quien, 403, 'El costo por hora lo cambia el administrador corporativo.');
        $control->guardarHoras($quien, $datos['filas']);

        return response()->json($control->horas());
    }

    /** A qué gasto general va la alimentación o el hospedaje: lo elige el administrador corporativo. */
    public function guardarServicio(Request $request, Proyecto $proyecto, string $servicio)
    {
        $control = $this->control($request, $proyecto);
        $gasto = $request->validate(['gasto_id' => ['required', 'integer']], ['gasto_id.*' => 'Elige un gasto general de la lista.'])['gasto_id'];
        $control->elegirServicio($servicio, (int) $gasto, ValorizacionesAlimentacion::nombre($request->user()));

        return response()->json(['message' => 'Guardado: '.($servicio === 'hospedaje' ? 'el hospedaje' : 'la alimentación').' va a ese gasto general.']);
    }

    private function conApus(Request $request, Proyecto $proyecto): ControlGasto
    {
        $control = $this->control($request, $proyecto);
        abort_if($control->esTym(), 422, 'Las horas de un presupuesto TYM se ven en sus filas HH y HM.');

        return $control;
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
