<?php

namespace App\Http\Controllers;

use App\Models\EstadoPersonal;
use App\Models\FichaTrabajador;
use App\Models\Proyecto;
use App\Models\RrhhCategoria;
use App\Models\RrhhConfiguracion;
use App\Models\Trabajador;
use App\Models\User;
use App\Models\ValeSalida;
use App\Services\AccesoTrabajadores;
use App\Services\PendientesTrabajador;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Throwable;

/**
 * «Trabajadores de obra» de cada proyecto.
 * - Empleado con el módulo Recursos Humanos (/empleado/trabajadores): los
 *   registra, corrige, pasa a inactivo, borra (si no se usan) y sube Excel.
 * - Gerente (/staff/trabajadores): solo ve y descarga.
 * Los adicionales usan la lista de su proyecto, así que solo se eligen
 * proyectos principales.
 */
class TrabajadorController extends Controller
{
    public function opciones(Request $request)
    {
        $acceso = AccesoTrabajadores::de($request->user());
        $proyectos = $acceso->ver;
        // Los empleados sin Recursos Humanos ni Administración no entran (el gerente siempre).
        abort_if($proyectos->isEmpty() && ! $request->user() instanceof User, 403, 'Esta pantalla es de Recursos Humanos y de los administradores.');
        $cuentas = Trabajador::whereIn('proyecto_id', $proyectos->pluck('id'))
            ->selectRaw('proyecto_id, COUNT(*) AS total, COUNT(*) FILTER (WHERE activo) AS activos')
            ->groupBy('proyecto_id')->get()->keyBy('proyecto_id');
        $adicionales = Proyecto::whereIn('proyecto_padre_id', $proyectos->pluck('id'))->get(['id', 'codigo', 'proyecto_padre_id'])->groupBy('proyecto_padre_id');

        return response()->json([
            'proyectos' => $proyectos->map(fn (Proyecto $p) => [
                'id' => $p->id,
                'codigo' => $p->codigo,
                'nombre' => $p->nombre,
                'adicionales' => ($adicionales[$p->id] ?? collect())->pluck('codigo')->values(),
                'total' => (int) ($cuentas[$p->id]->total ?? 0),
                'activos' => (int) ($cuentas[$p->id]->activos ?? 0),
                'puede_editar' => $acceso->puedeEditar($p),
            ])->values(),
            // Edita la lista de algún proyecto (los administradores y el gerente solo ven).
            'puede_editar' => $acceso->editaAlguno(),
            've_remuneracion' => $acceso->veRemuneracion,
            // Listas para los datos del tareo (los turnos vienen con cada proyecto en index).
            'regimenes' => collect(FichaTrabajador::REGIMENES)->map(fn ($t, $v) => ['valor' => $v, 'texto' => $t])->values(),
            'tipos' => collect(Trabajador::TIPOS)->map(fn ($t, $v) => ['valor' => $v, 'texto' => $t])->values(),
            'categorias' => RrhhConfiguracion::categorias($request->user()->empresa_id),
            'cargos' => RrhhConfiguracion::cargos($request->user()->empresa_id),
            'roosters' => RrhhConfiguracion::roosters($request->user()->empresa_id),
            // Quiénes usan «Estado de personal».
            'operadores' => collect(EstadoPersonal::TIPOS_OPERADOR)->map(fn ($t, $v) => ['valor' => $v, 'texto' => $t])->values(),
        ]);
    }

