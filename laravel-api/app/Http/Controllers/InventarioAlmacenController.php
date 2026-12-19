<?php

namespace App\Http\Controllers;

use App\Models\Almacen;
use App\Models\CuentaEmpleado;
use App\Models\InventarioAlmacen;
use App\Models\InventarioAlmacenItem;
use App\Models\UnidadMedida;
use App\Models\User;
use App\Services\AlcanceStock;
use App\Services\ReglasInventario;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Throwable;

/**
 * Inventario inicial desde Excel (hoja «2.3 Importar materiales desde Excel
 * para inventario inicial»; Almacén, pasos 4-5-6).
 * - El responsable del almacén (vista «almacen») descarga el modelo, sube
 *   el archivo (sin `guardar` solo muestra las filas y sus errores; con
 *   `guardar=1` importa todo junto, y si una fila tiene error no guarda
 *   nada), ve sus subidas y anula una mientras no se haya movido nada.
 * - Residente, administradores (vista «consulta») y el gerente solo ven
 *   las subidas de los almacenes que ven en el stock.
 */
class InventarioAlmacenController extends Controller
{
    /** Filas que acepta un archivo. */
    public const FILAS_MAXIMO = 2000;

    /** Columnas del modelo (como la hoja del usuario; la fecha de subida la pone el sistema). */
    private const TITULOS = ['ITEM', 'DESCRIPCIÓN', 'CANTIDAD', 'UNIDAD DE MEDIDA', 'ESTADO DE MATERIAL', 'CONDICIÓN DE MATERIAL',
        'CÓDIGO DE INVENTARIO', 'MOTIVO', 'NÚMERO DE GUÍA', 'REFERENCIA', 'UBICACIÓN QUE ESTUVO EL MATERIAL EN ALMACÉN'];

    public function opciones(Request $request)
    {
        $alcance = $this->alcance($request);

        return response()->json([
            'vista' => $alcance->vista,
            'puede_importar' => $alcance->puedeMover,
            'almacenes' => $alcance->almacenes->map(fn (Almacen $a) => [
                'id' => $a->id,
                'codigo' => $a->codigo,
                'nombre' => $a->nombre,
                'tipo_texto' => Almacen::TIPOS[$a->tipo] ?? $a->tipo,
                'proyecto' => $a->proyecto?->only(['id', 'codigo', 'nombre']),
            ])->values(),
            'estados' => array_values(InventarioAlmacenItem::ESTADOS_MATERIAL),
            'condiciones' => array_values(InventarioAlmacenItem::CONDICIONES),
        ]);
    }

    /** Subidas (las más nuevas primero), de un almacén o de todos los que ve. */
    public function index(Request $request)
    {
        $request->validate(['almacen_id' => ['nullable', 'integer']]);
        $alcance = $this->alcance($request);
        $ids = $request->filled('almacen_id')
            ? ($alcance->almacenes->has((int) $request->query('almacen_id')) ? [(int) $request->query('almacen_id')] : abort(404, 'No ves ese almacén.'))
            : $alcance->almacenes->keys()->all();

        $subidas = InventarioAlmacen::whereIn('almacen_id', $ids)->withCount('items')
            ->withSum('items as cantidad_total', 'cantidad')
            ->orderByDesc('created_at')->orderByDesc('id')->get();

        return response()->json([
            'data' => $subidas->map(fn (InventarioAlmacen $i) => $this->subida($i, $alcance))->values(),
        ]);
    }

    public function show(Request $request, int $id)
    {
        $alcance = $this->alcance($request);
        $inv = InventarioAlmacen::with(['items.unidadMedida:id,abreviatura,nombre'])->withCount('items')->findOrFail($id);
        abort_unless($alcance->almacenes->has($inv->almacen_id), 404);

        return response()->json([
            'data' => $this->subida($inv, $alcance) + [
                'movidos' => $inv->estado === InventarioAlmacen::VIGENTE ? $inv->codigosMovidos() : [],
                'items' => $inv->items->map(fn (InventarioAlmacenItem $it) => [
                    'item' => $it->item,
                    'descripcion' => $it->descripcion,
                    'cantidad' => (float) $it->cantidad,
                    'unidad' => $it->unidadMedida?->abreviatura,
                    'estado_material' => InventarioAlmacenItem::ESTADOS_MATERIAL[$it->estado_material] ?? $it->estado_material,
                    'condicion' => InventarioAlmacenItem::CONDICIONES[$it->condicion] ?? $it->condicion,
                    'codigo_inventario' => $it->codigo_inventario,
                    'motivo' => $it->motivo,
                    'guia' => $it->guia,
                    'referencia' => $it->referencia,
                    'ubicacion' => $it->ubicacion,
                ])->values(),
            ],
        ]);
    }

