<?php

namespace App\Http\Controllers;

use App\Models\GrupoMaterial;
use App\Models\UnidadMedida;
use App\Services\ReglasMateriales;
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
 * «Subir desde Excel» del catálogo de materiales (hoja «1.2»). Solo para
 * los empleados con el módulo Logística.
 * - `modelo`: la plantilla vacía, con las columnas de la hoja y, en las
 *   columnas de unidad y grupo, listas desplegables con los de la empresa.
 * - `importar`: lee el archivo y revisa cada fila con las mismas reglas
 *   que la tabla. Sin `guardar` solo muestra cómo quedaría (y sus errores);
 *   con `guardar=1` guarda todo junto, y si una fila tiene error no guarda
 *   ninguna.
 */
class MaterialExcelController extends Controller
{
    /** Filas de materiales que acepta un archivo. */
    public const FILAS_MAXIMO = 2000;

    /** Columnas de la plantilla (como la hoja 1.2). */
    private const TITULOS = ['ITEM', 'CÓDIGO', 'DESCRIPCIÓN PRINCIPAL', 'SUBCÓDIGO', 'DESCRIPCIÓN ESPECÍFICA', 'UNIDAD DE MEDIDA', 'MARCA', 'GRUPO DE MATERIAL'];

    public function __construct(private ReglasMateriales $reglas) {}

