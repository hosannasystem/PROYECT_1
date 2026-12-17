<?php

namespace App\Http\Controllers;

use App\Models\Material;
use App\Models\UnidadMedida;
use App\Services\BuscadorMateriales;
use App\Services\ReglasCotizacion;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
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
 * Excel de la lista para cotizar (Logística):
 * - `plantilla`: columnas ITEM, CÓDIGO DEL CATÁLOGO (opcional), DESCRIPCIÓN,
 *   UNIDAD DE MEDIDA (desplegable), CANTIDAD y COMENTARIO.
 * - `importar`: lee el archivo y devuelve los ítems revisados para ponerlos
 *   en la tabla de la pantalla (no guarda nada: luego se pulsa «Guardar»).
 *   Si una fila trae código del catálogo, la descripción y la unidad salen
 *   del catálogo.
 */
class CotizacionExcelController extends Controller
{
    private const TITULOS = ['ITEM', 'CÓDIGO DEL CATÁLOGO (OPCIONAL)', 'DESCRIPCIÓN', 'UNIDAD DE MEDIDA', 'CANTIDAD', 'COMENTARIO'];

    public function plantilla(Request $request)
    {
        $empresaId = $request->user()->empresa_id;
        $unidades = UnidadMedida::where('empresa_id', $empresaId)->where('activo', true)->orderBy('nombre')->get();
        $filas = ReglasCotizacion::MAXIMO_ITEMS + 1;

        $libro = new Spreadsheet;
        $hoja = $libro->getActiveSheet();
        $hoja->setTitle('Materiales');
        $hoja->fromArray(self::TITULOS, null, 'A1');
        $hoja->getStyle('A1:F1')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '002060']],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
        ]);
        foreach (['A' => 7, 'B' => 18, 'C' => 45, 'D' => 22, 'E' => 12, 'F' => 32] as $col => $ancho) {
            $hoja->getColumnDimension($col)->setWidth($ancho);
        }
        $hoja->getStyle("B2:B{$filas}")->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
        $hoja->freezePane('A2');

        $listas = $libro->createSheet();
        $listas->setTitle('LISTAS');
        $listas->fromArray(['UNIDAD DE MEDIDA', 'ABREVIATURA'], null, 'A1');
        $listas->getStyle('A1:B1')->getFont()->setBold(true);
        foreach ($unidades->values() as $i => $u) {
            $listas->fromArray([$u->nombre, $u->abreviatura], null, 'A'.($i + 2));
        }
        $listas->getColumnDimension('A')->setWidth(24);
        $listas->getColumnDimension('B')->setWidth(14);

        if ($unidades->isNotEmpty()) {
            $v = $hoja->getCell('D2')->getDataValidation();
            $v->setType(DataValidation::TYPE_LIST)->setErrorStyle(DataValidation::STYLE_STOP)->setAllowBlank(true)
                ->setShowDropDown(true)->setShowErrorMessage(true)->setErrorTitle('Unidad de medida')
                ->setError('Elige una unidad de la lista (hoja LISTAS).')
                ->setFormula1('LISTAS!$A$2:$A$'.($unidades->count() + 1));
            $hoja->setDataValidation("D2:D{$filas}", $v);
        }
        $libro->setActiveSheetIndex(0);

        return response()->streamDownload(function () use ($libro) {
            (new Xlsx($libro))->save('php://output');
        }, 'plantilla-materiales-cotizacion.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function importar(Request $request)
    {
        $empresaId = $request->user()->empresa_id;
        $request->validate([
            'archivo' => ['required', 'file', 'max:5120', 'mimes:xlsx,xls,csv,txt'],
        ], [
            'archivo.required' => 'Elige el archivo de Excel.',
            'archivo.max' => 'El archivo pesa demasiado (máximo 5 MB).',
            'archivo.mimes' => 'El archivo debe ser de Excel (.xlsx o .xls) o .csv.',
        ]);

        $leidas = $this->leer($request->file('archivo')->getRealPath());

        $unidades = [];
        foreach (UnidadMedida::where('empresa_id', $empresaId)->where('activo', true)->get() as $u) {
            $unidades[self::comparable($u->abreviatura)] ??= $u;
            $unidades[self::comparable($u->nombre)] = $u;
        }
        $materiales = Material::where('empresa_id', $empresaId)->where('activo', true)->with('unidadMedida:id,nombre')->get();
        // Código del catálogo: primero el subcódigo; si no, el código de un material sin subcódigo.
        $porCodigo = [];
        foreach ($materiales as $m) {
            if ($m->subcodigo) {
                $porCodigo[mb_strtoupper($m->subcodigo)] = $m;
            }
        }
        foreach ($materiales as $m) {
            if (! $m->subcodigo) {
                $porCodigo[mb_strtoupper($m->codigo)] ??= $m;
            }
        }

        $conErrores = 0;
        $filas = [];
        foreach ($leidas as $l) {
            $errores = [];
            $fila = ['fila' => $l['fila'], 'material_id' => null, 'codigo' => null, 'descripcion' => null, 'unidad_medida_id' => null, 'unidad' => null, 'cantidad' => null, 'comentario' => ReglasCotizacion::texto($l['comentario'])];

            if ($l['codigo'] !== '') {
                $m = $porCodigo[mb_strtoupper($l['codigo'])] ?? null;
                if (! $m) {
                    $errores['codigo'] = "El código «{$l['codigo']}» no está en el catálogo (o está inactivo). Bórralo y escribe la descripción y la unidad.";
                } else {
                    $fila['material_id'] = $m->id;
                    $fila['codigo'] = $m->subcodigo ?: $m->codigo;
                    $fila['descripcion'] = BuscadorMateriales::descripcionDe($m);
                    $fila['unidad_medida_id'] = $m->unidad_medida_id;
                    $fila['unidad'] = $m->unidadMedida?->nombre;
                }
            } else {
                $fila['descripcion'] = ReglasCotizacion::texto($l['descripcion']);
                if ($fila['descripcion'] === null) {
                    $errores['descripcion'] = 'Escribe la descripción (o el código del catálogo).';
                } elseif (mb_strlen($fila['descripcion']) > 300) {
                    $errores['descripcion'] = 'La descripción puede tener como máximo 300 letras.';
                }
                $u = $l['unidad'] === '' ? null : ($unidades[self::comparable($l['unidad'])] ?? null);
                if ($l['unidad'] === '') {
                    $errores['unidad'] = 'Escribe la unidad de medida.';
                } elseif (! $u) {
                    $errores['unidad'] = "La unidad «{$l['unidad']}» no está en «Unidades de medida».";
                } else {
                    $fila['unidad_medida_id'] = $u->id;
                    $fila['unidad'] = $u->nombre;
                }
            }

            $cantidad = self::numero($l['cantidad']);
            if ($cantidad === null || $cantidad <= 0 || round($cantidad, 3) <= 0) {
                $errores['cantidad'] = $l['cantidad'] === '' ? 'Escribe la cantidad.' : "La cantidad «{$l['cantidad']}» no es válida (número mayor que 0).";
            } elseif ($cantidad > 99999999999) {
                $errores['cantidad'] = 'La cantidad es demasiado grande.';
            } else {
                $fila['cantidad'] = round($cantidad, 3);
            }
            if ($fila['comentario'] !== null && mb_strlen($fila['comentario']) > 300) {
                $errores['comentario'] = 'El comentario puede tener como máximo 300 letras.';
            }

            $conErrores += $errores ? 1 : 0;
            $filas[] = $fila + ['errores' => (object) $errores];
        }

        return response()->json(['filas' => $filas, 'total' => count($filas), 'con_errores' => $conErrores]);
    }

    /** Filas con algo escrito, buscando la fila de títulos en las primeras 10. */
    private function leer(string $ruta): array
    {
        try {
            $hoja = IOFactory::load($ruta)->getSheet(0);
        } catch (Throwable) {
            throw ValidationException::withMessages(['archivo' => ['No se pudo leer el archivo. ¿Es un Excel válido? Usa la «Plantilla de Excel».']]);
        }
        $ultimaFila = $hoja->getHighestDataRow();
        $ultimaColumna = min(Coordinate::columnIndexFromString($hoja->getHighestDataColumn()), 30);
        $texto = fn ($c, $f) => trim((string) $hoja->getCell(Coordinate::stringFromColumnIndex($c).$f)->getFormattedValue());
        $valor = fn ($c, $f) => $hoja->getCell(Coordinate::stringFromColumnIndex($c).$f)->getCalculatedValue();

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
            throw ValidationException::withMessages(['archivo' => ['No encontré los títulos «DESCRIPCIÓN» y «CANTIDAD». Usa la «Plantilla de Excel».']]);
        }

        $filas = [];
        for ($f = $filaTitulos + 1; $f <= $ultimaFila; $f++) {
            $fila = ['fila' => $f];
            foreach (['codigo', 'descripcion', 'unidad', 'comentario'] as $dato) {
                $fila[$dato] = isset($columnas[$dato]) ? $texto($columnas[$dato], $f) : '';
            }
            // Cantidad: el número tal cual (no el texto con formato de miles).
            $bruto = $valor($columnas['cantidad'], $f);
            $fila['cantidad'] = is_numeric($bruto) ? (string) $bruto : trim((string) $bruto);
            if (implode('', array_diff_key($fila, ['fila' => 0])) === '') {
                continue;
            }
            $filas[] = $fila;
            if (count($filas) > ReglasCotizacion::MAXIMO_ITEMS) {
                throw ValidationException::withMessages(['archivo' => ['El archivo tiene más de '.ReglasCotizacion::MAXIMO_ITEMS.' materiales.']]);
            }
        }
        if (! $filas) {
            throw ValidationException::withMessages(['archivo' => ['El archivo no tiene materiales debajo de los títulos.']]);
        }

        return $filas;
    }

    private function columnas(array $titulos): array
    {
        $col = [];
        foreach ($titulos as $i => $titulo) {
            $t = self::comparable($titulo);
            $n = $i + 1;
            if (str_starts_with($t, 'CODIGO')) {
                $col['codigo'] ??= $n;
            } elseif (str_starts_with($t, 'DESCRIPCION')) {
                $col['descripcion'] ??= $n;
            } elseif (str_starts_with($t, 'UNIDAD')) {
                $col['unidad'] ??= $n;
            } elseif (str_starts_with($t, 'CANTIDAD')) {
                $col['cantidad'] ??= $n;
            } elseif (str_starts_with($t, 'COMENTARIO')) {
                $col['comentario'] ??= $n;
            }
        }

        return $col;
    }

    /** «2», «2.5» o «2,5» → número; otra cosa → null. */
    private static function numero(string $texto): ?float
    {
        $t = str_replace(' ', '', $texto);
        if (preg_match('/^\d+,\d+$/', $t)) {
            $t = str_replace(',', '.', $t);
        }

        return is_numeric($t) ? (float) $t : null;
    }

    private static function comparable(?string $texto): string
    {
        return trim(preg_replace('/\s+/', ' ', mb_strtoupper(Str::ascii((string) $texto))));
    }
}
