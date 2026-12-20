<?php

namespace App\Http\Controllers;

use App\Models\Almacen;
use App\Models\CuentaEmpleado;
use App\Models\DevolucionAlmacenItem;
use App\Services\AlcanceStock;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Devoluciones de lo prestado («Salida / Entrada de material entre
 * almacenes») de solo ver, con Excel. Las ven el logístico (todos los
 * almacenes de su empresa), el gerente y el administrador corporativo
 * (todos) y el residente y el administrador de obra (los almacenes de su
 * proyecto: una devolución se ve si sale de uno de ellos o llega a uno).
 */
class DevolucionConsultaController extends Controller
{
    public function index(Request $request)
    {
        $this->validar($request);
        $ids = $this->almacenes($request);
        $porEstado = $this->deAlmacenes(DevolucionAlmacenItem::query(), $ids)->selectRaw('estado, COUNT(*) AS n')->groupBy('estado')->pluck('n', 'estado');
        $q = $this->deAlmacenes(DevolucionSalidaController::consulta(), $ids);
        DevolucionSalidaController::filtrar($q, $request);
        $pagina = $q->paginate((int) ($request->query('por_pagina') ?: 20));

        return response()->json([
            'data' => collect($pagina->items())->map(fn ($i) => DevolucionSalidaController::fila($i))->values(),
            'total' => $pagina->total(),
            'pagina' => $pagina->currentPage(),
            'por_pagina' => $pagina->perPage(),
            'por_estado' => $porEstado,
        ]);
    }

    public function excel(Request $request)
    {
        $this->validar($request);
        $q = $this->deAlmacenes(DevolucionSalidaController::consulta(), $this->almacenes($request));
        DevolucionSalidaController::filtrar($q, $request);

        return self::descargarExcel($q);
    }

    /** Excel de las devoluciones de $q (una fila por material). */
    public static function descargarExcel(Builder $q)
    {
        $libro = new Spreadsheet;
        $hoja = $libro->getActiveSheet();
        $hoja->setTitle('Devoluciones entre almacenes');
        $titulos = ['N.º DEVOLUCIÓN', 'ITEM', 'ALMACÉN DE SALIDA', 'ALMACÉN DESTINO FINAL', 'ALMACENERO', 'PRÉSTAMO (MOVIMIENTO)', 'CÓDIGO', 'DESCRIPCIÓN',
            'UNIDAD DE MEDIDA', 'CANTIDAD', 'ESTADO DE MATERIAL', 'CONDICIÓN DE MATERIAL', 'CÓDIGO DE INVENTARIO', 'N.º GUÍA DE LA COMPRA',
            'N.º GUÍA DE SALIDA', 'FECHA SALIDA', 'ESTADO', 'N.º GUÍA DE ENTRADA', 'CANTIDAD RECIBIDA', 'FALTANTE', 'FECHA DE RECEPCIÓN',
            'UBICACIÓN EN ALMACÉN DE SEDE', 'AGREGADO AL ALMACÉN', 'COMENTARIO', 'MOTIVO DE ANULACIÓN'];
        $columnas = [];
        for ($c = 'A'; count($columnas) < count($titulos); $c++) {
            $columnas[] = $c;
        }
        $ultima = end($columnas);
        $hoja->fromArray($titulos, null, 'A1');
        $hoja->getStyle("A1:{$ultima}1")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '0070C0']],
        ]);
        $fecha = fn ($d) => $d ? implode('/', array_reverse(explode('-', substr((string) $d, 0, 10)))) : null;
        $alm = fn (?array $a) => $a ? $a['codigo'].' — '.$a['nombre'] : null;
        $fila = 2;
        $q->chunk(300, function ($items) use ($hoja, &$fila, $fecha, $alm) {
            foreach ($items as $i) {
                $f = DevolucionSalidaController::fila($i);
                $hoja->fromArray([
                    $f['numero'], $f['item'], $alm($f['origen']), $alm($f['destino']), $f['almacenero'], $f['prestamo'] ? $f['prestamo'].' ítem '.$f['prestamo_item'] : null,
                    $f['codigo'], $f['descripcion'], $f['unidad'], $f['cantidad'], mb_strtoupper((string) $f['estado_material_texto']), mb_strtoupper((string) $f['condicion_texto']),
                    $f['codigo_inventario'], $f['guias_compra'], $f['guia_salida'], $fecha($f['fecha_salida']),
                    match ($f['estado']) {
                        'conforme' => 'OK', 'observado' => 'OBSERVADO', default => mb_strtoupper($f['estado_texto'])
                    },
                    $f['guia_entrada'], $f['cantidad_recibida'], $f['faltante'] ?: null, $fecha($f['fecha_recepcion']), $f['ubicacion_sede'],
                    $f['agregar_almacen'] === null ? null : ($f['agregar_almacen'] ? 'SÍ' : 'NO'), $f['comentario'], $f['motivo_anulacion'],
                ], null, "A{$fila}");
                // Números y códigos como texto.
                foreach (['A', 'F', 'G', 'M'] as $col) {
                    $hoja->getCell("{$col}{$fila}")->setValueExplicit((string) $hoja->getCell("{$col}{$fila}")->getValue(), DataType::TYPE_STRING);
                }
                $fila++;
            }
        });
        $hoja->getStyle('A1:'.$ultima.max(1, $fila - 1))->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        foreach ($columnas as $col) {
            $hoja->getColumnDimension($col)->setAutoSize(true);
        }
        $hoja->freezePane('A2');

        return response()->streamDownload(function () use ($libro) {
            (new Xlsx($libro))->save('php://output');
        }, 'devoluciones-entre-almacenes.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    // ───────────────────────── Ayudas ─────────────────────────

    private function validar(Request $request): void
    {
        $request->validate([
            'estado' => ['nullable', Rule::in(array_keys(DevolucionAlmacenItem::ESTADOS))],
            'almacen_id' => ['nullable', 'integer'],
            'buscar' => ['nullable', 'string', 'max:100'],
            'por_pagina' => ['nullable', 'integer', 'min:5', 'max:100'],
        ]);
    }

    /** Devoluciones que salen de, o llegan a, esos almacenes. */
    private function deAlmacenes(Builder $q, Collection $ids): Builder
    {
        return $q->whereHas('devolucion', fn ($d) => $d->where(fn ($o) => $o->whereIn('almacen_origen_id', $ids)->orWhereIn('almacen_destino_id', $ids)));
    }

    /** Los almacenes que ve: el logístico, todos los de su empresa; los demás, según su alcance de consulta. */
    private function almacenes(Request $request): Collection
    {
        if ($request->is('api/empleado/traslados-almacen/*')) {
            $cuenta = $request->user();
            abort_unless($cuenta instanceof CuentaEmpleado, 403);

            return Almacen::where('empresa_id', $cuenta->empresa_id)->pluck('id');
        }
        $alcance = AlcanceStock::de($request->user(), 'consulta');
        abort_unless($alcance, 403, 'No tienes acceso a esta consulta.');

        return $alcance->almacenes->keys();
    }
}
