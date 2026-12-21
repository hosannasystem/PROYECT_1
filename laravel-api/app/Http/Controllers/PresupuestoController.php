<?php

namespace App\Http\Controllers;

use App\Models\CuentaEmpleado;
use App\Models\Presupuesto;
use App\Models\PresupuestoPartida;
use App\Models\Proyecto;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Throwable;

/**
 * «Presupuesto base» (hoja «Parte de administrador», formato S10), de cada
 * proyecto y de cada adicional.
 * - Empleados (/empleado/presupuestos): el residente de obra (su proyecto y
 *   sus adicionales) y el administrador corporativo (todos) lo ven, lo
 *   importan desde el Excel del S10, lo descargan y lo modifican (agregar,
 *   modificar y eliminar ítems).
 * - Gerente (/staff/presupuestos): solo ve y descarga.
 */
class PresupuestoController extends Controller
{
    public const FILAS_MAXIMO = 5000;

    /** Colores del S10 por nivel: 1 rojo, 2 azul, 3 fucsia; los demás, negro. */
    public const COLORES_NIVEL = [1 => 'FF0000', 2 => '0000FF', 3 => 'FF00FF'];

    /** Los proyectos y adicionales que puede ver (y si ya tienen presupuesto). */
    public function opciones(Request $request)
    {
        $proyectos = $this->proyectos($request);
        $con = Presupuesto::whereIn('proyecto_id', $proyectos->pluck('id'))->withCount('partidas')->get()->keyBy('proyecto_id');
        $padres = Proyecto::whereIn('id', $proyectos->pluck('proyecto_padre_id')->filter()->unique())->pluck('codigo', 'id');

        return response()->json([
            'proyectos' => $proyectos->map(fn (Proyecto $p) => self::proyecto($p, $padres[$p->proyecto_padre_id] ?? null) + [
                'tiene_presupuesto' => ($con[$p->id]->partidas_count ?? 0) > 0,
                'total' => $con[$p->id]->total ?? null,
            ])->values(),
            'puede_editar' => ! $request->user() instanceof User,
            'filas_maximo' => self::FILAS_MAXIMO,
        ]);
    }

    /** El presupuesto de un proyecto o adicional, con todas sus filas. */
    public function show(Request $request, Proyecto $proyecto)
    {
        $this->revisarAcceso($request, $proyecto);
        $presupuesto = Presupuesto::where('proyecto_id', $proyecto->id)->first();

        return response()->json($this->datos($request, $proyecto, $presupuesto));
    }

    /**
     * Guarda el presupuesto tal como queda en la pantalla: cabecera y TODAS
     * las filas (id si ya existía, item, descripcion, centro_costo, unidad,
     * metrado, precio). Las que no vienen se quitan.
     */
    public function update(Request $request, Proyecto $proyecto)
    {
        $editor = $this->editor($request, $proyecto);
        $request->validate([
            'cabecera' => ['nullable', 'array'],
            'filas' => ['present', 'array', 'max:'.self::FILAS_MAXIMO],
            'filas.*' => ['array'],
        ], [
            'filas.max' => 'El presupuesto puede tener hasta '.self::FILAS_MAXIMO.' filas.',
        ]);
        $filas = array_map(fn ($f) => array_intersect_key($f, array_flip(['id', 'item', 'descripcion', 'centro_costo', 'unidad', 'metrado', 'precio'])), $request->input('filas', []));
        $presupuesto = Presupuesto::guardar($editor, $proyecto, $request->input('cabecera', []), $filas);

        return response()->json($this->datos($request, $proyecto, $presupuesto));
    }

