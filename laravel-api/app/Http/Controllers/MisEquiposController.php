<?php

namespace App\Http\Controllers;

use App\Models\EquipoAsignacion;
use App\Models\EquipoRecepcion;
use App\Services\OperadoresEquipos;
use Illuminate\Http\Request;

/** «Mis equipos» del operador o conductor: recibe y entrega los suyos. Reglas en OperadoresEquipos. */
class MisEquiposController extends Controller
{
    public function index(Request $request)
    {
        return response()->json(OperadoresEquipos::misEquipos($request->user()));
    }

    public function recibir(Request $request, EquipoAsignacion $asignacion)
    {
        $this->suya($request, $asignacion->id);
        OperadoresEquipos::recibir($request->user(), $asignacion, $request->only(['fecha', 'items']));

        return response()->json(['message' => 'Listo: el equipo está a tu cargo.'] + OperadoresEquipos::misEquipos($request->user()));
    }

    public function entregar(Request $request, EquipoRecepcion $recepcion)
    {
        $this->suya($request, $recepcion->equipo_asignacion_id);
        OperadoresEquipos::entregar($request->user(), $recepcion, $request->only(['fecha', 'motivo', 'items']));

        return response()->json(['message' => 'Entrega anotada. Falta que la confirmen.'] + OperadoresEquipos::misEquipos($request->user()));
    }

    /** Lo de otro trabajador se trata como inexistente. */
    private function suya(Request $request, int $asignacionId): void
    {
        abort_unless(EquipoAsignacion::deCuenta($request->user())->whereKey($asignacionId)->exists(), 404);
    }
}
