<?php

namespace App\Http\Controllers;

use App\Models\CuentaTrabajador;
use App\Models\EquipoParte;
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

    public function empezar(Request $request)
    {
        $parte = PartesEquipos::empezar($request->user(), $request->input('asignacion_id'), $request->input('fecha'));

        return response()->json(['message' => "Parte n.º {$parte->numero} empezado.", 'parte' => $this->hoja($parte)], 201);
    }

    public function guardar(Request $request, EquipoParte $parte)
    {
        $this->suyo($request->user(), $parte);
        $antes = $parte->realizado_en !== null;
        $parte = PartesEquipos::guardar($parte, $request->only(['lectura_inicial', 'lectura_final', 'combustible', 'abastecimientos', 'viajes', 'actividades', 'tiempos', 'observaciones', 'terminar']));

        return response()->json([
            'message' => $parte->realizado_en ? ($antes ? 'Parte corregido.' : 'Parte terminado.') : 'Guardado. Termínalo al final de tu turno.',
            'parte' => $this->hoja($parte),
        ]);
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