    public function index(Request $request)
    {
        $lista = $this->lista($request, (int) $request->query('proyecto_id'));
        $trabajadores = Trabajador::where('proyecto_id', $lista->id)->orderByRaw("CASE WHEN codigo ~ '^N[0-9]+$' THEN 0 ELSE 1 END")
            ->orderByRaw("CASE WHEN codigo ~ '^N[0-9]+$' THEN CAST(SUBSTRING(codigo FROM 2) AS INTEGER) END")->orderBy('codigo')->get();
        // Herramientas que cada uno tiene en su poder (vales de salida retornables).
        $pend = PendientesTrabajador::totalesPorTrabajador($lista->empresa_id, $trabajadores->pluck('id')->all());
        // Estado de la ficha de cada uno (se une por DNI).
        $fichas = FichaTrabajador::where('empresa_id', $lista->empresa_id)->whereIn('numero_documento', $trabajadores->pluck('dni')->filter())->withCount('fechasInduccion')->get()->keyBy('numero_documento');

        return response()->json([
            'proyecto' => ['id' => $lista->id, 'codigo' => $lista->codigo, 'nombre' => $lista->nombre],
            'data' => $trabajadores->map(fn (Trabajador $t) => $t->paraLista() + [
                'por_devolver' => $pend[$t->id]['tiene'] ?? 0,
                'herramientas_vencidas' => $pend[$t->id]['vencidas'] ?? 0,
                'ficha' => FichaTrabajador::estadoDe($t->dni ? ($fichas[$t->dni] ?? null) : null, (bool) $t->dni),
                'revision' => $t->dni ? ($fichas[$t->dni]->revision_estado ?? null) : null,
                // Inducción: cuántas áreas ya tienen fecha (de 5); sin ficha = null.
                'induccion' => $t->dni && isset($fichas[$t->dni]) ? $fichas[$t->dni]->fechas_induccion_count : null,
            ])->values(),
            'siguiente_codigo' => Trabajador::siguienteCodigo($lista->id),
            'turnos' => RrhhConfiguracion::turnos($lista->id),
            'puede_editar' => AccesoTrabajadores::de($request->user())->puedeEditar($lista),
        ]);
    }

    public function store(Request $request)
    {
        $lista = $this->lista($request, (int) $request->input('proyecto_id'), true);
        $t = DB::transaction(fn () => Trabajador::guardar(null, $lista, $request->only(['codigo', 'nombre_completo', 'dni', 'cargo', ...Trabajador::CAMPOS_TAREO]), $this->quien($request, $lista)));

        return response()->json(['message' => "Trabajador {$t->codigo} registrado.", 'data' => $t->paraLista()], 201);
    }

    public function update(Request $request, Trabajador $trabajador)
    {
        abort_unless($trabajador->empresa_id === $request->user()->empresa_id, 404);
        $lista = $this->lista($request, $trabajador->proyecto_id, true);
        $request->validate(['activo' => ['sometimes', 'boolean']]);
        $t = DB::transaction(fn () => Trabajador::guardar($trabajador, $lista, $request->only(['codigo', 'nombre_completo', 'dni', 'cargo', 'activo', ...Trabajador::CAMPOS_TAREO]), $this->quien($request, $lista)));

        // Al pasarlo a inactivo se permite, pero se avisa si aún tiene herramientas.
        $pend = PendientesTrabajador::totalesPorTrabajador($t->empresa_id, [$t->id])[$t->id] ?? [];
        $tiene = $pend['tiene'] ?? 0;
        $aviso = ! $t->activo && $tiene > 0
            ? ' OJO: todavía tiene '.rtrim(rtrim(number_format($tiene, 3, '.', ''), '0'), '.').' herramienta(s) por devolver al almacén.' : '';

        return response()->json(['message' => 'Trabajador guardado.'.$aviso, 'data' => $t->paraLista() + [
            'por_devolver' => $tiene,
            'herramientas_vencidas' => $pend['vencidas'] ?? 0,
        ]]);
    }

    /** Las herramientas que ese trabajador tiene en su poder (vales de salida retornables). */
    public function porDevolver(Request $request, Trabajador $trabajador)
    {
        abort_unless($trabajador->empresa_id === $request->user()->empresa_id, 404);
        $this->lista($request, $trabajador->proyecto_id);
        $request->validate(PendientesTrabajador::REGLAS);

        return response()->json(PendientesTrabajador::respuesta(ValeSalida::where('empresa_id', $trabajador->empresa_id), $request, [$trabajador->id]));
    }

