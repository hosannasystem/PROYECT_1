<?php

namespace App\Http\Controllers;

use App\Models\CuentaTrabajador;
use App\Models\EquipoAsignacion;
use App\Models\EquipoParada;
use App\Services\ParadasEquipos;
use App\Services\PartesEquipos;
use Illuminate\Http\Request;

/** «Paradas de equipo» del operador o conductor. Reglas en ParadasEquipos. */
class MisParadasController extends Controller
{
    public function index(Request $request)
    {
        return response()->json(ParadasEquipos::ver($request->user()));
    }

    public function ver(Request $request, EquipoParada $parada)
    {
        $this->suya($request->user(), $parada);

        return response()->json(['parada' => $parada->hoja()]);
    }

    public function empezar(Request $request)
    {
        $id = $request->input('asignacion_id');
        $a = is_numeric($id) ? EquipoAsignacion::deCuenta($request->user())->find((int) $id) : null;
        abort_unless((bool) $a, 404);
        $parada = ParadasEquipos::empezar($a, $request->only(ParadasEquipos::CAMPOS));

        return $this->hoja($parada, "Parada n.º {$parada->numero} registrada".($parada->fin ? '.' : ': el equipo figura parado.'), 201);
    }

    public function guardar(Request $request, EquipoParada $parada)
    {
        $this->suya($request->user(), $parada);
        $antes = $parada->realizado_en !== null;
        $parada = ParadasEquipos::guardar($parada, $request->only(ParadasEquipos::CAMPOS));

        return $this->hoja($parada, $parada->realizado_en ? ($antes ? 'Hoja corregida.' : 'Hoja de parada realizada.') : 'Guardado. Termínala cuando el equipo vuelva.');
    }

    /** Acepta la que llenó el controlador. */
    public function aceptar(Request $request, EquipoParada $parada)
    {
        $this->suya($request->user(), $parada);

        return $this->hoja(PartesEquipos::aceptar($parada, $request->input('version')), 'Hoja de parada aceptada.');
    }

    public function borrar(Request $request, EquipoParada $parada)
    {
        $this->suya($request->user(), $parada);
        ParadasEquipos::borrar($parada);

        return response()->json(['message' => 'Hoja borrada: el equipo ya no figura parado.']);
    }

    private function hoja(EquipoParada $parada, string $mensaje, int $codigo = 200)
    {
        return response()->json(['message' => $mensaje, 'parada' => $parada->fresh()->hoja()], $codigo);
    }

    /** La de otro operador se trata como inexistente. */
    private function suya(CuentaTrabajador $cuenta, EquipoParada $parada): void
    {
        abort_unless(EquipoParada::deCuenta($cuenta)->whereKey($parada->id)->exists(), 404);
    }
}
