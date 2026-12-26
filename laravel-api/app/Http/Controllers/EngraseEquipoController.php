<?php

namespace App\Http\Controllers;

use App\Models\EquipoEngrase;
use App\Models\Proyecto;
use App\Services\AccesoActas;
use App\Services\AccesoEquipos;
use App\Services\EngrasesEquipos;
use Illuminate\Http\Request;

/** «Puntos de engrase»: los digita el asistente del jefe de equipos (o el jefe) y los aprueba el jefe; el controlador mira. */
class EngraseEquipoController extends Controller
{
    public function ver(Request $request, Proyecto $proyecto)
    {
        $this->revisar($request, $proyecto);

        return $this->respuesta($request, $proyecto);
    }

    public function crear(Request $request, Proyecto $proyecto)
    {
        $this->revisar($request, $proyecto, true);
        $h = EngrasesEquipos::crear($request->user(), $proyecto, $request->input('equipo_id'), $request->input('fecha'), $request->input('items'));

        return $this->respuesta($request, $proyecto, 'Guardado. Falta que lo apruebe el jefe de equipos.', $h->id);
    }

    public function guardar(Request $request, EquipoEngrase $engrase)
    {
        $this->revisar($request, $engrase->proyecto, true);
        EngrasesEquipos::guardar($request->user(), $engrase, $request->input('fecha'), $request->input('items'), $request->input('version'));

        return $this->respuesta($request, $engrase->proyecto, 'Cambios guardados.', $engrase->id);
    }

    public function borrar(Request $request, EquipoEngrase $engrase)
    {
        $this->revisar($request, $engrase->proyecto, true);
        EngrasesEquipos::borrar($engrase, $request->input('version'));

        return $this->respuesta($request, $engrase->proyecto, 'Hoja eliminada.');
    }

    public function aprobar(Request $request, EquipoEngrase $engrase)
    {
        $this->revisar($request, $engrase->proyecto);
        abort_unless(AccesoActas::aprueba($request->user(), $engrase->proyecto), 403, 'Los puntos de engrase los aprueba el jefe de equipos.');
        EngrasesEquipos::aprobar($request->user(), $engrase, $request->input('version'));

        return $this->respuesta($request, $engrase->proyecto, 'Puntos de engrase aprobados.', $engrase->id);
    }

    public function guardarAvisos(Request $request, Proyecto $proyecto)
    {
        $this->revisar($request, $proyecto, true);
        EngrasesEquipos::guardarAvisos($proyecto, $request->input('filas'));

        return $this->respuesta($request, $proyecto, 'Avisos guardados.');
    }

    private function revisar(Request $request, Proyecto $proyecto, bool $cambia = false): void
    {
        abort_unless($proyecto->empresa_id === $request->user()->empresa_id, 404);
        abort_unless(AccesoEquipos::proyectos($request->user())->contains('id', $proyecto->id), 403, 'No tienes acceso a los equipos de ese proyecto.');
        abort_if($cambia && ! EngrasesEquipos::cambia($request->user(), $proyecto), 403, 'Los puntos de engrase los digita el asistente del jefe de equipos (o el jefe).');
    }

    private function respuesta(Request $request, Proyecto $proyecto, ?string $mensaje = null, ?int $id = null)
    {
        return response()->json(($mensaje ? ['message' => $mensaje, 'hoja_id' => $id] : []) + EngrasesEquipos::ver($request->user(), $proyecto));
    }
}
