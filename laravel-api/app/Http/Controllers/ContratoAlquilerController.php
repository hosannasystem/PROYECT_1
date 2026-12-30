<?php

namespace App\Http\Controllers;

use App\Models\Proyecto;
use App\Services\ContratosAlquiler;
use Illuminate\Http\Request;

/** «Contratos de alquiler» de equipos: los digitan el administrador corporativo y el gerente. */
class ContratoAlquilerController extends Controller
{
    public function opciones(Request $request)
    {
        $this->autorizar($request);

        return response()->json(['proyectos' => ContratosAlquiler::proyectos($request->user())->map->only(['id', 'codigo', 'nombre'])->values()]);
    }

    public function ver(Request $request, Proyecto $proyecto)
    {
        $this->autorizar($request, $proyecto);

        return response()->json(ContratosAlquiler::ver($proyecto));
    }

    public function guardar(Request $request, Proyecto $proyecto, ?int $contrato = null)
    {
        $this->autorizar($request, $proyecto);
        $c = ContratosAlquiler::guardar($request->user(), $proyecto, $contrato, $request->all());

        return response()->json(ContratosAlquiler::ver($proyecto) + ['guardado' => $c->id]);
    }

    public function quitar(Request $request, Proyecto $proyecto, int $contrato)
    {
        $this->autorizar($request, $proyecto);
        ContratosAlquiler::quitar($proyecto, $contrato, $request->query('version'));

        return response()->json(ContratosAlquiler::ver($proyecto));
    }

    private function autorizar(Request $request, ?Proyecto $proyecto = null): void
    {
        abort_unless(ContratosAlquiler::puede($request->user()), 403, 'Los contratos de alquiler los ven el administrador corporativo y el gerente.');
        abort_if($proyecto && $proyecto->empresa_id !== $request->user()->empresa_id, 404);
    }
}
