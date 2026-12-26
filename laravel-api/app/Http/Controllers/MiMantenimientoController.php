<?php

namespace App\Http\Controllers;

use App\Models\EquipoAsignacion;
use App\Models\EquipoReporte;
use App\Services\MantenimientosEquipos;
use App\Services\ReportesEquipos;
use Illuminate\Http\Request;

/** «Mantenimiento» del operador o conductor: ve el cronograma de su equipo y reporta lo que le pasa trabajando. */
class MiMantenimientoController extends Controller
{
    public function index(Request $request)
    {
        return $this->respuesta($request);
    }

    public function reportar(Request $request)
    {
        $id = $request->input('asignacion_id');
        $a = is_numeric($id) ? EquipoAsignacion::deCuenta($request->user())->find((int) $id) : null;
        abort_unless((bool) $a, 404);
        ReportesEquipos::reportar($request->user(), $a, $request->input('items'));

        return $this->respuesta($request, 'Reportado al área de equipos.');
    }

    public function corregir(Request $request, EquipoReporte $reporte)
    {
        $this->suyo($request, $reporte);
        ReportesEquipos::corregir($reporte, $request->input('items'), $request->input('version') ?? 0);

        return $this->respuesta($request, 'Reporte corregido.');
    }

    public function borrar(Request $request, EquipoReporte $reporte)
    {
        $this->suyo($request, $reporte);
        ReportesEquipos::borrar($reporte);

        return $this->respuesta($request, 'Reporte borrado.');
    }

    /** El de otro operador se trata como inexistente. */
    private function suyo(Request $request, EquipoReporte $reporte): void
    {
        abort_unless(EquipoReporte::deCuenta($request->user())->whereKey($reporte->id)->exists(), 404);
    }

    private function respuesta(Request $request, ?string $mensaje = null)
    {
        return response()->json(($mensaje ? ['message' => $mensaje] : []) + MantenimientosEquipos::deTrabajador($request->user()));
    }
}