    public function destroy(Request $request, Trabajador $trabajador)
    {
        abort_unless($trabajador->empresa_id === $request->user()->empresa_id, 404);
        $this->lista($request, $trabajador->proyecto_id, true);
        abort_if($trabajador->enUso(), 409, 'Este trabajador ya figura en vales, en el estado de personal, en equipos o en pedidos de hospedaje: no se puede borrar. Pásalo a inactivo.');
        $trabajador->delete();

        return response()->json(['message' => 'Trabajador borrado.']);
    }

    // ───────────────────────── Excel ─────────────────────────

    private const TITULOS = ['CÓDIGO', 'NOMBRES Y APELLIDOS', 'DNI', 'CARGO', 'ESTADO', 'RÉGIMEN', 'TIPO DE TRABAJADOR', 'CATEGORÍA'];

    /** Cómo se escribe el régimen en el Excel. */
    private const REGIMEN_EXCEL = ['regimen_comun' => 'RÉGIMEN COMÚN', 'construccion_civil' => 'CONSTRUCCIÓN CIVIL'];

    public function excel(Request $request)
    {
        $lista = $this->lista($request, (int) $request->query('proyecto_id'));
        $filas = Trabajador::where('proyecto_id', $lista->id)->get()
            ->sortBy(fn ($t) => preg_match('/^N(\d+)$/', $t->codigo, $m) ? sprintf('0%09d', $m[1]) : '1'.$t->codigo)->values();

        return $this->descargar("TRABAJADORES DE OBRA — {$lista->codigo} {$lista->nombre}", $filas, Str::slug("trabajadores-{$lista->codigo}").'.xlsx');
    }

    public function modelo()
    {
        return $this->descargar('TRABAJADORES DE OBRA (modelo: llena desde la fila 4; el código vacío toma el siguiente N)', collect(), 'modelo-trabajadores.xlsx');
    }

