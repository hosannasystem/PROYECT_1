<?php

namespace App\Http\Controllers;

use App\Models\EquipoAsignacion;
use App\Models\EquipoParte;
use App\Models\Proyecto;
use App\Services\AprobacionPartes;
use App\Services\ParteEquipoPdf;
use App\Services\PartesEquipos;
use Illuminate\Http\Request;

/** «Partes de equipos» del personal de la obra: ver, llenar por el operador, aprobar y devolver. Reglas en AprobacionPartes. */
class ParteEquipoController extends Controller
{
    public function opciones(Request $request)
    {
        $opciones = AprobacionPartes::opciones($request->user());
        abort_if($opciones['proyectos']->isEmpty(), 403, 'No tienes acceso a los partes de equipos de ningún proyecto.');

        return response()->json($opciones);
    }

    public function porAprobar(Request $request)
    {
        return response()->json(['partes' => AprobacionPartes::porAprobar($request->user())->map->resumen()]);
    }

    public function lista(Request $request, Proyecto $proyecto)
    {
        $this->revisar($request, $proyecto);

        return response()->json(['partes' => AprobacionPartes::lista($proyecto, $request->query('desde'), $request->query('hasta'))]);
    }

    public function porLlenar(Request $request, Proyecto $proyecto)
    {
        $this->revisar($request, $proyecto, true);

        return response()->json(['equipos' => AprobacionPartes::porLlenar($proyecto, $request->query('fecha'))]);
    }

    /** El controlador empieza el parte por el operador. */
    public function empezar(Request $request, Proyecto $proyecto)
    {
        $this->revisar($request, $proyecto, true);
        $id = $request->input('asignacion_id');
        $a = is_numeric($id) ? EquipoAsignacion::where('proyecto_id', $proyecto->id)->find((int) $id) : null;
        abort_unless((bool) $a, 404);
        $parte = PartesEquipos::empezar($a, $request->input('fecha'), $request->user());

        return $this->hoja($request, $parte, "Parte n.º {$parte->numero} empezado.", 201);
    }

    public function ver(Request $request, EquipoParte $parte)
    {
        $this->revisar($request, $parte->proyecto);

        return $this->hoja($request, $parte);
    }

    public function pdf(Request $request, EquipoParte $parte, ParteEquipoPdf $pdf)
    {
        $this->revisar($request, $parte->proyecto);

        return $pdf->descargar($parte);
    }

    public function guardar(Request $request, EquipoParte $parte)
    {
        $this->revisar($request, $parte->proyecto, true);
        $parte = PartesEquipos::guardar($parte, $request->only(PartesEquipos::CAMPOS), $request->user());

        return $this->hoja($request, $parte, $parte->digitado_en ? "Listo: falta que {$parte->operador} lo acepte." : 'Guardado.');
    }

    public function borrar(Request $request, EquipoParte $parte)
    {
        $this->revisar($request, $parte->proyecto, true);
        PartesEquipos::borrar($parte, $request->user());

        return response()->json(['message' => 'Parte borrado.']);
    }

    /** Acepta por un operador que ya no puede entrar. */
    public function aceptar(Request $request, EquipoParte $parte)
    {
        $this->revisar($request, $parte->proyecto);
        abort_unless(AprobacionPartes::aceptaPor($request->user(), $parte), 403, 'Este parte lo acepta el operador desde su celular.');
        $parte = PartesEquipos::aceptar($parte, $request->input('version'), $request->user());

        return $this->hoja($request, $parte, "Parte n.º {$parte->numero} aceptado por el operador.");
    }

    public function aprobar(Request $request, EquipoParte $parte)
    {
        $this->revisar($request, $parte->proyecto);
        $parte = AprobacionPartes::aprobar($request->user(), $parte, $request->input('version'));

        return $this->hoja($request, $parte, "Parte n.º {$parte->numero} aprobado.");
    }

    public function devolver(Request $request, EquipoParte $parte)
    {
        $this->revisar($request, $parte->proyecto);
        $parte = AprobacionPartes::devolver($request->user(), $parte, $request->input('version'), $request->input('motivo'));

        return $this->hoja($request, $parte, "Parte n.º {$parte->numero} devuelto a {$parte->operador}.");
    }

    private function revisar(Request $request, Proyecto $proyecto, bool $paraLlenar = false): void
    {
        $cuenta = $request->user();
        abort_unless($proyecto->empresa_id === $cuenta->empresa_id, 404);
        abort_unless(AprobacionPartes::proyectos($cuenta)->contains('id', $proyecto->id), 403, 'No tienes acceso a los partes de equipos de ese proyecto.');
        abort_if($paraLlenar && ! AprobacionPartes::llena($cuenta, $proyecto), 403, 'Los partes los llena el operador o el controlador de equipos.');
    }

    private function hoja(Request $request, EquipoParte $parte, ?string $mensaje = null, int $codigo = 200)
    {
        return response()->json(($mensaje ? ['message' => $mensaje] : []) + ['parte' => AprobacionPartes::hoja($request->user(), $parte)], $codigo);
    }
}
