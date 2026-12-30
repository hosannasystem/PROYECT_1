<?php

namespace App\Http\Controllers;

use App\Models\ControlActividad;
use App\Models\Equipo;
use App\Models\Proyecto;
use App\Services\ActividadesControl;
use App\Services\ActividadesEquipos;
use App\Services\HorasActividades;
use App\Services\MasterEquipos;
use App\Services\OperadoresEquipos;
use Illuminate\Http\Request;

/**
 * «Actividades de control» y «Tiempos no productivos»: los digita Control de
 * proyecto, que también asigna las actividades a los equipos. Producción marca
 * si están realizadas. El personal de equipos solo mira.
 */
class ActividadControlController extends Controller
{
    public function opciones(Request $request)
    {
        $proyectos = ActividadesControl::proyectos($request->user());
        abort_if($proyectos->isEmpty(), 403, 'No tienes acceso a las actividades de control de ningún proyecto.');

        return response()->json(['proyectos' => $proyectos->map(fn (Proyecto $p) => ['id' => $p->id, 'codigo' => $p->codigo, 'nombre' => $p->nombre])->values()]);
    }

    public function ver(Request $request, Proyecto $proyecto)
    {
        $this->revisarQueVe($request, $proyecto);

        return $this->respuesta($request, $proyecto);
    }

    /** Horas asignadas y trabajadas por los equipos en cada actividad, con sus partes. */
    public function trabajadas(Request $request, Proyecto $proyecto)
    {
        $this->revisarQueVe($request, $proyecto);

        return response()->json(['horas' => (object) HorasActividades::ver($proyecto)]);
    }

    public function tiempos(Request $request, Proyecto $proyecto)
    {
        $this->revisarQueVe($request, $proyecto);

        return $this->respuestaTiempos($request, $proyecto);
    }

    public function guardarTiempos(Request $request, Proyecto $proyecto)
    {
        $this->revisar($request, $proyecto);
        MasterEquipos::guardarTiempos($request->user(), $proyecto, $request->input('filas'), $request->input('quitar'));

        return $this->respuestaTiempos($request, $proyecto, 'Tiempos no productivos guardados.');
    }

    public function guardar(Request $request, Proyecto $proyecto)
    {
        $this->revisar($request, $proyecto);
        ActividadesControl::guardar($request->user(), $proyecto, $request->input('grupos'), $request->input('quitar_grupos'), $request->input('quitar_actividades'));

        return $this->respuesta($request, $proyecto, 'Actividades de control guardadas.');
    }

    /** Partidas del presupuesto, para «Agregar desde presupuesto». */
    public function presupuesto(Request $request, Proyecto $proyecto)
    {
        $this->revisar($request, $proyecto);

        return response()->json(['partidas' => ActividadesControl::delPresupuesto($proyecto)]);
    }

    public function terminar(Request $request, Proyecto $proyecto, ControlActividad $actividad)
    {
        $this->revisar($request, $proyecto, $actividad);
        ActividadesControl::terminar($request->user(), $actividad, $request->input('fecha'));

        return $this->respuesta($request, $proyecto, "«{$actividad->codigo}»: su último día es el ".$actividad->periodos()->get()->last()->hasta->format('d/m/Y').'.');
    }

    public function reactivar(Request $request, Proyecto $proyecto, ControlActividad $actividad)
    {
        $this->revisar($request, $proyecto, $actividad);
        ActividadesControl::reactivar($request->user(), $actividad, $request->input('fecha'), $request->input('hasta'));

        return $this->respuesta($request, $proyecto, "«{$actividad->codigo}» activa otra vez.");
    }

    /** Equipos del proyecto con las actividades que tiene cada uno. */
    public function equipos(Request $request, Proyecto $proyecto)
    {
        $this->revisarQueVe($request, $proyecto);

        return $this->respuestaEquipos($request, $proyecto);
    }

