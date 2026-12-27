<?php

namespace App\Http\Controllers;

use App\Models\Presupuesto;
use App\Models\PresupuestoGasto;
use App\Models\Proyecto;
use App\Services\GastosExcel;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Gastos generales y resumen del presupuesto (costo directo + gastos
 * generales + utilidad + otros costos + IGV). Los ven y modifican los mismos
 * del presupuesto base; el gerente solo los ve.
 */
class GastoGeneralController extends Controller
{
    public function show(Request $request, Proyecto $proyecto)
    {
        PresupuestoController::revisarAcceso($request, $proyecto);

        return response()->json($this->datos(Presupuesto::where('proyecto_id', $proyecto->id)->firstOrFail()));
    }

    /**
     * Lee la hoja de gastos generales. Sin `guardar` solo muestra cómo
     * quedaría; con `guardar=1` reemplaza los que había. Con un error no guarda nada.
     */
    public function importar(Request $request, Proyecto $proyecto)
    {
        $editor = PresupuestoController::editor($request, $proyecto);
        $request->validate([
            'archivo' => ['required', 'file', 'max:10240', 'mimes:xlsx,xls'],
            'guardar' => ['nullable', 'boolean'],
        ], [
            'archivo.required' => 'Elige el archivo de Excel.',
            'archivo.max' => 'El archivo pesa demasiado (máximo 10 MB).',
            'archivo.mimes' => 'El archivo debe ser de Excel (.xlsx o .xls).',
        ]);
        $presupuesto = Presupuesto::where('proyecto_id', $proyecto->id)->first();
        if (! $presupuesto) {
            throw ValidationException::withMessages(['archivo' => ['Primero sube el presupuesto base de este proyecto: es el costo directo.']]);
        }
        $r = GastosExcel::revisar($request->file('archivo')->getRealPath());
        if (! $request->boolean('guardar')) {
            return response()->json($r + ['guardado' => false, 'total_actual' => $presupuesto->gastos_total]);
        }
        if ($r['con_errores']) {
            return response()->json(['message' => 'El Excel tiene errores: corrígelos y vuelve a subirlo. No se guardó nada.', 'guardado' => false] + $r, 422);
        }
        $presupuesto = PresupuestoGasto::reemplazar($editor, $presupuesto, $r['filas'], $this->validarResumen($request));

        return response()->json(['guardado' => true] + $this->datos($presupuesto));
    }

    /** Utilidad (% del costo directo) y otros costos. */
    public function resumen(Request $request, Proyecto $proyecto)
    {
        $editor = PresupuestoController::editor($request, $proyecto);
        $presupuesto = Presupuesto::where('proyecto_id', $proyecto->id)->firstOrFail();

        return response()->json($this->datos(PresupuestoGasto::guardarResumen($editor, $presupuesto, $this->validarResumen($request))));
    }

    private function validarResumen(Request $request): array
    {
        $datos = $request->validate([
            'utilidad_porcentaje' => ['required', 'numeric', 'min:0', 'max:100', 'decimal:0,4'],
            'otros_costos' => ['nullable', 'numeric', 'min:0', 'max:99999999999', 'decimal:0,2'],
        ], [
            'utilidad_porcentaje.required' => 'Escribe el porcentaje de utilidad (puede ser 0).',
            'utilidad_porcentaje.*' => 'La utilidad es un porcentaje de 0 a 100, con hasta 4 decimales.',
            'otros_costos.*' => 'Otros costos es un monto de 0 a más, con hasta 2 decimales.',
        ]);

        return ['utilidad_porcentaje' => $datos['utilidad_porcentaje'], 'otros_costos' => $datos['otros_costos'] ?? '0'];
    }

    private function datos(Presupuesto $p): array
    {
        return [
            'moneda' => $p->moneda,
            'gastos' => $p->gastos()->get(['id', 'item', 'nivel', 'es_titulo', 'descripcion', 'unidad', 'incidencia', 'cantidad', 'duracion', 'precio', 'parcial']),
            'resumen' => $p->resumen(),
            'actualizado_nombre' => $p->gastos_nombre,
            'actualizado_en' => $p->gastos_en?->toIso8601String(),
        ];
    }
}
