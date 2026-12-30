<?php

namespace App\Http\Controllers;

use App\Models\Empleado;
use App\Models\Planilla;
use App\Models\PlanillaMensual;
use App\Models\Proyecto;
use App\Services\PlanillaMensualExcel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Planilla mensual del régimen general: la sube el administrador corporativo; además de él, solo la ve el gerente. */
class PlanillaMensualController extends Controller
{
    public function show(Request $request, Proyecto $proyecto)
    {
        $this->revisarAcceso($request, $proyecto);

        return response()->json($this->datos($request, $proyecto));
    }

    /** Revisa el Excel o, con «guardar», lo guarda. */
    public function importar(Request $request, Proyecto $proyecto)
    {
        $quien = $this->administrador($request, $proyecto);
        $archivo = PlanillaController::archivo($request);
        $leido = PlanillaMensualExcel::revisar($archivo->getRealPath(), $proyecto);
        if (! $request->boolean('guardar')) {
            return response()->json($leido);
        }
        if ($leido['con_errores']) {
            return response()->json(['message' => PlanillaController::CON_ERRORES] + $leido, 422);
        }
        PlanillaMensual::guardar($quien, $proyecto, $leido, $archivo->getClientOriginalName());

        return response()->json($this->datos($request, $proyecto));
    }

    public function quitar(Request $request, Proyecto $proyecto, int $planilla)
    {
        $this->administrador($request, $proyecto);
        PlanillaMensual::where('proyecto_id', $proyecto->id)->findOrFail($planilla)->delete();

        return response()->json($this->datos($request, $proyecto));
    }

    private function revisarAcceso(Request $request, Proyecto $proyecto): void
    {
        abort_unless(PlanillaMensual::ve($request->user()) && Planilla::proyectos($request->user())->contains('id', $proyecto->id), 403, 'Solo el administrador corporativo y el gerente ven la planilla del régimen general.');
    }

    private function administrador(Request $request, Proyecto $proyecto): Empleado
    {
        $this->revisarAcceso($request, $proyecto);
        $quien = Planilla::sube($request->user());
        abort_unless($quien, 403, 'La planilla la sube solo el administrador corporativo.');

        return $quien;
    }

    private function datos(Request $request, Proyecto $proyecto): array
    {
        $planillas = PlanillaMensual::where('proyecto_id', $proyecto->id)->orderBy('mes')->get();
        $orden = $planillas->pluck('id')->flip();
        $filas = DB::table('planilla_mensual_personas')->whereIn('planilla_mensual_id', $orden->keys())->get()->sortBy(fn ($x) => $orden[$x->planilla_mensual_id])->groupBy('dni');

        return [
            'proyecto' => $proyecto->only(['id', 'codigo', 'nombre']),
            'planillas' => $planillas->map(fn (PlanillaMensual $p) => $p->only(['id', 'nomina', 'total', 'archivo', 'subido_nombre']) + [
                'mes' => $p->mes->format('Y-m'), 'subido_en' => $p->created_at->toIso8601String()])->all(),
            // Una por persona; sus datos, los del último mes. El cargo puede cambiar de un mes a otro.
            'personas' => $filas->map(fn ($g, $dni) => ['dni' => (string) $dni, 'nombre' => $g->last()->nombre, 'ingreso' => $g->last()->ingreso,
                'pagos' => $g->map(fn ($x) => ['planilla_id' => $x->planilla_mensual_id, 'cargo' => $x->cargo, 'monto' => $x->monto])->values()])->sortBy('nombre')->values(),
            'puede_subir' => Planilla::sube($request->user()) !== null,
        ];
    }
}