    public function modelo(Request $request)
    {
        $alcance = $this->alcance($request, true);
        $unidades = UnidadMedida::where('empresa_id', $alcance->responsable->empresa_id)->where('activo', true)->orderBy('nombre')->get();
        $ultima = self::FILAS_MAXIMO + 1;

        $libro = new Spreadsheet;
        $hoja = $libro->getActiveSheet();
        $hoja->setTitle('Inventario inicial');
        $hoja->fromArray(self::TITULOS, null, 'A1');
        $hoja->getStyle('A1:K1')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => '000000']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '66CCF5']],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
            'alignment' => ['wrapText' => true, 'vertical' => 'center'],
        ]);
        $hoja->getRowDimension(1)->setRowHeight(32);
        foreach (['A' => 7, 'B' => 34, 'C' => 11, 'D' => 18, 'E' => 18, 'F' => 18, 'G' => 18, 'H' => 16, 'I' => 16, 'J' => 24, 'K' => 22] as $col => $ancho) {
            $hoja->getColumnDimension($col)->setWidth($ancho);
        }
        // Código, guía y ubicación como texto: así «001» no se vuelve 1.
        foreach (['G', 'I', 'K'] as $col) {
            $hoja->getStyle("{$col}2:{$col}{$ultima}")->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
        }
        $hoja->freezePane('A2');

        // Hoja «LISTAS»: unidades, estados y condiciones para los desplegables.
        $listas = $libro->createSheet();
        $listas->setTitle('LISTAS');
        $listas->fromArray(['UNIDAD DE MEDIDA', 'ABREVIATURA', '', 'ESTADO DE MATERIAL', '', 'CONDICIÓN DE MATERIAL'], null, 'A1');
        $listas->getStyle('A1:F1')->getFont()->setBold(true);
        foreach ($unidades->values() as $i => $u) {
            $listas->fromArray([$u->nombre, $u->abreviatura], null, 'A'.($i + 2));
        }
        foreach (array_values(InventarioAlmacenItem::ESTADOS_MATERIAL) as $i => $e) {
            $listas->setCellValue('D'.($i + 2), $e);
        }
        foreach (array_values(InventarioAlmacenItem::CONDICIONES) as $i => $c) {
            $listas->setCellValue('F'.($i + 2), $c);
        }
        foreach (['A' => 24, 'B' => 14, 'D' => 22, 'F' => 24] as $col => $ancho) {
            $listas->getColumnDimension($col)->setWidth($ancho);
        }

        $desplegable = function (string $columna, string $rango, string $titulo) use ($hoja, $ultima) {
            $v = $hoja->getCell("{$columna}2")->getDataValidation();
            $v->setType(DataValidation::TYPE_LIST)
                ->setErrorStyle(DataValidation::STYLE_STOP)
                ->setAllowBlank(true)
                ->setShowDropDown(true)
                ->setShowErrorMessage(true)
                ->setErrorTitle($titulo)
                ->setError('Elige un valor de la lista (hoja LISTAS).')
                ->setFormula1($rango);
            $hoja->setDataValidation("{$columna}2:{$columna}{$ultima}", $v);
        };
        if ($unidades->isNotEmpty()) {
            $desplegable('D', 'LISTAS!$A$2:$A$'.($unidades->count() + 1), 'Unidad de medida');
        }
        $desplegable('E', 'LISTAS!$D$2:$D$'.(count(InventarioAlmacenItem::ESTADOS_MATERIAL) + 1), 'Estado de material');
        $desplegable('F', 'LISTAS!$F$2:$F$'.(count(InventarioAlmacenItem::CONDICIONES) + 1), 'Condición de material');
        $libro->setActiveSheetIndex(0);

        return response()->streamDownload(function () use ($libro) {
            (new Xlsx($libro))->save('php://output');
        }, 'modelo-inventario-inicial.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function importar(Request $request)
    {
        $request->validate([
            'almacen_id' => ['required', 'integer'],
            'archivo' => ['required', 'file', 'max:5120', 'mimes:xlsx,xls,csv,txt'],
            'guardar' => ['nullable', 'boolean'],
        ], [
            'almacen_id.required' => 'Elige el almacén.',
            'archivo.required' => 'Elige el archivo de Excel.',
            'archivo.max' => 'El archivo pesa demasiado (máximo 5 MB).',
            'archivo.mimes' => 'El archivo debe ser de Excel (.xlsx o .xls) o .csv.',
        ]);
        $alcance = $this->alcance($request, true)->soloAlmacen((int) $request->input('almacen_id'));
        abort_if($alcance === null, 404, 'No eres responsable de ese almacén.');
        $almacen = $alcance->almacenes->first();

        $leidas = $this->leer($request->file('archivo')->getRealPath());
        [$filas, $errores] = ReglasInventario::revisar($almacen->empresa_id, $almacen->id, $leidas);

        $respuesta = [
            'filas' => collect($leidas)->values()->map(fn ($l, $i) => [
                'fila' => $l['fila'],
                'item' => $i + 1,
                'descripcion' => $filas[$i]['descripcion'],
                'cantidad' => $filas[$i]['cantidad'] ?? ($l['cantidad'] === '' ? null : $l['cantidad']),
                'unidad' => $l['unidad'] === '' ? null : mb_strtoupper($l['unidad']),
                'estado_material' => $filas[$i]['estado_material'] ? InventarioAlmacenItem::ESTADOS_MATERIAL[$filas[$i]['estado_material']] : ($l['estado'] === '' ? null : mb_strtoupper($l['estado'])),
                'condicion' => $filas[$i]['condicion'] ? InventarioAlmacenItem::CONDICIONES[$filas[$i]['condicion']] : ($l['condicion'] === '' ? null : mb_strtoupper($l['condicion'])),
                'codigo_inventario' => $filas[$i]['codigo_inventario'],
                'motivo' => $filas[$i]['motivo'],
                'guia' => $filas[$i]['guia'],
                'referencia' => $filas[$i]['referencia'],
                'ubicacion' => $filas[$i]['ubicacion'],
                'errores' => (object) ($errores[$i] ?? []),
            ])->values(),
            'total' => count($leidas),
            'con_errores' => count($errores),
            'inventario' => null,
        ];

        if (! $request->boolean('guardar')) {
            return response()->json($respuesta);
        }
        if ($errores) {
            return response()->json(['message' => 'Hay filas con errores: corrígelas en el Excel y vuelve a subirlo. No se guardó nada.'] + $respuesta, 422);
        }

        $inv = InventarioAlmacen::registrar($almacen, array_values($filas), $alcance->responsable, $request->file('archivo')->getClientOriginalName());
        $inv->loadCount('items')->loadSum('items as cantidad_total', 'cantidad');
        $n = count($filas);

        return response()->json([
            'message' => $n === 1 ? 'Se importó 1 material al stock.' : "Se importaron $n materiales al stock.",
            'inventario' => $this->subida($inv, $alcance),
        ] + $respuesta, 201);
    }

    public function anular(Request $request, int $id)
    {
        $alcance = $this->alcance($request, true);
        $inv = InventarioAlmacen::findOrFail($id);
        abort_unless($alcance->almacenes->has($inv->almacen_id), 404);
        $inv->anular($alcance->responsable);

        return response()->json(['message' => "Subida N° {$inv->numero} anulada: sus materiales salieron del stock."]);
    }

    private function subida(InventarioAlmacen $i, AlcanceStock $alcance): array
    {
        $almacen = $alcance->almacenes->get($i->almacen_id);

        return [
            'id' => $i->id,
            'numero' => $i->numero,
            'almacen_id' => $i->almacen_id,
            'almacen' => $almacen?->codigo,
            'almacen_nombre' => $almacen?->nombre,
            'fecha' => $i->fecha?->toDateString(),
            'subido_en' => $i->created_at?->toIso8601String(),
            'archivo' => $i->archivo,
            'empleado' => $i->empleado_nombre,
            'estado' => $i->estado,
            'anulado_en' => $i->anulado_en?->toIso8601String(),
            'anulado_por' => $i->anulado_por,
            'filas' => (int) ($i->items_count ?? 0),
            'cantidad_total' => round((float) ($i->cantidad_total ?? 0), 3),
            'puede_anular' => $alcance->puedeMover && $i->estado === InventarioAlmacen::VIGENTE,
        ];
    }

    /**
     * Lee la primera hoja: busca la fila de títulos en las primeras 10 y
     * devuelve las filas con algo escrito, cada una con su número de fila.
     */
    private function leer(string $ruta): array
    {
        try {
            $hoja = IOFactory::load($ruta)->getSheet(0);
        } catch (Throwable) {
            throw ValidationException::withMessages(['archivo' => ['No se pudo leer el archivo. ¿Es un Excel válido? Prueba con el Excel modelo.']]);
        }

        $ultimaFila = $hoja->getHighestDataRow();
        $ultimaColumna = min(Coordinate::columnIndexFromString($hoja->getHighestDataColumn()), 30);
        $texto = function ($c, $f) use ($hoja) {
            $celda = $hoja->getCell(Coordinate::stringFromColumnIndex($c).$f);
            $v = $celda->getCalculatedValue();
            // Números tal cual (sin el formato de miles de Excel).
            return is_int($v) || is_float($v) ? (string) $v : trim((string) $celda->getFormattedValue());
        };

        $columnas = null;
        $filaTitulos = null;
        for ($f = 1; $f <= min(10, $ultimaFila); $f++) {
            $columnas = $this->columnas(array_map(fn ($c) => $texto($c, $f), range(1, $ultimaColumna)));
            if (isset($columnas['descripcion'], $columnas['cantidad'])) {
                $filaTitulos = $f;
                break;
            }
        }
        if ($filaTitulos === null) {
            throw ValidationException::withMessages(['archivo' => ['No encontré los títulos «DESCRIPCIÓN» y «CANTIDAD». Usa el Excel modelo.']]);
        }
        $nombres = ['unidad' => '«UNIDAD DE MEDIDA»', 'estado' => '«ESTADO DE MATERIAL»', 'condicion' => '«CONDICIÓN DE MATERIAL»', 'codigo' => '«CÓDIGO DE INVENTARIO»'];
        $faltan = array_keys(array_diff_key($nombres, $columnas));
        if ($faltan) {
            throw ValidationException::withMessages(['archivo' => ['Falta la columna '.implode(', ', array_map(fn ($c) => $nombres[$c], $faltan)).'. Usa el Excel modelo.']]);
        }

        $datos = ['descripcion', 'cantidad', 'unidad', 'estado', 'condicion', 'codigo', 'motivo', 'guia', 'referencia', 'ubicacion'];
        $filas = [];
        for ($f = $filaTitulos + 1; $f <= $ultimaFila; $f++) {
            $fila = ['fila' => $f];
            foreach ($datos as $dato) {
                $fila[$dato] = isset($columnas[$dato]) ? $texto($columnas[$dato], $f) : '';
            }
            if (implode('', array_diff_key($fila, ['fila' => 0])) === '') {
                continue; // fila vacía
            }
            $filas[] = $fila;
            if (count($filas) > self::FILAS_MAXIMO) {
                throw ValidationException::withMessages(['archivo' => ['El archivo tiene más de '.self::FILAS_MAXIMO.' materiales. Divídelo en partes.']]);
            }
        }
        if (! $filas) {
            throw ValidationException::withMessages(['archivo' => ['El archivo no tiene materiales debajo de los títulos.']]);
        }

        return $filas;
    }

    /** Qué columna (número) es cada dato, por su título (sin tildes ni mayúsculas). */
    private function columnas(array $titulos): array
    {
        $col = [];
        foreach ($titulos as $i => $titulo) {
            $t = ReglasInventario::comparable($titulo);
            $n = $i + 1;
            $dato = match (true) {
                $t === '' => null,
                str_starts_with($t, 'DESCRIPCION') => 'descripcion',
                str_starts_with($t, 'CANTIDAD') => 'cantidad',
                str_starts_with($t, 'UNIDAD') => 'unidad',
                str_starts_with($t, 'ESTADO') => 'estado',
                str_starts_with($t, 'CONDICION') => 'condicion',
                str_starts_with($t, 'CODIGO') => 'codigo',
                str_starts_with($t, 'MOTIVO') => 'motivo',
                str_contains($t, 'GUIA') => 'guia',
                str_starts_with($t, 'REFERENCIA') => 'referencia',
                str_starts_with($t, 'UBICACION') => 'ubicacion',
                default => null,
            };
            if ($dato !== null) {
                $col[$dato] ??= $n;
            }
        }

        return $col;
    }

    /**
     * Alcance de quien pide: el empleado elige ?vista=almacen (responsable,
     * importa y anula) o consulta (solo ver); el gerente, consulta.
     */
    private function alcance(Request $request, bool $paraImportar = false): AlcanceStock
    {
        $actor = $request->user();
        abort_unless(($actor instanceof CuentaEmpleado || $actor instanceof User) && $actor->empresa_id !== null, 403);
        $vista = $actor instanceof User ? 'consulta' : (string) $request->input('vista', 'almacen');
        abort_unless(in_array($vista, ['almacen', 'consulta'], true), 422, 'Vista no válida.');
        $alcance = AlcanceStock::de($actor, $vista);
        abort_if($alcance === null, 403, $vista === 'almacen' ? 'No eres responsable de ningún almacén.' : 'No tienes acceso al inventario.');
        abort_if($paraImportar && ! $alcance->puedeMover, 403, 'Solo el responsable del almacén importa el inventario.');

        return $alcance;
    }
}
