<?php

namespace App\Http\Controllers;

use App\Models\Presupuesto;
use App\Models\PresupuestoGasto;
use App\Models\PresupuestoGastoCambio;
use App\Models\Proyecto;
use App\Services\GastosExcel;
use App\Services\GastosHoja;
use App\Services\TymHoja;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Gastos generales y resumen del presupuesto (costo directo + gastos
 * generales + utilidad + otros costos + IGV). Los ven y modifican los mismos
 * del presupuesto base; el gerente solo los ve.
 */
class GastoGeneralController extends Controller
{
    private const TYM_JUNTOS = 'En un presupuesto TYM la conformidad de los gastos generales se da y se quita junto con la del costo directo, desde la pestaña «Costo directo».';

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
        if ($presupuesto->gastos_fijados_en) {
            throw ValidationException::withMessages(['archivo' => ['Los gastos generales ya están conformes: modifícalos fila por fila, con su motivo.']]);
        }
        $presupuesto->exigirSinTym('En un presupuesto TYM los gastos generales se suben junto con el costo directo, desde la pestaña «Costo directo».');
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

        return response()->json($this->datos(PresupuestoGasto::guardarResumen($editor, $presupuesto, $this->validarResumen($request), ...$this->motivo($request))));
    }

    /** Agrega un gasto o, con $gasto, lo modifica. */
    public function guardar(Request $request, Proyecto $proyecto, ?PresupuestoGasto $gasto = null)
    {
        $editor = PresupuestoController::editor($request, $proyecto);
        $gasto = $gasto?->exists ? $gasto : null;
        $presupuesto = $this->presupuestoDe($proyecto, $gasto);
        $request->merge(['item' => strtoupper(preg_replace('/\s+/', '', (string) $request->input('item')))]);
        $numero = ['nullable', 'numeric', 'min:0', 'max:999999999', 'decimal:0,4'];
        $datos = $request->validate([
            'item' => [$gasto ? 'nullable' : 'required', 'string', 'max:40', ...($gasto ? [] : ['regex:/^[A-Z]*\d+(\.\d+)*$/'])],
            'descripcion' => ['required', 'string', 'max:500'],
            'unidad' => ['nullable', 'string', 'max:20'],
            'centro_costo' => ['nullable', 'string', 'max:20'],
            'incidencia' => $numero, 'cantidad' => $numero, 'duracion' => $numero, 'precio' => $numero,
        ], [
            'item.*' => 'Escribe el ítem con letras y números separados por puntos (ejemplo G1.2.1).',
            'descripcion.required' => 'Escribe la descripción.',
            'descripcion.max' => 'La descripción tiene más de 500 letras.',
            'unidad.max' => 'La unidad tiene más de 20 letras.',
            'centro_costo.*' => 'El centro de costo tiene más de 20 letras.',
            'incidencia.*' => 'La incidencia debe ser un número de 0 a más, con hasta 4 decimales.',
            'cantidad.*' => 'La cantidad debe ser un número de 0 a más, con hasta 4 decimales.',
            'duracion.*' => 'La duración debe ser un número de 0 a más, con hasta 4 decimales.',
            'precio.*' => 'El precio debe ser un número de 0 a más, con hasta 4 decimales.',
        ]) + array_fill_keys(['unidad', 'centro_costo', 'incidencia', 'cantidad', 'duracion', 'precio'], null);
        $datos['centro_costo'] = mb_strtoupper(trim((string) $datos['centro_costo'])) ?: null;

        return response()->json($this->datos(PresupuestoGasto::guardarFila($editor, $presupuesto, $gasto, $datos, ...$this->motivo($request))));
    }

    public function eliminar(Request $request, Proyecto $proyecto, PresupuestoGasto $gasto)
    {
        $editor = PresupuestoController::editor($request, $proyecto);
        $presupuesto = $this->presupuestoDe($proyecto, $gasto);
        if ($presupuesto->gastos_fijados_en) {
            throw ValidationException::withMessages(['base' => 'Los gastos generales ya están conformes: para quitar un gasto, pon su cantidad en 0.']);
        }

        return response()->json($this->datos(PresupuestoGasto::eliminar($editor, $presupuesto, $gasto)));
    }

    /** «No se compra»: sueldos y otros que no pasan por requerimientos. */
    public function compra(Request $request, Proyecto $proyecto, PresupuestoGasto $gasto)
    {
        PresupuestoController::editor($request, $proyecto);
        $d = $request->validate(['se_compra' => ['required', 'boolean']]);

        return response()->json($this->datos(PresupuestoGasto::marcarCompra($this->presupuestoDe($proyecto, $gasto), $gasto, (bool) $d['se_compra'])));
    }

    public function fijar(Request $request, Proyecto $proyecto)
    {
        $editor = PresupuestoController::editor($request, $proyecto);

        $presupuesto = $this->presupuestoDe($proyecto);
        $presupuesto->exigirSinTym(self::TYM_JUNTOS);

        return response()->json($this->datos(PresupuestoGasto::fijar($editor, $presupuesto)));
    }

    public function abrir(Request $request, Proyecto $proyecto)
    {
        PresupuestoController::editor($request, $proyecto);

        $presupuesto = $this->presupuestoDe($proyecto);
        $presupuesto->exigirSinTym(self::TYM_JUNTOS);

        return response()->json($this->datos(PresupuestoGasto::abrir($presupuesto)));
    }

    /** El historial, o solo el de un gasto (?gasto=). */
    public function cambios(Request $request, Proyecto $proyecto)
    {
        PresupuestoController::revisarAcceso($request, $proyecto);
        $request->validate(['gasto' => ['nullable', 'integer']]);
        $pagina = $this->presupuestoDe($proyecto)->cambiosGastos()->when($request->input('gasto'), fn ($q, $id) => $q->where('presupuesto_gasto_id', $id))->orderByDesc('id')->paginate(50);

        return response()->json([
            'cambios' => collect($pagina->items())->map(fn (PresupuestoGastoCambio $c) => $c->only(['id', 'tipo', 'antes', 'despues', 'motivo', 'documento', 'total_antes', 'total_despues', 'cambiado_nombre'])
                + ['cambiado_en' => $c->created_at->toIso8601String()]),
            'total' => $pagina->total(),
            'por_pagina' => $pagina->perPage(),
        ]);
    }

    /** Con el modelo de la hoja «GG» (se puede volver a subir), el resumen y, si están fijados, la modificatoria. */
    public function excel(Request $request, Proyecto $proyecto)
    {
        PresupuestoController::revisarAcceso($request, $proyecto);
        $presupuesto = $this->presupuestoDe($proyecto);
        $libro = $presupuesto->esTym() ? TymHoja::libro($presupuesto) : GastosHoja::libro($presupuesto);

        return response()->streamDownload(fn () => (new Xlsx($libro))->save('php://output'), 'gastos-generales-'.Str::slug($proyecto->codigo).'.xlsx',
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    private function presupuestoDe(Proyecto $proyecto, ?PresupuestoGasto $gasto = null): Presupuesto
    {
        return Presupuesto::where('proyecto_id', $proyecto->id)->when($gasto, fn ($q) => $q->whereKey($gasto->presupuesto_id))->firstOrFail();
    }

    /** @return array{0: ?string, 1: ?string} */
    private function motivo(Request $request): array
    {
        $d = $request->validate(['motivo' => ['nullable', 'string'], 'documento' => ['nullable', 'string']]);

        return [$d['motivo'] ?? null, $d['documento'] ?? null];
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
        // El último cambio de cada gasto: su motivo y documento salen en la tabla.
        $ultimos = $p->gastos_fijados_en ? $p->cambiosGastos()->orderBy('id')->get(['presupuesto_gasto_id', 'motivo', 'documento'])->keyBy('presupuesto_gasto_id') : collect();

        return [
            'moneda' => $p->moneda,
            'gastos' => $p->gastos()->get(['id', 'item', 'nivel', 'es_titulo', 'descripcion', 'centro_costo', 'unidad', 'incidencia', 'cantidad', 'duracion', 'precio', 'parcial', 'base', 'se_compra'])
                ->map(fn (PresupuestoGasto $g) => $g->toArray() + ['motivo' => $ultimos[$g->id]->motivo ?? null, 'documento' => $ultimos[$g->id]->documento ?? null]),
            'resumen' => $p->resumen(),
            'resumen_base' => $p->resumenBase(),
            'fijados_nombre' => $p->gastos_fijados_nombre,
            'fijados_en' => $p->gastos_fijados_en?->toIso8601String(),
            'tiene_cambios' => $ultimos->isNotEmpty(),
            'actualizado_nombre' => $p->gastos_nombre,
            'actualizado_en' => $p->gastos_en?->toIso8601String(),
        ];
    }
}
