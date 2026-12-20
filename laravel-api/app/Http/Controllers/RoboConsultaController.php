<?php

namespace App\Http\Controllers;

use App\Models\Almacen;
use App\Models\CuentaEmpleado;
use App\Models\SalidaRoboAlmacen;
use App\Models\TrasladoAlmacen;
use App\Services\AlcanceStock;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * «Ver salida de materiales por pérdida o robo» (hojas de gerencia y del
 * administrador), de solo ver, con Excel. Lo ven el logístico (todos los
 * almacenes de su empresa), el gerente y el administrador corporativo
 * (todos) y el residente y el administrador de obra (los almacenes de su
 * proyecto). Mismas columnas para todos.
 */
class RoboConsultaController extends Controller
{
    public function index(Request $request)
    {
        SalidaRoboController::validarFiltros($request);
        $ids = $this->almacenes($request);
        $q = SalidaRoboController::consulta()->whereIn('almacen_id', $ids);
        SalidaRoboController::filtrar($q, $request);
        $pagina = $q->paginate((int) ($request->query('por_pagina') ?: 20));

        return response()->json([
            'data' => collect($pagina->items())->map(fn ($s) => SalidaRoboController::fila($s))->values(),
            'total' => $pagina->total(),
            'pagina' => $pagina->currentPage(),
            'por_pagina' => $pagina->perPage(),
            'por_estado' => SalidaRoboAlmacen::whereIn('almacen_id', $ids)->selectRaw('estado, COUNT(*) AS n')->groupBy('estado')->pluck('n', 'estado'),
            'por_motivo' => SalidaRoboAlmacen::whereIn('almacen_id', $ids)->where('estado', SalidaRoboAlmacen::REGISTRADO)
                ->selectRaw('motivo, COUNT(*) AS n')->groupBy('motivo')->pluck('n', 'motivo'),
        ]);
    }

    public function excel(Request $request)
    {
        SalidaRoboController::validarFiltros($request);
        $q = SalidaRoboController::consulta()->whereIn('almacen_id', $this->almacenes($request));
        SalidaRoboController::filtrar($q, $request);

        return self::descargarExcel($q);
    }

    /** Excel de las salidas por robo o extravío de $q (una fila por material). */
    public static function descargarExcel(Builder $q)
    {
        $libro = new Spreadsheet;
        $hoja = $libro->getActiveSheet();
        $hoja->setTitle('Salidas por robo o extravío');
        $titulos = ['N.º', 'ALMACÉN', 'ALMACENERO', 'CÓDIGO', 'DESCRIPCIÓN', 'CANTIDAD', 'UNIDAD DE MEDIDA', 'ESTADO DE MATERIAL', 'CONDICIÓN DE MATERIAL',
            'CÓDIGO DE INVENTARIO', 'REFERENCIA DE REQUERIMIENTO', 'ÁREA SOLICITADA', 'UBICACIÓN', 'N.º DE GUÍA DE LA COMPRA', 'MOTIVO', 'FECHA DE ROBO',
            'COMENTARIO', 'DOC. SUSTENTARIO', 'SALIDA', 'FECHA DE SALIDA DE MATERIAL', 'PRESTADO POR', 'MOTIVO DE ANULACIÓN'];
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
        $fila = 2;
        $q->chunk(300, function ($salidas) use ($hoja, &$fila, $fecha) {
            foreach ($salidas as $s) {
                $f = SalidaRoboController::fila($s);
                $prestado = collect($f['prestamos'])->map(fn ($p) => $p['presto'].' ('.$p['prestamo'].'): '.TrasladoAlmacen::texto((float) $p['cantidad']))->implode(', ');
                $hoja->fromArray([
                    $f['numero'], $f['almacen'] ? $f['almacen']['codigo'].' — '.$f['almacen']['nombre'] : null, $f['almacenero'], $f['codigo'], $f['descripcion'],
                    $f['cantidad'], $f['unidad'], mb_strtoupper((string) $f['estado_material_texto']), mb_strtoupper((string) $f['condicion_texto']),
                    $f['codigo_inventario'], $f['requerimientos'], $f['area'], $f['ubicacion'], $f['guias_compra'], mb_strtoupper((string) $f['motivo_texto']),
                    $fecha($f['fecha_robo']), $f['comentario'], $f['documento_sustento'], $f['estado'] === SalidaRoboAlmacen::REGISTRADO ? 'OK' : 'ANULADO',
                    $fecha($f['fecha_salida']), $prestado ?: null, $f['motivo_anulacion'],
                ], null, "A{$fila}");
                // Números y códigos como texto.
                foreach (['A', 'D', 'J', 'K', 'N'] as $col) {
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
        }, 'salidas-por-robo-o-extravio.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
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
