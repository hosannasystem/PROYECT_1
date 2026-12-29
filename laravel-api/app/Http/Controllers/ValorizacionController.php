<?php

namespace App\Http\Controllers;

use App\Models\Cronograma;
use App\Models\CuentaEmpleado;
use App\Models\Presupuesto;
use App\Models\Proyecto;
use App\Models\Valorizacion;
use App\Services\ResumenMetrados;
use Illuminate\Http\Request;

/**
 * «Resumen de metrados»: Control de proyecto abre cada valorización con sus
 * fechas y el cuadro se llena con los reportes diarios aprobados. Lo ven los
 * mismos que ven el presupuesto.
 */
class ValorizacionController extends Controller
{
    public function show(Request $request, Proyecto $proyecto)
    {
        PresupuestoController::revisarAcceso($request, $proyecto);

        return response()->json($this->datos($request, $proyecto));
    }

    public function guardar(Request $request, Proyecto $proyecto, ?int $valorizacion = null)
    {
        $editor = PresupuestoController::editor($request, $proyecto);
        $x = $request->validate([
            'desde' => ['required', 'date_format:Y-m-d'],
            'hasta' => ['required', 'date_format:Y-m-d'],
            'dia_corte' => ['nullable', 'integer', 'between:1,30'],
        ], [
            'desde.*' => 'Elige la fecha de inicio.',
            'hasta.*' => 'Elige la fecha de cierre.',
            'dia_corte.*' => 'El día de corte va del 1 al 30.',
        ]);
        Cronograma::presupuesto($proyecto);
        Valorizacion::guardar($editor, $proyecto, ['desde' => $x['desde'], 'hasta' => $x['hasta'], 'dia_corte' => isset($x['dia_corte']) ? (int) $x['dia_corte'] : null], $valorizacion);

        return response()->json($this->datos($request, $proyecto));
    }

    public function quitar(Request $request, Proyecto $proyecto, int $valorizacion)
    {
        PresupuestoController::editor($request, $proyecto);
        Valorizacion::quitar($proyecto, $valorizacion);

        return response()->json($this->datos($request, $proyecto));
    }

    private function datos(Request $request, Proyecto $proyecto): array
    {
        $presupuesto = Presupuesto::where('proyecto_id', $proyecto->id)->first();
        $conforme = (bool) $presupuesto?->esConforme();
        $todas = Valorizacion::where('proyecto_id', $proyecto->id)->orderBy('numero')->get();
        $reportes = ResumenMetrados::reportes($proyecto, $todas);

        return [
            'proyecto' => PresupuestoController::proyecto($proyecto, $proyecto->proyecto_padre_id ? Proyecto::whereKey($proyecto->proyecto_padre_id)->value('codigo') : null),
            'presupuesto_conforme' => $conforme,
            'valorizaciones' => $todas->map(fn (Valorizacion $v) => ['id' => $v->id, 'numero' => $v->numero, 'desde' => $v->desde->toDateString(), 'hasta' => $v->hasta->toDateString(),
                'dia_corte' => $v->dia_corte, 'creado_nombre' => $v->creado_nombre] + $reportes['por_numero'][$v->numero])->all(),
            // Los reportes aprobados que no entran en ninguna.
            'antes' => $reportes['antes'], 'despues' => $reportes['despues'],
            // Para proponer dónde empieza la primera.
            'inicio' => Cronograma::vigente($proyecto)?->periodos->first()?->desde->toDateString() ?? ($proyecto->fecha_inicio ? substr((string) $proyecto->fecha_inicio, 0, 10) : null),
            'filas' => $conforme || $todas->isNotEmpty() ? ResumenMetrados::filas($proyecto, $presupuesto, $todas) : [],
            'puede_editar' => $conforme && $request->user() instanceof CuentaEmpleado && Presupuesto::editor($request->user(), $proyecto) !== null,
        ];
    }
}
