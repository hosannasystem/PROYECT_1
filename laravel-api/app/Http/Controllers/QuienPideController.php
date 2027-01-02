<?php

namespace App\Http\Controllers;

use App\Models\CuentaEmpleado;
use App\Models\Presupuesto;
use App\Models\Proyecto;
use App\Models\User;
use App\Services\AprobacionPrecios;
use App\Services\QuienPide;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** «Quién puede pedir»: el gerente lo configura por obra; el administrador corporativo lo ve. */
class QuienPideController extends Controller
{
    /** Las obras y adicionales con presupuesto. */
    public function opciones(Request $request): JsonResponse
    {
        $empresa = $this->empresa($request);
        $proyectos = Proyecto::where('empresa_id', $empresa)->whereIn('id', Presupuesto::where('empresa_id', $empresa)->select('proyecto_id'))
            ->orderByRaw('COALESCE(proyecto_padre_id, id)')->orderByRaw('proyecto_padre_id IS NOT NULL')->orderBy('codigo')->get();
        $codigos = Proyecto::whereIn('id', $proyectos->pluck('proyecto_padre_id')->filter())->pluck('codigo', 'id');

        return response()->json(['proyectos' => $proyectos->map(fn (Proyecto $p) => PresupuestoController::proyecto($p, $codigos[$p->proyecto_padre_id] ?? null))]);
    }

    public function show(Request $request, int $proyecto): JsonResponse
    {
        return response()->json(QuienPide::cuadro($this->presupuesto($request, $proyecto)));
    }

    public function guardar(Request $request, int $proyecto): JsonResponse
    {
        $p = $this->presupuesto($request, $proyecto);
        $d = $request->validate([
            'clase' => ['required', Rule::in([QuienPide::PARTIDA, QuienPide::GASTO])], 'id' => ['required', 'integer'],
            'pide' => ['required', Rule::in(array_keys(QuienPide::OPCIONES))], 'areas' => ['nullable', 'array', 'max:20'], 'areas.*' => ['integer'],
        ], ['pide.*' => 'Elige una opción de la lista.', 'areas.*' => 'Elige las áreas de la lista.']);
        QuienPide::guardar($p, $d['clase'], (int) $d['id'], $d['pide'], $d['areas'] ?? [], $request->user()->name);

        return response()->json(['message' => 'Guardado.'] + QuienPide::cuadro($p));
    }

    private function presupuesto(Request $request, int $proyecto): Presupuesto
    {
        return Presupuesto::where('empresa_id', $this->empresa($request))->where('proyecto_id', $proyecto)->firstOrFail();
    }

    private function empresa(Request $request): int
    {
        $u = $request->user();
        abort_unless($u->empresa_id !== null && ($u instanceof User ? $u->esGerente() : $u instanceof CuentaEmpleado && AprobacionPrecios::administradoresCorporativos($u->empresa_id)->where('cuenta_empleado_id', $u->id)->exists()), 403, 'Esto lo ven el gerente y el administrador corporativo.');

        return $u->empresa_id;
    }
}
