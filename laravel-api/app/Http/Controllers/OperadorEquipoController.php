<?php

namespace App\Http\Controllers;

use App\Models\Equipo;
use App\Models\EquipoAsignacion;
use App\Models\EquipoRecepcion;
use App\Models\Proyecto;
use App\Services\OperadoresEquipos;
use Illuminate\Http\Request;

/** «Operadores de equipos» (jefe de equipos, asistente, Producción; el controlador mira). Reglas en OperadoresEquipos. */
class OperadorEquipoController extends Controller
{
    public function opciones(Request $request)
    {
        $proyectos = OperadoresEquipos::proyectos($request->user());
        abort_if($proyectos->isEmpty(), 403, 'No tienes acceso a los operadores de equipos de ningún proyecto.');

        return response()->json(['proyectos' => $proyectos->map(fn (Proyecto $p) => ['id' => $p->id, 'codigo' => $p->codigo, 'nombre' => $p->nombre])->values()]);
    }

    public function ver(Request $request, Proyecto $proyecto)
    {
        $this->revisar($request, $proyecto);

        return $this->respuesta($request, $proyecto);
    }

    public function historial(Request $request, Equipo $equipo)
    {
        $this->revisar($request, $equipo->proyecto);

        return response()->json(OperadoresEquipos::historial($equipo));
    }

    public function asignar(Request $request, Equipo $equipo)
    {
        $this->revisar($request, $equipo->proyecto, 'asigna');
        $a = OperadoresEquipos::asignar($request->user(), $equipo, $request->only(['trabajador_id', 'turno', 'desde', 'actividades', 'horas']));

        return $this->respuesta($request, $equipo->proyecto, "{$equipo->codigo}: ahora lo maneja {$a->nombre_completo}.");
    }

    public function frente(Request $request, EquipoAsignacion $asignacion)
    {
        $proyecto = $asignacion->equipo->proyecto;
        $this->revisar($request, $proyecto, 'asigna');
        OperadoresEquipos::cambiarFrente($request->user(), $asignacion, $request->only(['actividades', 'horas', 'desde']));

        return $this->respuesta($request, $proyecto, "Frente de trabajo de {$asignacion->nombre_completo} guardado.");
    }

    public function terminar(Request $request, EquipoAsignacion $asignacion)
    {
        $proyecto = $asignacion->equipo->proyecto;
        $this->revisar($request, $proyecto, 'asigna');
        OperadoresEquipos::terminar($request->user(), $asignacion, $request->input('hasta'));

        return $this->respuesta($request, $proyecto, 'Asignación terminada.');
    }

    /** El jefe (o su asistente) anota la entrega por el operador. */
    public function entregar(Request $request, EquipoRecepcion $recepcion)
    {
        $proyecto = $recepcion->equipo->proyecto;
        $this->revisar($request, $proyecto, 'confirma');
        OperadoresEquipos::entregar($request->user(), $recepcion, $request->only(['fecha', 'motivo', 'items']));

        return $this->respuesta($request, $proyecto, 'Entrega anotada y confirmada.');
    }

    public function confirmar(Request $request, EquipoRecepcion $recepcion)
    {
        $proyecto = $recepcion->equipo->proyecto;
        $this->revisar($request, $proyecto, 'confirma');
        OperadoresEquipos::confirmar($request->user(), $recepcion);

        return $this->respuesta($request, $proyecto, 'Entrega confirmada.');
    }

    private function revisar(Request $request, Proyecto $proyecto, ?string $para = null): void
    {
        $cuenta = $request->user();
        abort_unless($proyecto->empresa_id === $cuenta->empresa_id, 404);
        abort_unless(OperadoresEquipos::proyectos($cuenta)->contains('id', $proyecto->id), 403, 'No tienes acceso a los operadores de equipos de ese proyecto.');
        abort_if($para === 'asigna' && ! OperadoresEquipos::asigna($cuenta, $proyecto), 403, 'Los operadores los asigna el jefe de equipos, su asistente o Producción.');
        abort_if($para === 'confirma' && ! OperadoresEquipos::confirma($cuenta, $proyecto), 403, 'Las entregas las confirma el jefe de equipos o su asistente.');
    }

    private function respuesta(Request $request, Proyecto $proyecto, ?string $mensaje = null)
    {
        return response()->json(($mensaje ? ['message' => $mensaje] : []) + OperadoresEquipos::ver($request->user(), $proyecto));
    }
}
