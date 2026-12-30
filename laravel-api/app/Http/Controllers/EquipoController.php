<?php

namespace App\Http\Controllers;

use App\Models\Equipo;
use App\Models\EquipoDato;
use App\Models\Proyecto;
use App\Services\AccesoEquipos;
use App\Services\ConsultaEquiposDocumento;
use App\Services\MasterEquipos;
use Illuminate\Http\Request;

/**
 * «Equipos» del proyecto: datos de equipos, máster, accesorios y tiempos no productivos. Los ven el
 * jefe de equipos, su asistente y el controlador; los digita el asistente
 * (o el jefe, si el proyecto no tiene asistente). Los tiempos aquí solo se
 * ven: los digita Control de proyecto (ActividadControlController).
 */
class EquipoController extends Controller
{
    public function opciones(Request $request)
    {
        $proyectos = AccesoEquipos::proyectos($request->user());
        abort_if($proyectos->isEmpty(), 403, 'No tienes acceso a los equipos de ningún proyecto.');

        return response()->json([
            'proyectos' => $proyectos->map(fn (Proyecto $p) => ['id' => $p->id, 'codigo' => $p->codigo, 'nombre' => $p->nombre])->values(),
            'condiciones' => collect(EquipoDato::CONDICIONES)->map(fn ($c, $v) => ['valor' => $v, 'texto' => $c[0], 'codigo' => $c[1]])->values(),
            'tipos' => collect(Equipo::TIPOS)->map(fn ($t, $v) => ['valor' => $v, 'texto' => $t])->values(),
        ]);
    }

    public function ver(Request $request, Proyecto $proyecto)
    {
        $this->revisar($request, $proyecto);

        return $this->respuesta($request, $proyecto);
    }

    public function excel(Request $request, Proyecto $proyecto, ConsultaEquiposDocumento $documento)
    {
        $this->revisar($request, $proyecto);

        return $documento->excel($proyecto, "master-{$proyecto->codigo}", MasterEquipos::paraExcel($proyecto));
    }

    public function guardarDatos(Request $request, Proyecto $proyecto)
    {
        $this->revisar($request, $proyecto, true);
        MasterEquipos::guardarDatos($request->user(), $proyecto, $request->input('filas'), $request->input('quitar'));

        return $this->respuesta($request, $proyecto, 'Datos de equipos guardados.');
    }

    public function guardarMaster(Request $request, Proyecto $proyecto)
    {
        $this->revisar($request, $proyecto, true);
        MasterEquipos::guardarEquipos($request->user(), $proyecto, $request->input('filas'), $request->input('quitar'));

        return $this->respuesta($request, $proyecto, 'Máster de equipos guardado.');
    }

    public function guardarAccesorios(Request $request, Proyecto $proyecto, Equipo $equipo)
    {
        $this->revisar($request, $proyecto, true);
        abort_unless($equipo->proyecto_id === $proyecto->id, 404);
        MasterEquipos::guardarAccesorios($request->user(), $equipo, $request->input('filas'), $request->input('quitar'));

        return $this->respuesta($request, $proyecto, 'Accesorios guardados.');
    }

    private function revisar(Request $request, Proyecto $proyecto, bool $digita = false): void
    {
        abort_unless($proyecto->empresa_id === $request->user()->empresa_id, 404);
        abort_unless(AccesoEquipos::proyectos($request->user())->contains('id', $proyecto->id), 403, 'No tienes acceso a los equipos de ese proyecto.');
        abort_if($digita && ! AccesoEquipos::digita($request->user(), $proyecto), 403, 'Los equipos los digita el asistente del jefe de equipos (o el jefe, si no hay asistente).');
    }

    private function respuesta(Request $request, Proyecto $proyecto, ?string $mensaje = null)
    {
        return response()->json(($mensaje ? ['message' => $mensaje] : []) + ['puede_editar' => $digita = AccesoEquipos::digita($request->user(), $proyecto), 'proveedores' => $digita ? MasterEquipos::proveedores($proyecto) : []] + MasterEquipos::ver($proyecto));
    }
}