    /**
     * «Importar Excel para presupuesto base». Lee el Excel (el del S10 con la
     * columna CENTRO DE COSTO, o el que se descarga de aquí). Sin `guardar`
     * solo muestra cómo quedaría y sus errores; con `guardar=1` reemplaza
     * TODO el presupuesto por el del Excel (las partidas que ya existían
     * conservan su id por el ítem). Si hay un error no guarda nada.
     */
    public function importar(Request $request, Proyecto $proyecto)
    {
        $editor = $this->editor($request, $proyecto);
        $request->validate([
            'archivo' => ['required', 'file', 'max:10240', 'mimes:xlsx,xls,csv,txt'],
            'guardar' => ['nullable', 'boolean'],
        ], [
            'archivo.required' => 'Elige el archivo de Excel.',
            'archivo.max' => 'El archivo pesa demasiado (máximo 10 MB).',
            'archivo.mimes' => 'El archivo debe ser de Excel (.xlsx o .xls) o .csv.',
        ]);
        ['cabecera' => $cabExcel, 'filas' => $leidas, 'omitidas' => $omitidas] = $this->leer($request->file('archivo')->getRealPath());

        // La cabecera que no trae el Excel se mantiene como estaba.
        $actual = Presupuesto::where('proyecto_id', $proyecto->id)->first();
        $cabecera = [];
        foreach (array_keys(Presupuesto::CABECERA) as $c) {
            $cabecera[$c] = $cabExcel[$c] ?? $actual?->{$c};
        }

        $errores = [];
        $revisado = null;
        try {
            $revisado = Presupuesto::revisar($cabecera, $leidas);
        } catch (ValidationException $e) {
            foreach ($e->errors() as $clave => $mensajes) {
                $partes = explode('.', $clave, 3);
                if ($partes[0] === 'filas' && isset($partes[2])) {
                    $errores[(int) $partes[1] - 1][$partes[2]] = $mensajes[0];
                } else {
                    $errores['cabecera'][] = $mensajes[0];
                }
            }
        }

        // Cómo se verá cada fila: con parcial si todo está bien; si no, tal como vino, con sus errores.
        if ($revisado) {
            $filas = array_map(fn ($f) => self::filaVista($f) + ['errores' => (object) []], $revisado['filas']);
        } else {
            $filas = array_map(fn ($l, $i) => [
                'fila' => $l['fila'], 'item' => $l['item'], 'descripcion' => $l['descripcion'], 'centro_costo' => $l['centro_costo'],
                'unidad' => $l['unidad'], 'metrado' => is_scalar($l['metrado']) ? (string) $l['metrado'] : null,
                'precio' => is_scalar($l['precio']) ? (string) $l['precio'] : null,
                'parcial' => null, 'nivel' => substr_count((string) $l['item'], '.') + 1, 'es_titulo' => false,
                'errores' => (object) ($errores[$i] ?? []),
            ], $leidas, array_keys($leidas));
        }
        $itemsExcel = array_flip(array_column($revisado['filas'] ?? [], 'item'));
        $existentes = $actual ? $actual->partidas()->pluck('item') : collect();
        $respuesta = [
            'cabecera' => $revisado['cabecera'] ?? $cabecera,
            'errores_cabecera' => $errores['cabecera'] ?? [],
            'filas' => $filas,
            'total_filas' => count($leidas),
            'con_errores' => count(array_filter(array_keys($errores), 'is_int')) + (isset($errores['cabecera']) ? 1 : 0),
            'total' => $revisado['total'] ?? null,
            'omitidas' => $omitidas,
            // Lo que pasará con el presupuesto que ya existe.
            'existentes' => $existentes->count(),
            'se_quitan' => $revisado ? $existentes->reject(fn ($i) => isset($itemsExcel[$i]))->count() : null,
            'guardado' => false,
        ];

        if (! $request->boolean('guardar')) {
            return response()->json($respuesta);
        }
        if ($respuesta['con_errores']) {
            return response()->json(['message' => 'El Excel tiene errores: corrígelos y vuelve a subirlo. No se guardó nada.'] + $respuesta, 422);
        }
        $presupuesto = Presupuesto::guardar($editor, $proyecto, $cabecera, $leidas);
        $respuesta['guardado'] = true;
        $respuesta['presupuesto'] = $this->datos($request, $proyecto, $presupuesto);

        return response()->json($respuesta);
    }

