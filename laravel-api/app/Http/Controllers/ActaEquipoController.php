<?php

namespace App\Http\Controllers;

use App\Models\Equipo;
use App\Models\EquipoActa;
use App\Models\Proyecto;
use App\Services\AccesoActas;
use App\Services\ActasEquipos;
use Illuminate\Http\Request;

/** «Actas de inspección» de los equipos. Quién las ve: AccesoActas; las llena el asistente del jefe de equipos (o el jefe). */
class ActaEquipoController extends Controller
{
    public function opciones(Request $request)
    {
        $proyectos = AccesoActas::proyectos($request->user());
        abort_if($proyectos->isEmpty(), 403, 'No tienes acceso a las actas de ningún proyecto.');

        return response()->json(['proyectos' => $proyectos->map(fn (Proyecto $p) => ['id' => $p->id, 'codigo' => $p->codigo, 'nombre' => $p->nombre])->values()]);
    }

    public function lista(Request $request, Proyecto $proyecto)
    {
        $this->revisar($request, $proyecto);

        return response()->json(ActasEquipos::ver($request->user(), $proyecto));
    }

    public function guardarModelo(Request $request, Proyecto $proyecto, string $tipo)
    {
        abort_unless(isset(Equipo::TIPOS[$tipo]), 404);
        $this->revisar($request, $proyecto, true);
        ActasEquipos::guardarModelo($request->user(), $proyecto, $tipo, $request->input('contenido'), $request->input('version'));

        return response()->json(['message' => 'Lista modelo guardada. Las actas nuevas empezarán con estos ítems.'] + ActasEquipos::ver($request->user(), $proyecto));
    }

    public function crear(Request $request, Proyecto $proyecto)
    {
        $this->revisar($request, $proyecto, true);
        $acta = ActasEquipos::crear($request->user(), $proyecto, $request->input('equipo_id'), $request->input('clase'), $request->input('fecha'));

        return response()->json(['message' => "Acta de {$acta->clase} N.° {$acta->numero} creada."] + ActasEquipos::acta($request->user(), $acta), 201);
    }

    public function ver(Request $request, EquipoActa $acta)
    {
        $this->revisar($request, $acta->proyecto);

        return response()->json(ActasEquipos::acta($request->user(), $acta));
    }

    public function guardar(Request $request, EquipoActa $acta)
    {
        $this->revisar($request, $acta->proyecto, true);
        $acta = ActasEquipos::guardar($request->user(), $acta, $request->only(['fecha', 'contenido', 'observaciones', 'version']));

        return response()->json(['message' => 'Acta guardada.'] + ActasEquipos::acta($request->user(), $acta));
    }

    public function borrar(Request $request, EquipoActa $acta)
    {
        $this->revisar($request, $acta->proyecto, true);
        ActasEquipos::borrar($acta, $request->input('version'));

        return response()->json(['message' => 'Acta eliminada.']);
    }

    private function revisar(Request $request, Proyecto $proyecto, bool $digita = false): void
    {
        abort_unless($proyecto->empresa_id === $request->user()->empresa_id, 404);
        abort_unless(AccesoActas::proyectos($request->user())->contains('id', $proyecto->id), 403, 'No tienes acceso a las actas de ese proyecto.');
        abort_if($digita && ! AccesoActas::llena($request->user(), $proyecto), 403, 'Las actas las llena el asistente del jefe de equipos (o el jefe, si no hay asistente).');
    }
}
