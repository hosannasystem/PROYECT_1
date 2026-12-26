<?php

namespace App\Http\Controllers;

use App\Models\ControlActividad;
use App\Models\Proyecto;
use App\Services\ActividadesControl;
use App\Services\MasterEquipos;
use Illuminate\Http\Request;

/**
 * «Actividades de control» y «Tiempos no productivos»: los digita Control de
 * proyecto; el personal de equipos solo los ve.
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
            + ActividadesControl::ver($proyecto));
    }
}
