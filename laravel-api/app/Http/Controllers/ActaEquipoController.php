<?php

namespace App\Http\Controllers;

use App\Models\Equipo;
use App\Models\EquipoActa;
use App\Models\Proyecto;
use App\Services\AccesoActas;
use App\Services\ActaEquipoDocumento;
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
        $acta = ActasEquipos::guardar($request->user(), $acta, $request->only(['fecha', 'contenido', 'observaciones', 'fotos', 'version']));

        return response()->json(['message' => 'Acta guardada.'] + ActasEquipos::acta($request->user(), $acta));
    }

    public function borrar(Request $request, EquipoActa $acta)
    {
        $this->revisar($request, $acta->proyecto, true);
        ActasEquipos::borrar($acta, $request->input('version'));

        return response()->json(['message' => 'Acta eliminada.']);
    }

    /** Las fotos llegan en el formulario, viajan en el correo y no se guardan. */
    public function enviar(Request $request, EquipoActa $acta)
    {
        $this->revisar($request, $acta->proyecto, true);
        set_time_limit(120);
        $acta = ActasEquipos::enviar($request->user(), $acta, $request->file('fotos'), $request->input('version'));

        return response()->json(['message' => "Acta enviada a {$acta->enviado_correo}. Ahora la aprueba el jefe de equipos."] + ActasEquipos::acta($request->user(), $acta));
    }

    public function aprobar(Request $request, EquipoActa $acta)
    {
        $this->revisarJefe($request, $acta);
        $acta = ActasEquipos::aprobar($request->user(), $acta, $request->input('version'));

        return response()->json(['message' => 'Acta aprobada.'] + ActasEquipos::acta($request->user(), $acta));
    }

    public function devolver(Request $request, EquipoActa $acta)
    {
        $this->revisarJefe($request, $acta);
        $acta = ActasEquipos::devolver($request->user(), $acta, $request->input('motivo'), $request->input('version'));

        return response()->json(['message' => 'Acta devuelta para corregir.'] + ActasEquipos::acta($request->user(), $acta));
    }

    public function pdf(Request $request, EquipoActa $acta, ActaEquipoDocumento $documento)
    {
        $this->revisar($request, $acta->proyecto);
        $pdf = $documento->pdf($acta);

        return response($pdf['contenido'], 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.$pdf['nombre'].'"', 'Cache-Control' => 'no-store, private, max-age=0']);
    }

    public function excel(Request $request, EquipoActa $acta, ActaEquipoDocumento $documento)
    {
        $this->revisar($request, $acta->proyecto);

        return $documento->excel($acta);
    }

    private function revisarJefe(Request $request, EquipoActa $acta): void
    {
        $this->revisar($request, $acta->proyecto);
        abort_unless(AccesoActas::aprueba($request->user(), $acta->proyecto), 403, 'Las actas las aprueba el jefe de equipos.');
    }

    private function revisar(Request $request, Proyecto $proyecto, bool $digita = false): void
    {
        abort_unless($proyecto->empresa_id === $request->user()->empresa_id, 404);
        abort_unless(AccesoActas::proyectos($request->user())->contains('id', $proyecto->id), 403, 'No tienes acceso a las actas de ese proyecto.');
        abort_if($digita && ! AccesoActas::llena($request->user(), $proyecto), 403, 'Las actas las llena el asistente del jefe de equipos (o el jefe, si no hay asistente).');
    }
}
