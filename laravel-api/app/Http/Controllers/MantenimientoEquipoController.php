<?php

namespace App\Http\Controllers;

use App\Models\Equipo;
use App\Models\EquipoReporte;
use App\Models\Proyecto;
use App\Services\AccesoEquipos;
use App\Services\MantenimientosEquipos;
use App\Services\ReportesEquipos;
use Illuminate\Http\Request;

/** «Mantenimiento de equipos» de la obra: cronogramas y reportes en trabajo. Los ve el personal de equipos; digita el asistente (o el jefe). */
class MantenimientoEquipoController extends Controller
{
    public function ver(Request $request, Proyecto $proyecto)
    {
        $this->revisar($request, $proyecto);

        return $this->respuesta($request, $proyecto);
    }

    public function guardar(Request $request, Equipo $equipo)
    {
        $this->revisar($request, $equipo->proyecto, true);
        MantenimientosEquipos::guardar($request->user(), $equipo, $request->input('actividades'), $request->input('version'));

        return $this->respuesta($request, $equipo->proyecto, 'Guardado. El operador lo verá cuando pulses «Enviar».');
    }

    public function enviar(Request $request, Equipo $equipo)
    {
        $this->revisar($request, $equipo->proyecto, true);
        MantenimientosEquipos::enviar($request->user(), $equipo, $request->input('version'));

        return $this->respuesta($request, $equipo->proyecto, 'Enviado: el operador o conductor ya lo ve.');
    }

    public function atender(Request $request, EquipoReporte $reporte)
    {
        $this->revisar($request, $reporte->proyecto, true);
        ReportesEquipos::atender($request->user(), $reporte, $request->input('respuesta'), $request->input('version'));

        return $this->respuesta($request, $reporte->proyecto, 'Reporte atendido.');
    }

    private function revisar(Request $request, Proyecto $proyecto, bool $digita = false): void
    {
        abort_unless($proyecto->empresa_id === $request->user()->empresa_id, 404);
        abort_unless(AccesoEquipos::proyectos($request->user())->contains('id', $proyecto->id), 403, 'No tienes acceso a los equipos de ese proyecto.');
        abort_if($digita && ! AccesoEquipos::digita($request->user(), $proyecto), 403, 'Los mantenimientos los digita el asistente del jefe de equipos (o el jefe, si no hay asistente).');
    }

    private function respuesta(Request $request, Proyecto $proyecto, ?string $mensaje = null)
    {
        return response()->json(($mensaje ? ['message' => $mensaje] : []) + MantenimientosEquipos::ver($request->user(), $proyecto));
    }
}