    /** El presupuesto en Excel (mismo formato que se puede volver a importar). */
    public function excel(Request $request, Proyecto $proyecto)
    {
        $this->revisarAcceso($request, $proyecto);
        $presupuesto = Presupuesto::where('proyecto_id', $proyecto->id)->first();

        return $this->descargar($presupuesto, $presupuesto?->partidas()->get() ?? collect(), 'presupuesto-'.Str::slug($proyecto->codigo).'.xlsx');
    }

    /** El modelo vacío, para llenarlo a mano. */
    public function modelo()
    {
        return $this->descargar(null, collect(), 'modelo-presupuesto.xlsx');
    }

    // ───────────────────────── Excel ─────────────────────────

    /** Títulos de la tabla (como la hoja). */
    private const TITULOS = ['CENTRO DE COSTO', 'Item', 'Descripción', 'Und.', 'Metrado', 'Precio S/.', 'Parcial S/.'];

    /** @param  Collection<int, PresupuestoPartida>  $partidas */
    private function descargar(?Presupuesto $p, Collection $partidas, string $nombre)
    {
        $libro = new Spreadsheet;
        $hoja = $libro->getActiveSheet();
        $hoja->setTitle('Presupuesto');
        $hoja->setCellValue('C1', 'Presupuesto');
        $hoja->getStyle('C1')->getFont()->setBold(true)->setSize(14);
        $cab = [
            3 => ['Presupuesto', $p?->codigo, $p?->nombre],
            4 => ['Subpresupuesto', $p?->subpresupuesto_codigo, $p?->subpresupuesto_nombre],
            5 => ['Cliente', $p?->cliente, null],
            6 => ['Lugar', $p?->lugar, null],
        ];
        foreach ($cab as $f => [$titulo, $valor, $extra]) {
            $hoja->setCellValue("B$f", $titulo);
            $hoja->setCellValueExplicit("C$f", (string) $valor, DataType::TYPE_STRING);
            if ($extra !== null) {
                $hoja->setCellValue("D$f", $extra);
            }
        }
        $hoja->getStyle('C3:D6')->getFont()->setBold(true);

        $ft = 8;
        $hoja->fromArray(self::TITULOS, null, "A$ft");
        $hoja->getStyle("A$ft:G$ft")->applyFromArray([
            'font' => ['bold' => true],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F2F2F2']],
        ]);
        $f = $ft;
        foreach ($partidas as $pt) {
            $f++;
            $hoja->setCellValueExplicit("A$f", (string) $pt->centro_costo, DataType::TYPE_STRING);
            $hoja->setCellValueExplicit("B$f", $pt->item, DataType::TYPE_STRING);
            $hoja->setCellValue("C$f", str_repeat('  ', max(0, $pt->nivel - 1)).$pt->descripcion);
            $hoja->setCellValue("D$f", $pt->unidad);
            if ($pt->metrado !== null) {
                $hoja->setCellValue("E$f", (float) $pt->metrado);
            }
            if ($pt->precio !== null) {
                $hoja->setCellValue("F$f", (float) $pt->precio);
            }
            $hoja->setCellValue("G$f", (float) $pt->parcial);
            if ($color = self::COLORES_NIVEL[$pt->nivel] ?? null) {
                $hoja->getStyle("B$f:G$f")->getFont()->getColor()->setRGB($color);
            }
            if ($pt->es_titulo) {
                $hoja->getStyle("B$f:G$f")->getFont()->setBold(true);
            }
        }
        $ultima = max($f, $ft + 1);
        $hoja->getStyle('A'.($ft + 1).":B$ultima")->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
        $hoja->getStyle('E'.($ft + 1).":F$ultima")->getNumberFormat()->setFormatCode('#,##0.00##');
        $hoja->getStyle('G'.($ft + 1).":G$ultima")->getNumberFormat()->setFormatCode('#,##0.00');
        if ($partidas->isNotEmpty()) {
            $hoja->getStyle("A$ft:G$f")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
            $f += 2;
            $hoja->setCellValue("C$f", 'TOTAL');
            $hoja->setCellValue("G$f", (float) ($p?->total ?? 0));
            $hoja->getStyle("C$f:G$f")->getFont()->setBold(true);
            $hoja->getStyle("G$f")->getNumberFormat()->setFormatCode('#,##0.00');
        }
        foreach (['A' => 16, 'B' => 14, 'C' => 70, 'D' => 8, 'E' => 12, 'F' => 12, 'G' => 15] as $col => $ancho) {
            $hoja->getColumnDimension($col)->setWidth($ancho);
        }
        $hoja->freezePane('A'.($ft + 1));

        return response()->streamDownload(function () use ($libro) {
            (new Xlsx($libro))->save('php://output');
        }, $nombre, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    /**
     * Lee la primera hoja: busca la fila de títulos (ITEM y DESCRIPCIÓN) en
     * las primeras 40, la cabecera del S10 encima (Presupuesto,
     * Subpresupuesto, Cliente, Lugar) y las filas debajo. Las filas sin
     * ítem que tienen algo escrito (por ejemplo «COSTO DIRECTO» o «TOTAL»)
     * no se importan: se avisan como omitidas.
     *
     * @return array{cabecera: array<string, string>, filas: array<int, array<string, mixed>>, omitidas: array<int, array{fila: int, texto: string}>}
     */
    private function leer(string $ruta): array
    {
        try {
            $hoja = IOFactory::load($ruta)->getSheet(0);
        } catch (Throwable) {
            throw ValidationException::withMessages(['archivo' => ['No se pudo leer el archivo. ¿Es un Excel válido?']]);
        }
        $ultimaFila = $hoja->getHighestDataRow();
        $ultimaColumna = min(Coordinate::columnIndexFromString($hoja->getHighestDataColumn()), 40);
        $celda = fn ($c, $f) => $hoja->getCell(Coordinate::stringFromColumnIndex($c).$f);
        $texto = fn ($c, $f) => trim(preg_replace('/\s+/u', ' ', (string) $celda($c, $f)->getFormattedValue()));

        $columnas = null;
        $filaTitulos = null;
        for ($f = 1; $f <= min(40, $ultimaFila); $f++) {
            $col = $this->columnas(array_map(fn ($c) => $texto($c, $f), range(1, $ultimaColumna)));
            if (isset($col['item'], $col['descripcion'])) {
                $columnas = $col;
                $filaTitulos = $f;
                break;
            }
        }
        if ($filaTitulos === null) {
            throw ValidationException::withMessages(['archivo' => ['No encontré la fila de títulos con «Item» y «Descripción». Revisa el Excel o descarga el modelo.']]);
        }

        // Cabecera: «Presupuesto 0301081 NOMBRE…», «Subpresupuesto 001 NOMBRE», «Cliente …», «Lugar …».
        $cabecera = [];
        for ($f = 1; $f < $filaTitulos; $f++) {
            $valores = array_map(fn ($c) => $texto($c, $f), range(1, $ultimaColumna));
            foreach ($valores as $i => $v) {
                $clave = self::comparable($v);
                if (! in_array($clave, ['PRESUPUESTO', 'SUBPRESUPUESTO', 'CLIENTE', 'LUGAR'], true)) {
                    continue;
                }
                $resto = array_values(array_filter(array_slice($valores, $i + 1), fn ($x) => $x !== ''));
                if (! $resto) {
                    continue; // el título grande «Presupuesto» suelto
                }
                $resto = array_map(fn ($x) => ltrim($x, "'`´"), $resto);
                if ($clave === 'PRESUPUESTO' || $clave === 'SUBPRESUPUESTO') {
                    $pre = $clave === 'PRESUPUESTO' ? '' : 'subpresupuesto_';
                    $cabecera[$pre.'codigo'] ??= array_shift($resto);
                    if ($resto) {
                        $cabecera[$pre.'nombre'] ??= implode(' ', $resto);
                    }
                } else {
                    $cabecera[strtolower($clave)] ??= implode(' ', $resto);
                }
                break;
            }
        }
        $cabecera = array_filter($cabecera, fn ($v) => $v !== null && $v !== '');
        foreach (Presupuesto::CABECERA as $c => $max) {
            if (isset($cabecera[$c])) {
                $cabecera[$c] = mb_substr($cabecera[$c], 0, $max);
            }
        }

        $filas = [];
        $omitidas = [];
        for ($f = $filaTitulos + 1; $f <= $ultimaFila; $f++) {
            $item = isset($columnas['item']) ? $texto($columnas['item'], $f) : '';
            $leida = [
                'fila' => $f,
                'item' => ltrim($item, "'`´ "),
                'descripcion' => $texto($columnas['descripcion'], $f),
                'centro_costo' => isset($columnas['centro_costo']) ? ltrim($texto($columnas['centro_costo'], $f), "'`´ ") : '',
                'unidad' => isset($columnas['unidad']) ? $texto($columnas['unidad'], $f) : '',
                'metrado' => isset($columnas['metrado']) ? self::numero($celda($columnas['metrado'], $f)) : null,
                'precio' => isset($columnas['precio']) ? self::numero($celda($columnas['precio'], $f)) : null,
            ];
            if ($leida['item'] === '') {
                $resto = trim(implode(' ', array_filter([$leida['centro_costo'], $leida['descripcion'], $leida['unidad'], $leida['metrado'], $leida['precio']], fn ($x) => $x !== null && $x !== '')));
                if ($resto !== '') {
                    $omitidas[] = ['fila' => $f, 'texto' => mb_substr($resto, 0, 120)];
                }

                continue;
            }
            $filas[] = $leida;
            if (count($filas) > self::FILAS_MAXIMO) {
                throw ValidationException::withMessages(['archivo' => ['El Excel tiene más de '.self::FILAS_MAXIMO.' filas de presupuesto.']]);
            }
        }
        if (! $filas) {
            throw ValidationException::withMessages(['archivo' => ['El Excel no tiene filas con ítem debajo de los títulos.']]);
        }

        return ['cabecera' => $cabecera, 'filas' => $filas, 'omitidas' => $omitidas];
    }

    /** Qué columna (número) es cada dato, por su título. */
    private function columnas(array $titulos): array
    {
        $col = [];
        foreach ($titulos as $i => $titulo) {
            $t = self::comparable($titulo);
            $n = $i + 1;
            if ($t === '') {
                continue;
            }
            if (str_starts_with($t, 'CENTRO') || in_array($t, ['CC', 'C.C.', 'C. COSTO', 'C.COSTO'], true)) {
                $col['centro_costo'] ??= $n;
            } elseif (str_starts_with($t, 'ITEM')) {
                $col['item'] ??= $n;
            } elseif (str_starts_with($t, 'DESCRIPCION') || $t === 'PARTIDA') {
                $col['descripcion'] ??= $n;
            } elseif (str_starts_with($t, 'UND') || str_starts_with($t, 'UNIDAD') || $t === 'UM' || $t === 'U.M.') {
                $col['unidad'] ??= $n;
            } elseif (str_starts_with($t, 'METRADO') || str_starts_with($t, 'CANTIDAD')) {
                $col['metrado'] ??= $n;
            } elseif (str_starts_with($t, 'PRECIO') || str_starts_with($t, 'P.U') || str_starts_with($t, 'COSTO UNITARIO')) {
                $col['precio'] ??= $n;
            }
        }

        return $col;
    }

    /**
     * Un número de una celda: el valor numérico si lo es; si es texto, sin
     * comas de miles («1,234.50» → «1234.50»). Lo demás va tal cual para que
     * la revisión diga que no es un número.
     */
    private static function numero($celda): float|string|null
    {
        try {
            $v = $celda->getCalculatedValue();
        } catch (Throwable) {
            $v = $celda->getValue();
        }
        if ($v === null || $v === '') {
            return null;
        }
        if (is_int($v) || is_float($v)) {
            return (float) $v;
        }
        $t = trim(str_replace([' ', "\u{A0}", 'S/.', 'S/'], '', (string) $v));
        if (preg_match('/^\d{1,3}(,\d{3})+(\.\d+)?$/', $t)) {
            $t = str_replace(',', '', $t);
        }

        return $t === '' ? null : $t;
    }

    private static function comparable(?string $texto): string
    {
        return trim(preg_replace('/\s+/', ' ', mb_strtoupper(Str::ascii((string) $texto))));
    }

    // ───────────────────────── Ayudas ─────────────────────────

    /** @return Collection<int, Proyecto> */
    private function proyectos(Request $request): Collection
    {
        $actor = $request->user();
        if ($actor instanceof CuentaEmpleado) {
            return Presupuesto::proyectosEditables($actor);
        }

        return Proyecto::visiblesPara($actor)
            ->orderByRaw('COALESCE(proyecto_padre_id, id)')->orderByRaw('proyecto_padre_id IS NOT NULL')->orderBy('codigo')->get();
    }

    /** Gerente: los de su empresa; empleado: solo si puede modificarlo. */
    private function revisarAcceso(Request $request, Proyecto $proyecto): void
    {
        $actor = $request->user();
        if ($actor instanceof CuentaEmpleado) {
            abort_unless(Presupuesto::editor($actor, $proyecto), 403, 'Solo el residente de obra de ese proyecto o el administrador corporativo ven su presupuesto.');
        } else {
            abort_unless($proyecto->esVisiblePara($actor), 404);
        }
    }

    private function editor(Request $request, Proyecto $proyecto)
    {
        $actor = $request->user();
        abort_unless($actor instanceof CuentaEmpleado, 403, 'El gerente solo puede ver el presupuesto.');
        $editor = Presupuesto::editor($actor, $proyecto);
        abort_unless($editor, 403, 'Solo el residente de obra de ese proyecto o el administrador corporativo pueden modificar su presupuesto.');

        return $editor;
    }

    private function datos(Request $request, Proyecto $proyecto, ?Presupuesto $p): array
    {
        $padre = $proyecto->proyecto_padre_id ? Proyecto::whereKey($proyecto->proyecto_padre_id)->value('codigo') : null;

        return [
            'proyecto' => self::proyecto($proyecto, $padre),
            'presupuesto' => $p ? array_merge($p->only(array_keys(Presupuesto::CABECERA)), [
                'id' => $p->id,
                'total' => $p->total,
                'actualizado_nombre' => $p->actualizado_nombre,
                'actualizado_en' => $p->updated_at?->toIso8601String(),
            ]) : null,
            'partidas' => $p ? $p->partidas()->get()->map(fn (PresupuestoPartida $pt) => ['id' => $pt->id] + self::filaVista($pt->toArray()))->values() : [],
            'puede_editar' => $request->user() instanceof CuentaEmpleado,
        ];
    }

    private static function filaVista(array $f): array
    {
        return [
            'fila' => $f['fila'] ?? null,
            'item' => $f['item'],
            'nivel' => (int) $f['nivel'],
            'es_titulo' => (bool) $f['es_titulo'],
            'descripcion' => $f['descripcion'],
            'centro_costo' => $f['centro_costo'],
            'unidad' => $f['unidad'],
            'metrado' => $f['metrado'],
            'precio' => $f['precio'],
            'parcial' => $f['parcial'],
        ];
    }

    public static function proyecto(Proyecto $p, ?string $padreCodigo): array
    {
        return [
            'id' => $p->id,
            'codigo' => $p->codigo,
            'nombre' => $p->nombre,
            'es_adicional' => $p->esAdicional(),
            'padre_codigo' => $padreCodigo,
        ];
    }
}