    public function modelo(Request $request)
    {
        $empresaId = $this->empresaDelUsuario($request);
        $unidades = UnidadMedida::where('empresa_id', $empresaId)->where('activo', true)->orderBy('nombre')->get();
        $grupos = GrupoMaterial::where('empresa_id', $empresaId)->where('activo', true)->orderBy('nombre')->get();

        $libro = new Spreadsheet;
        $hoja = $libro->getActiveSheet();
        $hoja->setTitle('Materiales');
        $hoja->fromArray(self::TITULOS, null, 'A1');
        $hoja->getStyle('A1:H1')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '002060']],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
        ]);
        foreach (['A' => 7, 'B' => 14, 'C' => 32, 'D' => 14, 'E' => 32, 'F' => 22, 'G' => 20, 'H' => 26] as $col => $ancho) {
            $hoja->getColumnDimension($col)->setWidth($ancho);
        }
        // Códigos como texto: así «001» no se vuelve 1.
        $hoja->getStyle('B2:B'.(self::FILAS_MAXIMO + 1))->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
        $hoja->getStyle('D2:D'.(self::FILAS_MAXIMO + 1))->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
        $hoja->freezePane('A2');

        // Hoja «LISTAS» con las unidades y grupos activos, para los desplegables.
        $listas = $libro->createSheet();
        $listas->setTitle('LISTAS');
        $listas->fromArray(['UNIDAD DE MEDIDA', 'ABREVIATURA', '', 'GRUPO DE MATERIAL'], null, 'A1');
        $listas->getStyle('A1:D1')->getFont()->setBold(true);
        foreach ($unidades->values() as $i => $u) {
            $listas->fromArray([$u->nombre, $u->abreviatura], null, 'A'.($i + 2));
        }
        foreach ($grupos->values() as $i => $g) {
            $listas->setCellValue('D'.($i + 2), $g->nombre);
        }
        foreach (['A' => 24, 'B' => 14, 'D' => 28] as $col => $ancho) {
            $listas->getColumnDimension($col)->setWidth($ancho);
        }

        $desplegable = function (string $columna, string $rango, string $titulo) use ($hoja) {
            $v = $hoja->getCell("{$columna}2")->getDataValidation();
            $v->setType(DataValidation::TYPE_LIST)
                ->setErrorStyle(DataValidation::STYLE_STOP)
                ->setAllowBlank(true)
                ->setShowDropDown(true)
                ->setShowErrorMessage(true)
                ->setErrorTitle($titulo)
                ->setError('Elige un valor de la lista (hoja LISTAS).')
                ->setFormula1($rango);
            $hoja->setDataValidation("{$columna}2:{$columna}".(self::FILAS_MAXIMO + 1), $v);
        };
        if ($unidades->isNotEmpty()) {
            $desplegable('F', 'LISTAS!$A$2:$A$'.($unidades->count() + 1), 'Unidad de medida');
        }
        if ($grupos->isNotEmpty()) {
            $desplegable('H', 'LISTAS!$D$2:$D$'.($grupos->count() + 1), 'Grupo de material');
        }
        $libro->setActiveSheetIndex(0);

        return response()->streamDownload(function () use ($libro) {
            (new Xlsx($libro))->save('php://output');
        }, 'modelo-catalogo-materiales.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function importar(Request $request)
    {
        $empresaId = $this->empresaDelUsuario($request);

        $request->validate([
            'archivo' => ['required', 'file', 'max:5120', 'mimes:xlsx,xls,csv,txt'],
            'guardar' => ['nullable', 'boolean'],
        ], [
            'archivo.required' => 'Elige el archivo de Excel.',
            'archivo.max' => 'El archivo pesa demasiado (máximo 5 MB).',
            'archivo.mimes' => 'El archivo debe ser de Excel (.xlsx o .xls) o .csv.',
        ]);

        $leidas = $this->leer($request->file('archivo')->getRealPath());

        // Unidad por nombre o abreviatura y grupo por nombre, sin importar tildes ni mayúsculas.
        $unidades = [];
        foreach (UnidadMedida::where('empresa_id', $empresaId)->get() as $u) {
            $unidades[self::comparable($u->abreviatura)] ??= $u;
            $unidades[self::comparable($u->nombre)] = $u;
        }
        $grupos = GrupoMaterial::where('empresa_id', $empresaId)->get()->keyBy(fn ($g) => self::comparable($g->nombre));

        $deExcel = [];
        $filas = collect($leidas)->map(function ($l, $i) use ($unidades, $grupos, &$deExcel) {
            $unidad = $l['unidad'] === '' ? null : ($unidades[self::comparable($l['unidad'])] ?? null);
            $grupo = $l['grupo'] === '' ? null : ($grupos[self::comparable($l['grupo'])] ?? null);
            if ($l['unidad'] === '') {
                $deExcel["$i.unidad"] = 'Escribe la unidad de medida.';
            } elseif (! $unidad) {
                $deExcel["$i.unidad"] = "La unidad «{$l['unidad']}» no está en «Unidades de medida».";
            }
            if ($l['grupo'] === '') {
                $deExcel["$i.grupo"] = 'Escribe el grupo de material.';
            } elseif (! $grupo) {
                $deExcel["$i.grupo"] = "El grupo «{$l['grupo']}» no está en «Grupos de material».";
            }

            return ReglasMateriales::normalizar([
                'codigo' => $l['codigo'],
                'descripcion' => $l['descripcion'],
                'subcodigo' => $l['subcodigo'],
                'descripcion_especifica' => $l['descripcion_especifica'],
                'unidad_medida_id' => $unidad?->id,
                'marca' => $l['marca'],
                'grupo_material_id' => $grupo?->id,
            ]);
        });

        // Mismas reglas que la tabla; para unidad y grupo vale el mensaje del Excel.
        $errores = $this->reglas->errores($empresaId, $filas, collect());
        $porFila = [];
        foreach ($errores as $clave => $mensaje) {
            [$i, $campo] = explode('.', $clave, 2);
            $campo = ['unidad_medida_id' => 'unidad', 'grupo_material_id' => 'grupo'][$campo] ?? $campo;
            $porFila[$i][$campo] = $mensaje;
        }
        foreach ($deExcel as $clave => $mensaje) {
            [$i, $campo] = explode('.', $clave, 2);
            $porFila[$i][$campo] = $mensaje;
        }

        $respuesta = [
            'filas' => collect($leidas)->map(fn ($l, $i) => [
                'fila' => $l['fila'],
                'codigo' => $filas[$i]['codigo'],
                'descripcion' => $filas[$i]['descripcion'],
                'subcodigo' => $filas[$i]['subcodigo'],
                'descripcion_especifica' => $filas[$i]['descripcion_especifica'],
                'unidad' => $l['unidad'] === '' ? null : mb_strtoupper($l['unidad']),
                'marca' => $filas[$i]['marca'],
                'grupo' => $l['grupo'] === '' ? null : mb_strtoupper($l['grupo']),
                'errores' => (object) ($porFila[$i] ?? []),
            ])->values(),
            'total' => count($leidas),
            'con_errores' => count($porFila),
            'guardados' => 0,
        ];

        if (! $request->boolean('guardar')) {
            return response()->json($respuesta);
        }
        if ($porFila) {
            return response()->json(['message' => 'Hay filas con errores: corrígelas en el Excel y vuelve a subirlo. No se guardó nada.'] + $respuesta, 422);
        }

        $respuesta['guardados'] = $this->reglas->guardar($empresaId, $filas, collect())->count();

        return response()->json($respuesta);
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
            throw ValidationException::withMessages(['archivo' => ['No se pudo leer el archivo. ¿Es un Excel válido? Prueba con el «Modelo de Excel».']]);
        }

        $ultimaFila = $hoja->getHighestDataRow();
        $ultimaColumna = min(Coordinate::columnIndexFromString($hoja->getHighestDataColumn()), 30);
        $texto = fn ($c, $f) => trim((string) $hoja->getCell(Coordinate::stringFromColumnIndex($c).$f)->getFormattedValue());

        // Fila de títulos y qué columna es cada dato.
        $columnas = null;
        $filaTitulos = null;
        for ($f = 1; $f <= min(10, $ultimaFila); $f++) {
            $columnas = $this->columnas(array_map(fn ($c) => $texto($c, $f), range(1, $ultimaColumna)));
            if (isset($columnas['codigo'], $columnas['descripcion'])) {
                $filaTitulos = $f;
                break;
            }
        }
        if ($filaTitulos === null) {
            throw ValidationException::withMessages(['archivo' => ['No encontré los títulos «CÓDIGO» y «DESCRIPCIÓN PRINCIPAL». Usa el «Modelo de Excel».']]);
        }
        $faltan = array_keys(array_diff_key(['unidad' => 'UNIDAD DE MEDIDA', 'grupo' => 'GRUPO DE MATERIAL'], $columnas));
        if ($faltan) {
            $nombres = ['unidad' => '«UNIDAD DE MEDIDA»', 'grupo' => '«GRUPO DE MATERIAL»'];
            throw ValidationException::withMessages(['archivo' => ['Falta la columna '.implode(' y ', array_map(fn ($c) => $nombres[$c], $faltan)).'. Usa el «Modelo de Excel».']]);
        }

        $filas = [];
        for ($f = $filaTitulos + 1; $f <= $ultimaFila; $f++) {
            $fila = ['fila' => $f];
            foreach (['codigo', 'descripcion', 'subcodigo', 'descripcion_especifica', 'unidad', 'marca', 'grupo'] as $dato) {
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

    /**
     * Qué columna (número) es cada dato, por su título. Acepta los títulos de
     * la hoja del usuario: dos «CÓDIGO» (el 2.º es el subcódigo), «DESCRIPCIÓN
     * P(RINCIPAL)» / «DESCRIPCIÓN E(SPECÍFICA)», «UNIDAD...», «MARCA», «GRUPO...».
     */
    private function columnas(array $titulos): array
    {
        $col = [];
        $descripciones = [];
        foreach ($titulos as $i => $titulo) {
            $t = self::comparable($titulo);
            $n = $i + 1;
            if ($t === '') {
                continue;
            }
            if (str_starts_with($t, 'SUBCODIGO') || str_starts_with($t, 'SUB CODIGO') || str_starts_with($t, 'CODIGO ESPECIFICO')) {
                $col['subcodigo'] ??= $n;
            } elseif (str_starts_with($t, 'CODIGO')) {
                isset($col['codigo']) ? $col['subcodigo'] ??= $n : $col['codigo'] = $n;
            } elseif (str_starts_with($t, 'DESCRIPCION E')) {
                $col['descripcion_especifica'] ??= $n;
            } elseif (str_starts_with($t, 'DESCRIPCION')) {
                $descripciones[] = $n;
            } elseif (str_starts_with($t, 'UNIDAD')) {
                $col['unidad'] ??= $n;
            } elseif (str_starts_with($t, 'MARCA')) {
                $col['marca'] ??= $n;
            } elseif (str_starts_with($t, 'GRUPO')) {
                $col['grupo'] ??= $n;
            }
        }
        // «DESCRIPCIÓN P...» o la primera «DESCRIPCIÓN» es la principal; otra suelta, la específica.
        if ($descripciones) {
            $col['descripcion'] = array_shift($descripciones);
            if ($descripciones) {
                $col['descripcion_especifica'] ??= $descripciones[0];
            }
        }

        return $col;
    }

    /** Para comparar: sin tildes, en mayúsculas y con un solo espacio. */
    private static function comparable(?string $texto): string
    {
        return trim(preg_replace('/\s+/', ' ', mb_strtoupper(Str::ascii((string) $texto))));
    }

    private function empresaDelUsuario(Request $request): int
    {
        $empresaId = $request->user()->empresa_id;
        abort_if($empresaId === null, 403, 'Solo los usuarios de una empresa pueden subir materiales.');

        return $empresaId;
    }
}