    private function descargar(string $titulo, Collection $filas, string $nombre)
    {
        $libro = new Spreadsheet;
        $hoja = $libro->getActiveSheet();
        $hoja->setTitle('Trabajadores');
        $categorias = RrhhCategoria::whereIn('id', $filas->pluck('rrhh_categoria_id')->filter())->pluck('nombre', 'id');
        $hoja->setCellValue('A1', $titulo);
        $hoja->getStyle('A1')->getFont()->setBold(true)->setSize(13);
        foreach (self::TITULOS as $i => $t) {
            $hoja->setCellValue(Coordinate::stringFromColumnIndex($i + 1).'3', $t);
        }
        $hoja->getStyle('A3:H3')->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $hoja->getStyle('A3:H3')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('0B1F5C');
        $f = 3;
        foreach ($filas as $t) {
            $f++;
            $hoja->setCellValueExplicit("A$f", $t->codigo, DataType::TYPE_STRING);
            $hoja->setCellValue("B$f", $t->nombre_completo);
            if ($t->dni) {
                $hoja->setCellValueExplicit("C$f", $t->dni, DataType::TYPE_STRING);
            }
            $hoja->setCellValue("D$f", $t->cargo);
            $hoja->setCellValue("E$f", $t->activo ? 'ACTIVO' : 'INACTIVO');
            $hoja->setCellValue("F$f", self::REGIMEN_EXCEL[$t->regimen] ?? '');
            $hoja->setCellValue("G$f", $t->tipo_trabajador ? mb_strtoupper(Trabajador::TIPOS[$t->tipo_trabajador]) : '');
            $hoja->setCellValue("H$f", $categorias[$t->rrhh_categoria_id] ?? '');
        }
        $hoja->getStyle('A4:C'.max($f, 200))->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
        $hoja->getStyle("A3:H$f")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        foreach (['A' => 10, 'B' => 45, 'C' => 12, 'D' => 25, 'E' => 12, 'F' => 22, 'G' => 20, 'H' => 16] as $col => $ancho) {
            $hoja->getColumnDimension($col)->setWidth($ancho);
        }
        $hoja->freezePane('A4');

        return response()->streamDownload(function () use ($libro) {
            (new Xlsx($libro))->save('php://output');
        }, $nombre, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    /**
     * Sube trabajadores desde Excel (columnas por título: CÓDIGO, NOMBRES,
     * DNI, CARGO; ESTADO opcional). Si el código ya existe se corrige ese
     * trabajador; si no, es nuevo (código vacío = siguiente N). No se quita
     * a nadie. Sin guardar=1 solo devuelve la revisión; con errores no
     * guarda nada.
     */
    public function importar(Request $request)
    {
        $request->validate([
            'archivo' => ['required', 'file', 'mimes:xlsx,xls', 'max:5120'],
            'guardar' => ['nullable', 'boolean'],
        ], ['archivo.required' => 'Elige el archivo Excel.', 'archivo.mimes' => 'El archivo debe ser Excel (.xlsx o .xls).']);
        $lista = $this->lista($request, (int) $request->input('proyecto_id'), true);
        $leidas = $this->leer($request->file('archivo')->getRealPath());

        $existentes = Trabajador::where('proyecto_id', $lista->id)->get()->keyBy('codigo');
        $siguiente = (int) substr(Trabajador::siguienteCodigo($lista->id), 1);
        foreach ($leidas as $l) {
            if (preg_match('/^N(\d+)$/', mb_strtoupper($l['codigo']), $m)) {
                $siguiente = max($siguiente, (int) $m[1] + 1);
            }
        }
        $filas = [];
        $errores = [];
        $codigos = [];
        $dnis = [];
        foreach ($leidas as $l) {
            $pre = "Fila {$l['fila']}";
            $codigo = mb_strtoupper(str_replace(' ', '', $l['codigo']));
            $actual = $codigo !== '' ? $existentes->get($codigo) : null;
            if ($codigo === '') {
                $codigo = 'N'.str_pad((string) $siguiente++, 2, '0', STR_PAD_LEFT);
            }
            // Repetidos dentro del mismo Excel (se avisan aunque la fila tenga otros errores).
            $repetida = false;
            if (isset($codigos[$codigo])) {
                $errores[] = "$pre: el código $codigo ya está en la fila {$codigos[$codigo]}.";
                $repetida = true;
            }
            $codigos[$codigo] ??= $l['fila'];
            $dni = trim($l['dni']);
            if ($dni !== '') {
                if (isset($dnis[$dni])) {
                    $errores[] = "$pre: el DNI $dni ya está en la fila {$dnis[$dni]}.";
                    $repetida = true;
                }
                $dnis[$dni] ??= $l['fila'];
            }
            try {
                $limpio = Trabajador::limpiar(['codigo' => $codigo] + $l, $lista->id, $actual?->id, '', $pre);
            } catch (ValidationException $e) {
                foreach ($e->errors() as $msgs) {
                    $errores[] = $msgs[0];
                }

                continue;
            }
            if ($repetida) {
                continue;
            }
            // Régimen, tipo y categoría: vacíos = no se cambian.
            $extra = [];
            try {
                $extra = $this->tareoDeExcel($l, $lista, $actual, $pre);
            } catch (ValidationException $e) {
                foreach ($e->errors() as $msgs) {
                    array_push($errores, ...(array) $msgs);
                }

                continue;
            }
            $activo = $l['estado'] === '' ? ($actual?->activo ?? true) : ! str_starts_with(mb_strtoupper(Str::ascii($l['estado'])), 'INACT');
            $igual = $actual && $actual->nombre_completo === $limpio['nombre_completo'] && $actual->dni === $limpio['dni']
                && $actual->cargo === $limpio['cargo'] && $actual->activo === $activo
                && collect($extra)->every(fn ($v, $k) => $v == $actual->$k);
            $filas[] = $limpio + $extra + ['fila' => $l['fila'], 'activo' => $activo, 'id' => $actual?->id, 'accion' => ! $actual ? 'nuevo' : ($igual ? 'igual' : 'corrige')];
        }
        $resumen = collect($filas)->countBy('accion');
        $respuesta = [
            'filas' => $filas,
            'errores' => $errores,
            'nuevos' => $resumen['nuevo'] ?? 0,
            'corrige' => $resumen['corrige'] ?? 0,
            'iguales' => $resumen['igual'] ?? 0,
        ];
        if (! $request->boolean('guardar')) {
            return response()->json($respuesta);
        }
        if ($errores) {
            throw ValidationException::withMessages(['archivo' => $errores]);
        }
        $quien = $this->quien($request, $lista);
        DB::transaction(function () use ($filas, $lista, $quien) {
            foreach ($filas as $f) {
                if ($f['accion'] === 'igual') {
                    continue;
                }
                $t = $f['id'] ? Trabajador::lockForUpdate()->findOrFail($f['id']) : null;
                Trabajador::guardar($t, $lista, $f, $quien);
            }
        });

        return response()->json($respuesta + ['message' => "Listo: {$respuesta['nuevos']} nuevos y {$respuesta['corrige']} corregidos."]);
    }

    /** @return array<int, array{fila: int, codigo: string, nombre_completo: string, dni: string, cargo: string, estado: string}> */
    private function leer(string $ruta): array
    {
        try {
            $hoja = IOFactory::load($ruta)->getSheet(0);
        } catch (Throwable) {
            throw ValidationException::withMessages(['archivo' => ['No se pudo leer el archivo. ¿Es un Excel válido?']]);
        }
        $ultimaFila = $hoja->getHighestDataRow();
        $ultimaColumna = min(Coordinate::columnIndexFromString($hoja->getHighestDataColumn()), 30);
        $texto = fn ($c, $f) => trim(preg_replace('/\s+/u', ' ', (string) $hoja->getCell(Coordinate::stringFromColumnIndex($c).$f)->getFormattedValue()));

        $col = null;
        $filaTitulos = null;
        for ($f = 1; $f <= min(20, $ultimaFila); $f++) {
            $c = [];
            for ($i = 1; $i <= $ultimaColumna; $i++) {
                $t = mb_strtoupper(Str::ascii($texto($i, $f)));
                if (str_starts_with($t, 'COD')) {
                    $c['codigo'] ??= $i;
                } elseif (str_starts_with($t, 'NOMBRE') || str_starts_with($t, 'APELLIDO') || (str_starts_with($t, 'TRABAJADOR') && ! str_starts_with($t, 'TRABAJADORES DE OBRA'))) { // ese es el título de la hoja que descarga el sistema
                    $c['nombre_completo'] ??= $i;
                } elseif (str_starts_with($t, 'DNI') || str_starts_with($t, 'DOCUMENTO')) {
                    $c['dni'] ??= $i;
                } elseif (str_starts_with($t, 'CATEGORIA') && isset($c['cargo'])) {
                    // Con columna de CARGO aparte, CATEGORÍA es la de construcción civil.
                    $c['categoria'] ??= $i;
                } elseif (str_starts_with($t, 'CARGO') || str_starts_with($t, 'CATEGORIA') || str_starts_with($t, 'OCUPACION')) {
                    $c['cargo'] ??= $i;
                } elseif (str_starts_with($t, 'REGIMEN')) {
                    $c['regimen'] ??= $i;
                } elseif (str_starts_with($t, 'TIPO')) {
                    $c['tipo'] ??= $i;
                } elseif (str_starts_with($t, 'ESTADO')) {
                    $c['estado'] ??= $i;
                }
            }
            if (isset($c['nombre_completo'])) {
                $col = $c;
                $filaTitulos = $f;
                break;
            }
        }
        if ($filaTitulos === null) {
            throw ValidationException::withMessages(['archivo' => ['No encontré la fila de títulos con «Nombres y apellidos». Descarga el modelo.']]);
        }
        $filas = [];
        for ($f = $filaTitulos + 1; $f <= $ultimaFila; $f++) {
            $l = ['fila' => $f];
            foreach (['codigo', 'nombre_completo', 'dni', 'cargo', 'estado', 'regimen', 'tipo', 'categoria'] as $k) {
                $l[$k] = isset($col[$k]) ? ltrim($texto($col[$k], $f), "'`´ ") : '';
            }
            if ($l['codigo'] === '' && $l['nombre_completo'] === '' && $l['dni'] === '' && $l['cargo'] === '') {
                continue;
            }
            $filas[] = $l;
            if (count($filas) > Trabajador::MAXIMO_IMPORTAR) {
                throw ValidationException::withMessages(['archivo' => ['El Excel tiene más de '.Trabajador::MAXIMO_IMPORTAR.' trabajadores.']]);
            }
        }
        if (! $filas) {
            throw ValidationException::withMessages(['archivo' => ['El Excel no tiene trabajadores debajo de los títulos.']]);
        }

        return $filas;
    }

    /**
     * Régimen, tipo y categoría de una fila del Excel (solo los que vienen
     * escritos), revisados con las reglas del trabajador.
     */
    private function tareoDeExcel(array $l, Proyecto $lista, ?Trabajador $actual, string $pre): array
    {
        $d = [];
        $err = [];
        $ascii = fn ($v) => mb_strtoupper(Str::ascii(trim($v)));
        if (($v = $ascii($l['regimen'] ?? '')) !== '') {
            $d['regimen'] = str_contains($v, 'COMUN') ? 'regimen_comun' : (str_contains($v, 'CIVIL') || str_contains($v, 'CONSTRUC') || $v === 'RCC' ? 'construccion_civil' : null);
            if (! $d['regimen']) {
                $err[] = "$pre: el régimen es RÉGIMEN COMÚN o CONSTRUCCIÓN CIVIL.";
            }
        }
        if (($v = $ascii($l['tipo'] ?? '')) !== '') {
            $d['tipo_trabajador'] = str_starts_with($v, 'EMPLEADO') ? 'empleado' : (str_starts_with($v, 'OBRERO') ? 'obrero' : null);
            if (! $d['tipo_trabajador']) {
                $err[] = "$pre: el tipo de trabajador es EMPLEADO u OBRERO.";
            }
        }
        if (($v = mb_strtoupper(trim($l['categoria'] ?? ''))) !== '') {
            $d['rrhh_categoria_id'] = RrhhCategoria::where('empresa_id', $lista->empresa_id)->where('nombre', $v)->value('id');
            if (! $d['rrhh_categoria_id']) {
                $err[] = "$pre: la categoría «{$v}» no existe (revisa Configuración de RRHH).";
            }
        }
        if ($err) {
            throw ValidationException::withMessages(['archivo' => $err]);
        }

        return Trabajador::limpiarTareo($d, $lista->empresa_id, $lista->id, $actual, '', $pre);
    }

    // ───────────────────────── Ayudas ─────────────────────────

    /** @return Collection<int, Proyecto> */
    private function proyectos(Request $request): Collection
    {
        return AccesoTrabajadores::de($request->user())->ver;
    }

    /** El proyecto (principal) de la lista, revisando que pueda verla o cambiarla. */
    private function lista(Request $request, int $proyectoId, bool $editar = false): Proyecto
    {
        return AccesoTrabajadores::lista($request->user(), $proyectoId, $editar);
    }

    /** Con qué lugar de trabajo lo hizo (el de RR. HH. de ese proyecto o el corporativo). */
    private function quien(Request $request, Proyecto $lista)
    {
        $lugares = $request->user()->empleadosActivos()->whereHas('area', fn ($q) => $q->whereJsonContains('modulos', Trabajador::MODULO))->get();
        $adicionales = Proyecto::where('proyecto_padre_id', $lista->id)->pluck('id');

        return $lugares->first(fn ($e) => $e->proyecto_id === $lista->id)
            ?? $lugares->first(fn ($e) => $adicionales->contains($e->proyecto_id))
            ?? $lugares->first();
    }
}