    public function asignar(Request $request, Proyecto $proyecto, Equipo $equipo)
    {
        $this->revisar($request, $proyecto);
        abort_unless($equipo->proyecto_id === $proyecto->id, 404);
        ActividadesEquipos::asignar($request->user(), $equipo, $request->input('agregar'), $request->input('quitar'), $request->input('horas'));

        return $this->respuestaEquipos($request, $proyecto, "Actividades de «{$equipo->codigo}» guardadas.");
    }

    /** Producción (o el jefe de equipos o su asistente): horas por día de cada operador. */
    public function horas(Request $request, Proyecto $proyecto, Equipo $equipo)
    {
        $this->revisarQueVe($request, $proyecto);
        abort_unless(OperadoresEquipos::asigna($request->user(), $proyecto), 403, 'Estas horas las pone Producción, el jefe de equipos o su asistente.');
        abort_unless($equipo->proyecto_id === $proyecto->id, 404);
        OperadoresEquipos::ponerHoras($request->user(), $equipo, $request->input('filas'));

        return $this->respuestaEquipos($request, $proyecto, "Horas de «{$equipo->codigo}» guardadas.");
    }

    /** Producción: realizado o falta. */
    public function marcar(Request $request, Proyecto $proyecto, ControlActividad $actividad)
    {
        $this->revisarQueVe($request, $proyecto);
        abort_unless(ActividadesEquipos::proyectosQueMarca($request->user())->contains('id', $proyecto->id), 403, 'Solo Producción marca si una actividad está realizada o falta.');
        abort_unless($actividad->proyecto_id === $proyecto->id, 404);
        ActividadesEquipos::marcar($request->user(), $actividad, $request->input('marca'));

        return $this->respuesta($request, $proyecto, "«{$actividad->codigo}»: ".ActividadesEquipos::MARCAS[$request->input('marca')].'.');
    }

    private function revisarQueVe(Request $request, Proyecto $proyecto): void
    {
        abort_unless($proyecto->empresa_id === $request->user()->empresa_id, 404);
        abort_unless(ActividadesControl::proyectos($request->user())->contains('id', $proyecto->id), 403, 'No tienes acceso a las actividades de control de ese proyecto.');
    }

    private function revisar(Request $request, Proyecto $proyecto, ?ControlActividad $actividad = null): void
    {
        abort_unless($proyecto->empresa_id === $request->user()->empresa_id, 404);
        abort_unless(ActividadesControl::proyectosQueEdita($request->user())->contains('id', $proyecto->id), 403, 'Solo Control de proyecto cambia las actividades de control y los tiempos no productivos.');
        abort_if($actividad && $actividad->proyecto_id !== $proyecto->id, 404);
    }

    private function respuestaEquipos(Request $request, Proyecto $proyecto, ?string $mensaje = null)
    {
        return response()->json(($mensaje ? ['message' => $mensaje] : [])
            + ['puede_editar' => ActividadesControl::proyectosQueEdita($request->user())->contains('id', $proyecto->id)]
            + ['puede_horas' => OperadoresEquipos::asigna($request->user(), $proyecto)]
            + ActividadesEquipos::ver($proyecto));
    }

    private function respuestaTiempos(Request $request, Proyecto $proyecto, ?string $mensaje = null)
    {
        return response()->json(($mensaje ? ['message' => $mensaje] : []) + [
            'puede_editar' => ActividadesControl::proyectosQueEdita($request->user())->contains('id', $proyecto->id),
            'tiempos' => MasterEquipos::tiempos($proyecto),
        ]);
    }

    private function respuesta(Request $request, Proyecto $proyecto, ?string $mensaje = null)
    {
        return response()->json(($mensaje ? ['message' => $mensaje] : [])
            + ['puede_editar' => ActividadesControl::proyectosQueEdita($request->user())->contains('id', $proyecto->id)]
            + ['puede_marcar' => ActividadesEquipos::proyectosQueMarca($request->user())->contains('id', $proyecto->id)]
            + ActividadesControl::ver($proyecto));
    }
}
