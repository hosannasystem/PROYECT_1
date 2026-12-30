<?php

namespace App\Http\Controllers;

use App\Models\CuentaTrabajador;
use App\Models\EquipoAsignacion;
use App\Models\EquipoParte;
use App\Services\ParteEquipoPdf;
use App\Services\PartesEquipos;
use Illuminate\Http\Request;

/** «Partes diarios» del operador o conductor. Reglas en PartesEquipos. */
class MisPartesController extends Controller
{
    public function index(Request $request)
    {
        return response()->json(PartesEquipos::ver($request->user()));
    }

    public function ver(Request $request, EquipoParte $parte)
    {
        $this->suyo($request->user(), $parte);

        return response()->json(['parte' => $this->hoja($parte)]);
    }

    public function pdf(Request $request, EquipoParte $parte, ParteEquipoPdf $pdf)
    {
        $this->suyo($request->user(), $parte);

        return $pdf->descargar($parte);
    }

    public function empezar(Request $request)
    {
        $id = $request->input('asignacion_id');
        $a = is_numeric($id) ? EquipoAsignacion::deCuenta($request->user())->find((int) $id) : null;
        abort_unless((bool) $a, 404);
        $parte = PartesEquipos::empezar($a, $request->input('fecha'));

        return response()->json(['message' => "Parte n.º {$parte->numero} empezado.", 'parte' => $this->hoja($parte)], 201);
    }

    public function guardar(Request $request, EquipoParte $parte)
    {
        $this->suyo($request->user(), $parte);
        $antes = $parte->realizado_en !== null;
        $parte = PartesEquipos::guardar($parte, $request->only(PartesEquipos::CAMPOS));

        return response()->json([
            'message' => $parte->realizado_en ? ($antes ? 'Parte corregido.' : 'Parte terminado.') : 'Guardado. Termínalo al final de tu turno.',
            'parte' => $this->hoja($parte),
        ]);
    }

    /** Acepta el que llenó el controlador. */
    public function aceptar(Request $request, EquipoParte $parte)
    {
        $this->suyo($request->user(), $parte);
        $parte = PartesEquipos::aceptar($parte, $request->input('version'));

        return response()->json(['message' => 'Parte aceptado.', 'parte' => $this->hoja($parte)]);
    }

    public function borrar(Request $request, EquipoParte $parte)
    {
        $this->suyo($request->user(), $parte);
        PartesEquipos::borrar($parte);

        return response()->json(['message' => 'Parte borrado.'] + PartesEquipos::ver($request->user()));
    }

    /** La hoja, con lo que puede marcar si es de equipo pesado. */
    private function hoja(EquipoParte $parte): array
    {
        return $parte->fresh()->hoja() + ['opciones' => PartesEquipos::opciones($parte)];
    }

    /** El de otro operador se trata como inexistente. */
    private function suyo(CuentaTrabajador $cuenta, EquipoParte $parte): void
    {
        abort_unless(EquipoParte::deCuenta($cuenta)->whereKey($parte->id)->exists(), 404);
    }
}
