<?php

namespace App\Http\Controllers;

use App\Models\Apu;
use App\Models\ApuComplemento;
use App\Models\CuentaEmpleado;
use App\Models\Empleado;
use App\Models\Presupuesto;
use App\Models\PresupuestoCambio;
use App\Models\PresupuestoEliminado;
use App\Models\PresupuestoGasto;
use App\Models\PresupuestoPartida;
use App\Models\Proyecto;
use App\Services\ApusExcel;
use App\Services\ApusHoja;
use App\Services\ComprasInsumos;
use App\Services\HorasTym;
use App\Services\InsumosHoja;
use App\Services\InsumosPartida;
use App\Services\ModificatoriaHoja;
use App\Services\TymExcel;
use App\Services\TymHoja;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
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
 * - Empleados (/empleado/presupuestos): el residente de obra y Control de
 *   proyecto (su proyecto y sus adicionales), y el administrador y el Control
 *   de proyecto corporativos (todos) lo ven, lo
 *   importan desde el Excel del S10, lo descargan y lo modifican (agregar,
 *   modificar y eliminar ítems).
 * - Gerente (/staff/presupuestos): solo ve y descarga.
 */
class PresupuestoController extends Controller
{
    public const FILAS_MAXIMO = 5000;

    /** Partidas que lleva un modelo de APUs: más no entran en la memoria del servidor. */
    public const PARTIDAS_MODELO = 500;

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
                'conforme' => (bool) ($con[$p->id] ?? null)?->esConforme(),
                'total' => $con[$p->id]->total ?? null,
                'moneda' => $con[$p->id]->moneda ?? 'PEN',
                'contrato_proyecto' => Presupuesto::contratoDe($p),
            ])->values(),
            'filas_maximo' => self::FILAS_MAXIMO,
        ]);
    }

    /** El presupuesto de un proyecto o adicional, con todas sus filas. */
    public function show(Request $request, Proyecto $proyecto)
    {
        self::revisarAcceso($request, $proyecto);
        $presupuesto = Presupuesto::where('proyecto_id', $proyecto->id)->first();

        return response()->json($this->datos($request, $proyecto, $presupuesto));
    }

    /**
     * Guarda el presupuesto tal como queda en la pantalla: cabecera y TODAS
     * las filas (id si ya existía, item, descripcion, centro_costo, unidad,
     * metrado, precio). Las que no vienen se quitan. Con solo_cabecera = true
     * cambia solo los datos del presupuesto (también con la base fijada).
     */
    public function update(Request $request, Proyecto $proyecto)
    {
        $editor = self::editor($request, $proyecto);
        if ($request->boolean('solo_cabecera')) {
            $request->validate(['cabecera' => ['required', 'array']]);

            return response()->json($this->datos($request, $proyecto, Presupuesto::guardarCabecera($editor, $proyecto, $request->input('cabecera'))));
        }
        $request->validate([
            'cabecera' => ['nullable', 'array'],
            'filas' => ['present', 'array', 'max:'.self::FILAS_MAXIMO],
            'filas.*' => ['array'],
        ], [
            'filas.max' => 'El presupuesto puede tener hasta '.self::FILAS_MAXIMO.' filas.',
        ]);
        $filas = array_map(fn ($f) => array_intersect_key($f, array_flip(['id', 'item', 'descripcion', 'centro_costo', 'unidad', 'metrado', 'precio', ...Presupuesto::FACTORES])), $request->input('filas', []));
        $presupuesto = Presupuesto::guardar($editor, $proyecto, $request->input('cabecera', []), $filas);

        return response()->json($this->datos($request, $proyecto, $presupuesto));
    }

    /** «Eliminar todo el presupuesto»: pide el código del proyecto, el motivo y el total que se veía. */
    public function eliminar(Request $request, Proyecto $proyecto)
    {
        $editor = self::editor($request, $proyecto);
        $datos = $request->validate(['codigo' => ['required', 'string'], 'motivo' => ['nullable', 'string'], 'total' => ['required', 'decimal:0,2']],
            ['codigo.required' => 'Escribe el código del proyecto para confirmar.']);
        if (mb_strtoupper(trim($datos['codigo'])) !== mb_strtoupper($proyecto->codigo)) {
            throw ValidationException::withMessages(['codigo' => ['El código no es el de este proyecto.']]);
        }
        Presupuesto::eliminarTodo($editor, Presupuesto::where('proyecto_id', $proyecto->id)->firstOrFail(), $datos['motivo'] ?? null, (string) $datos['total']);

        return response()->json($this->datos($request, $proyecto, null));
    }

    /** «Dar conformidad» (con gastos=1, también a los gastos generales): las áreas ya pueden usarlo, y desde aquí cada cambio lleva motivo y queda en el historial. */
    public function fijarBase(Request $request, Proyecto $proyecto)
    {
        $editor = self::editor($request, $proyecto);
        $presupuesto = Presupuesto::fijarBase($editor, Presupuesto::where('proyecto_id', $proyecto->id)->firstOrFail(), $request->boolean('gastos'));

        return response()->json($this->datos($request, $proyecto, $presupuesto));
    }

    /** «Quitar conformidad», si todavía no hay cambios ni lo usó nadie. */
    public function abrirBase(Request $request, Proyecto $proyecto)
    {
        self::editor($request, $proyecto);
        $presupuesto = Presupuesto::abrirBase(Presupuesto::where('proyecto_id', $proyecto->id)->firstOrFail());

        return response()->json($this->datos($request, $proyecto, $presupuesto));
    }

    /** Con la base fijada: agrega una partida (sin {partida}) o modifica una, con motivo y número de documento. */
    public function guardarPartida(Request $request, Proyecto $proyecto, ?PresupuestoPartida $partida = null)
    {
        $editor = self::editor($request, $proyecto);
        $presupuesto = Presupuesto::where('proyecto_id', $proyecto->id)
            ->when($partida?->exists, fn ($q) => $q->whereKey($partida->presupuesto_id))->firstOrFail();
        $request->validate(['valoriza' => ['sometimes', 'boolean'], 'motivo' => ['nullable', 'string'], 'documento' => ['nullable', 'string']]);
        $presupuesto = Presupuesto::guardarPartida($editor, $proyecto, $presupuesto, $partida?->exists ? $partida : null, $request->all(), $request->input('motivo'), $request->input('documento'));

        return response()->json($this->datos($request, $proyecto, $presupuesto));
    }

    /** Historial de cambios del presupuesto, o de una partida (`partida`), del más nuevo al más antiguo. */
    public function cambios(Request $request, Proyecto $proyecto)
    {
        self::revisarAcceso($request, $proyecto);
        $request->validate(['partida' => ['nullable', 'integer']]);
        $presupuesto = Presupuesto::where('proyecto_id', $proyecto->id)->firstOrFail();
        $pagina = $presupuesto->cambios()->when($request->input('partida'), fn ($q, $id) => $q->where('presupuesto_partida_id', $id))->orderByDesc('id')->paginate(50);

        return response()->json([
            'cambios' => collect($pagina->items())->map(fn (PresupuestoCambio $c) => $c->only(['id', 'tipo', 'antes', 'despues', 'motivo', 'documento', 'total_antes', 'total_despues', 'cambiado_nombre'])
                + ['cambiado_en' => $c->created_at->toIso8601String()]),
            'total' => $pagina->total(),
            'por_pagina' => $pagina->perPage(),
        ]);
    }

    /**
     * «Subir presupuesto desde Excel». Lee el Excel (el modelo de la hoja, el
     * del S10, o el que se descarga de aquí), con el tipo de contrato y la
     * moneda elegidos en la pantalla. Sin `guardar` solo muestra cómo quedaría y sus errores; con `guardar=1` reemplaza
     * TODO el presupuesto por el del Excel (las partidas que ya existían
     * conservan su id por el ítem). Si hay un error no guarda nada.
     */
    public function importar(Request $request, Proyecto $proyecto)
    {
        $editor = self::editor($request, $proyecto);
        $request->validate([
            'archivo' => ['required', 'file', 'max:10240', 'mimes:xlsx,xls,csv,txt'],
            'guardar' => ['nullable', 'boolean'],
            'tipo_contrato' => ['nullable', 'string'],
            'moneda' => ['nullable', 'string'],
        ], [
            'archivo.required' => 'Elige el archivo de Excel.',
            'archivo.max' => 'El archivo pesa demasiado (máximo 10 MB).',
            'archivo.mimes' => 'El archivo debe ser de Excel (.xlsx o .xls) o .csv.',
        ]);
        $actual = Presupuesto::where('proyecto_id', $proyecto->id)->first();
        $actual?->exigirBaseAbierta();
        $contrato = $request->input('tipo_contrato') ?: ($actual?->tipo_contrato ?? Presupuesto::contratoDe($proyecto));
        if ($contrato === Presupuesto::TYM) {
            return $this->importarTym($request, $proyecto, $editor, $actual);
        }
        ['cabecera' => $cabExcel, 'filas' => $leidas, 'omitidas' => $omitidas, 'con_centros' => $conCentros] = $this->leer($request->file('archivo')->getRealPath());

        // La cabecera que no trae el Excel se mantiene como estaba.
        $cabecera = [];
        foreach (array_keys(Presupuesto::CABECERA) as $c) {
            $cabecera[$c] = $cabExcel[$c] ?? $actual?->{$c};
        }
        $cabecera['tipo_contrato'] = $contrato;
        $cabecera['moneda'] = $request->input('moneda') ?: ($actual?->moneda ?? 'PEN');
        if ($request->boolean('guardar') && ! $cabecera['tipo_contrato']) {
            throw ValidationException::withMessages(['tipo_contrato' => ['Elige el tipo de contrato antes de guardar.']]);
        }
        // Un Excel sin la columna de centros de costo no borra los que ya tenían las partidas.
        if (! $conCentros && $actual) {
            $centros = $actual->partidas()->whereNotNull('centro_costo')->pluck('centro_costo', 'item');
            $leidas = array_map(fn ($l) => ['centro_costo' => $centros[$l['item']] ?? ''] + $l, $leidas);
        }

        // El precio de una partida con APU sale de su APU, no de este Excel.
        $conApu = 0;
        if ($actual) {
            $precios = Apu::join('presupuesto_partidas as pp', 'pp.id', '=', 'apus.presupuesto_partida_id')->where('pp.presupuesto_id', $actual->id)->pluck('apus.precio', 'pp.item');
            foreach ($leidas as &$l) {
                if (isset($precios[$l['item']]) && $l['precio'] !== null) {
                    $l['precio'] = $precios[$l['item']];
                    $conApu++;
                }
            }
            unset($l);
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
        $filas = self::conGrupo($filas);
        $itemsExcel = array_flip(array_column($revisado['filas'] ?? [], 'item'));
        $existentes = $actual ? $actual->partidas()->pluck('item') : collect();
        $respuesta = [
            'cabecera' => ($revisado['cabecera'] ?? []) + $cabecera,
            'errores_cabecera' => $errores['cabecera'] ?? [],
            'filas' => $filas,
            'total_filas' => count($leidas),
            'con_errores' => count(array_filter(array_keys($errores), 'is_int')) + (isset($errores['cabecera']) ? 1 : 0),
            'total' => $revisado['total'] ?? null,
            'omitidas' => $omitidas,
            'con_apu' => $conApu,
            'diferencias' => $revisado ? self::diferencias($leidas, $revisado['filas']) : [],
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

    /**
     * El Excel del contrato TYM trae todo junto: costo directo, gasto general,
     * utilidad y otros costos. Se revisa y se guarda todo a la vez.
     */
    /** Solo TYM. «No se compra»: mano de obra, equipos propios y lo demás que no pasa por requerimientos. */
    public function compra(Request $request, Proyecto $proyecto, PresupuestoPartida $partida)
    {
        self::editor($request, $proyecto);
        $d = $request->validate(['se_compra' => ['required', 'boolean']]);
        $presupuesto = Presupuesto::where('proyecto_id', $proyecto->id)->whereKey($partida->presupuesto_id)->firstOrFail();

        return response()->json($this->datos($request, $proyecto, PresupuestoPartida::marcarCompra($presupuesto, $partida, (bool) $d['se_compra'])));
    }

    /** Solo TYM: horas presupuestadas contra las del tareo (HH) y de los partes de equipos (HM). */
    public function horas(Request $request, Proyecto $proyecto)
    {
        self::revisarAcceso($request, $proyecto);

        return response()->json(HorasTym::ver($proyecto, $this->presupuestoTym($proyecto)));
    }

    /** A qué fila van las horas de cada cargo o equipo. */
    public function enlazarHoras(Request $request, Proyecto $proyecto)
    {
        $editor = self::editor($request, $proyecto);
        $datos = $request->validate([
            'enlaces' => ['required', 'array', 'max:500'],
            'enlaces.*.tipo' => ['required', 'in:hh,hm'],
            'enlaces.*.clave' => ['required', 'string', 'max:200'],
            'enlaces.*.partida_id' => ['nullable', 'integer'],
        ], ['enlaces.required' => 'Elige la fila de al menos un cargo o equipo.', 'enlaces.max' => 'Guarda como máximo 500 a la vez.']);
        $presupuesto = $this->presupuestoTym($proyecto);
        HorasTym::enlazar($editor, $presupuesto, $datos['enlaces']);

        return response()->json(HorasTym::ver($proyecto, $presupuesto));
    }

    private function presupuestoTym(Proyecto $proyecto): Presupuesto
    {
        $p = Presupuesto::where('proyecto_id', $proyecto->id)->firstOrFail();
        abort_unless($p->esTym(), 422, 'Las horas se controlan solo en un presupuesto TYM.');

        return $p;
    }

    private function importarTym(Request $request, Proyecto $proyecto, Empleado $editor, ?Presupuesto $actual)
    {
        $r = TymExcel::revisar($request->file('archivo')->getRealPath());
        $moneda = $request->input('moneda') ?: ($actual?->moneda ?? 'PEN');
        ['directo' => $directo, 'gastos' => $gastos] = $r;
        // Lo que el Excel no trae queda como estaba.
        $resumen = ['utilidad_porcentaje' => $r['utilidad_porcentaje'] ?? $actual?->utilidad_porcentaje, 'otros_costos' => $r['otros_costos'] ?? $actual?->otros_costos ?? '0.00'];
        $existentes = $actual ? $actual->partidas()->pluck('item') : collect();
        $respuesta = [
            'tym' => true,
            'directo' => $directo,
            'gastos' => $gastos,
            'con_errores' => $directo['con_errores'] + ($gastos['con_errores'] ?? 0),
            'resumen' => Presupuesto::calcularResumen($directo['total'], $gastos['total'] ?? $actual?->gastos_total, $resumen['utilidad_porcentaje'], $resumen['otros_costos']),
            'existentes' => $existentes->count(),
            'se_quitan' => $existentes->diff(array_column($directo['filas'], 'item'))->count(),
            'guardado' => false,
        ];
        if (! $request->boolean('guardar')) {
            return response()->json($respuesta);
        }
        if ($respuesta['con_errores']) {
            return response()->json(['message' => 'El Excel tiene errores: corrígelos y vuelve a subirlo. No se guardó nada.'] + $respuesta, 422);
        }
        $presupuesto = DB::transaction(function () use ($editor, $proyecto, $actual, $moneda, $directo, $gastos, $resumen) {
            $cabecera = ($actual?->only(array_keys(Presupuesto::CABECERA)) ?? []) + ['tipo_contrato' => Presupuesto::TYM, 'moneda' => $moneda];
            $p = Presupuesto::guardar($editor, $proyecto, $cabecera, $directo['filas']);

            return match (true) {
                $gastos !== null => PresupuestoGasto::reemplazar($editor, $p, $gastos['filas'], $resumen),
                $resumen['utilidad_porcentaje'] !== null => PresupuestoGasto::guardarResumen($editor, $p, $resumen, null, null),
                default => $p,
            };
        });

        return response()->json(['guardado' => true, 'presupuesto' => $this->datos($request, $proyecto, $presupuesto)] + $respuesta);
    }

    /**
     * «Subir APUs desde Excel»: lee la hoja APU del Excel de Control de
     * proyecto. Sin `guardar` solo muestra cómo quedarían, con sus errores y
     * avisos; con `guardar=1` guarda los APUs y pone sus precios en el
     * presupuesto (con motivo, si la base está fijada). Si hay un error no guarda nada.
     */
    public function importarApus(Request $request, Proyecto $proyecto)
    {
        $editor = self::editor($request, $proyecto);
        $request->validate([
            'archivo' => ['required', 'file', 'max:10240', 'mimes:xlsx,xls'],
            'guardar' => ['nullable', 'boolean'],
            'motivo' => ['nullable', 'string'],
            'documento' => ['nullable', 'string'],
            'jornada' => ['required', 'numeric', 'gt:0', 'max:24', 'decimal:0,2'],
        ], [
            'archivo.required' => 'Elige el archivo de Excel.',
            'archivo.max' => 'El archivo pesa demasiado (máximo 10 MB).',
            'archivo.mimes' => 'El archivo debe ser de Excel (.xlsx o .xls).',
            'jornada.*' => 'Escribe las horas de la jornada: un número mayor que 0 y hasta 24.',
        ]);
        $presupuesto = Presupuesto::where('proyecto_id', $proyecto->id)->first();
        if (! $presupuesto || ! $presupuesto->partidas()->exists()) {
            throw ValidationException::withMessages(['archivo' => ['Primero sube el presupuesto de este proyecto: cada APU se une a su partida.']]);
        }
        $presupuesto->exigirSinTym('Un presupuesto TYM no lleva APUs.');
        $r = ApusExcel::revisar($request->file('archivo')->getRealPath(), $presupuesto, bcadd((string) $request->input('jornada'), '0', 2));
        $r['guardado'] = false;
        if (! $request->boolean('guardar')) {
            return response()->json($r);
        }
        if ($r['con_errores']) {
            return response()->json(['message' => 'El Excel tiene errores: corrígelos y vuelve a subirlo. No se guardó nada.'] + $r, 422);
        }
        if (! $r['apus']) {
            throw ValidationException::withMessages(['archivo' => ['Ningún APU de este Excel corresponde a una partida del presupuesto. No se guardó nada.']]);
        }
        $presupuesto = Presupuesto::modificar($editor, $presupuesto, $request->input('motivo'), $request->input('documento'),
            fn (Presupuesto $p) => Apu::guardarVarios($editor, $p, $r['apus'], $r['jornada'], true));
        $r['guardado'] = true;
        $r['total'] = $presupuesto->total;
        $r['presupuesto'] = $this->datos($request, $proyecto, $presupuesto);

        return response()->json($r);
    }

    /** El APU de una partida, con sus recursos; `apu` es null si todavía no tiene. */
    public function apu(Request $request, Proyecto $proyecto, PresupuestoPartida $partida)
    {
        self::revisarAcceso($request, $proyecto);
        $presupuesto = $this->presupuestoDe($proyecto, $partida);

        return response()->json($this->datosApu($presupuesto, $partida));
    }

    /**
     * Guarda el APU de una partida tal como queda en la pantalla (rendimiento y
     * TODOS sus recursos) y pone su precio en el presupuesto.
     */
    public function guardarApu(Request $request, Proyecto $proyecto, PresupuestoPartida $partida)
    {
        $editor = self::editor($request, $proyecto);
        $presupuesto = $this->presupuestoDe($proyecto, $partida);
        $request->validate(['recursos' => ['present', 'array', 'max:300'], 'recursos.*' => ['array'], 'motivo' => ['nullable', 'string'], 'documento' => ['nullable', 'string']], ['recursos.max' => 'Un APU puede tener hasta 300 recursos.']);
        $presupuesto->exigirSinTym('Un presupuesto TYM no lleva APUs.');
        $limpio = Apu::limpiar($request->only(['rendimiento_unidad', 'rendimiento_mo', 'rendimiento_eq', 'recursos']), $partida, $presupuesto->jornada);
        $presupuesto = Presupuesto::modificar($editor, $presupuesto, $request->input('motivo'), $request->input('documento'),
            fn (Presupuesto $p) => Apu::guardarVarios($editor, $p, [$limpio], null, true));

        return response()->json($this->datosApu($presupuesto, $partida->fresh()) + ['presupuesto' => $this->datos($request, $proyecto, $presupuesto)]);
    }

    /** «Complementar datos de material»: cómo se compra un insumo del APU. No cambia el APU ni pide motivo. */
    public function guardarComplemento(Request $request, Proyecto $proyecto, PresupuestoPartida $partida)
    {
        $editor = self::editor($request, $proyecto);
        $presupuesto = $this->presupuestoDe($proyecto, $partida);
        $datos = $request->validate([
            'insumo' => ['required', 'string', 'max:300'],
            'unidad' => ['required', 'string', 'max:20'],
            'items' => ['present', 'array', 'max:'.ApuComplemento::MAXIMO],
        ], ['items.max' => 'Un insumo puede tener hasta '.ApuComplemento::MAXIMO.' filas.']);
        ApuComplemento::guardarInsumo($editor, $partida, $datos['insumo'], $datos['unidad'], $datos['items']);

        return response()->json($this->datosApu($presupuesto, $partida));
    }

    /** Equivalencias ya usadas en la empresa para la unidad de ese insumo. */
    public function equivalencias(Request $request, Proyecto $proyecto)
    {
        self::editor($request, $proyecto);
        $datos = $request->validate(['insumo' => ['required', 'string', 'max:300'], 'unidad' => ['required', 'string', 'max:20']]);

        return response()->json(['equivalencias' => ApuComplemento::equivalencias($proyecto->empresa_id, $datos['insumo'], $datos['unidad'])]);
    }

    /** «Insumos por partida»: los recursos de todos los APUs por el metrado de su partida. */
    public function insumos(Request $request, Proyecto $proyecto)
    {
        self::revisarAcceso($request, $proyecto);
        $presupuesto = Presupuesto::where('proyecto_id', $proyecto->id)->firstOrFail();
        $presupuesto->exigirSinTym('Un presupuesto TYM no lleva APUs.');

        return response()->json(InsumosPartida::de($presupuesto));
    }

    /** Cada material: lo previsto contra lo pedido y lo comprado (solo cantidades). */
    public function comprasInsumos(Request $request, Proyecto $proyecto)
    {
        self::revisarAcceso($request, $proyecto);
        $presupuesto = Presupuesto::where('proyecto_id', $proyecto->id)->firstOrFail();
        $presupuesto->exigirSinTym('Un presupuesto TYM no lleva APUs.');

        return response()->json(ComprasInsumos::de($presupuesto));
    }

    /** Los insumos en Excel: por partida (el modelo de su hoja), el resumen y lo previsto contra lo comprado. */
    public function excelInsumos(Request $request, Proyecto $proyecto)
    {
        self::revisarAcceso($request, $proyecto);
        $presupuesto = Presupuesto::where('proyecto_id', $proyecto->id)->firstOrFail();
        abort_unless($presupuesto->partidas()->whereHas('apu')->exists(), 404, 'No hay APUs: los insumos salen de ellos.');

        return self::enviar(InsumosHoja::libro($presupuesto), 'insumos-'.Str::slug($proyecto->codigo).'.xlsx');
    }

    /** Los APUs en Excel, con el modelo de la hoja APU: todos, o solo el de `partida`. */
    public function excelApus(Request $request, Proyecto $proyecto)
    {
        self::revisarAcceso($request, $proyecto);
        $request->validate(['partida' => ['nullable', 'integer']]);
        $presupuesto = Presupuesto::where('proyecto_id', $proyecto->id)->firstOrFail();
        $partidas = $presupuesto->partidas()->whereHas('apu')->with('apu.recursos')
            ->when($request->input('partida'), fn ($q, $id) => $q->whereKey($id))->get();
        abort_if($partidas->isEmpty(), 404, 'No hay APUs para descargar.');
        $libro = ApusHoja::libro($presupuesto, $partidas);
        $nombre = 'apus-'.Str::slug($proyecto->codigo).($request->input('partida') ? '-'.$partidas[0]->item : '').'.xlsx';

        return response()->streamDownload(fn () => (new Xlsx($libro))->save('php://output'), $nombre,
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    /**
     * El modelo de APUs para llenar: las partidas ya puestas y los renglones en
     * blanco. Con faltan=1, solo las partidas que todavía no tienen APU. Un
     * archivo lleva hasta PARTIDAS_MODELO: las demás salen en el siguiente.
     */
    public function modeloApus(Request $request, Proyecto $proyecto)
    {
        self::editor($request, $proyecto);
        $presupuesto = Presupuesto::where('proyecto_id', $proyecto->id)->firstOrFail();
        $presupuesto->exigirSinTym('Un presupuesto TYM no lleva APUs.');
        $partidas = $presupuesto->partidas()->where('es_titulo', false)->with('apu.recursos')
            ->when($request->boolean('faltan'), fn ($q) => $q->whereDoesntHave('apu'))->limit(self::PARTIDAS_MODELO)->get();
        abort_if($partidas->isEmpty(), 404, 'No hay partidas para llenar.');
        $libro = ApusHoja::modelo($presupuesto, $partidas);

        // Con muchas partidas, calcular aquí las fórmulas agota la memoria: las calcula Excel al abrirlo.
        return response()->streamDownload(fn () => (new Xlsx($libro))->setPreCalculateFormulas($partidas->count() <= 200)->save('php://output'), 'modelo-apus-'.Str::slug($proyecto->codigo).'.xlsx',
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    /** El presupuesto de esa partida; 404 si es de otro proyecto y 422 si es un título. */
    private function presupuestoDe(Proyecto $proyecto, PresupuestoPartida $partida): Presupuesto
    {
        $presupuesto = Presupuesto::where('proyecto_id', $proyecto->id)->whereKey($partida->presupuesto_id)->firstOrFail();
        abort_if($partida->es_titulo, 422, 'Esa fila es un título: los APUs van en las partidas.');

        return $presupuesto;
    }

    private function datosApu(Presupuesto $presupuesto, PresupuestoPartida $partida): array
    {
        $apu = $partida->apu()->with('recursos')->first();
        // De qué fila es cada detalle (por su lugar en la lista, como lo manda la pantalla).
        $originales = $apu?->recursos->values()->map(fn ($r) => $r->tipo === 'material' && ! $r->detalle ? ApuComplemento::clave($r->descripcion, $r->unidad) : null)->all() ?? [];
        $filaDe = fn (?string $clave) => $clave !== null && ($i = array_search($clave, $originales, true)) !== false ? $i : null;

        return [
            'partida' => $partida->only(['id', 'item', 'descripcion', 'unidad', 'metrado', 'precio', 'parcial']),
            'jornada' => $presupuesto->jornada,
            'moneda' => $presupuesto->moneda,
            'complementos' => ApuComplemento::dePartida($partida),
            'apu' => $apu ? $apu->only(['rendimiento_unidad', 'rendimiento_mo', 'rendimiento_eq', 'precio', 'actualizado_nombre']) + [
                'actualizado_en' => $apu->updated_at?->toIso8601String(),
                'recursos' => $apu->recursos->map(fn ($r) => $r->only(['tipo', 'descripcion', 'unidad', 'cuadrilla', 'cantidad', 'precio', 'parcial', 'detalle']) + ['detalle_de' => $filaDe($r->detalle_de)])->values(),
            ] : null,
        ];
    }

    /** El presupuesto en Excel (mismo formato que se puede volver a importar). */
    public function excel(Request $request, Proyecto $proyecto)
    {
        self::revisarAcceso($request, $proyecto);
        $presupuesto = Presupuesto::where('proyecto_id', $proyecto->id)->first();

        if ($presupuesto?->esTym()) {
            return self::enviar(TymHoja::libro($presupuesto), 'presupuesto-tym-'.Str::slug($proyecto->codigo).'.xlsx');
        }

        return $this->descargar($presupuesto, $presupuesto?->partidas()->get() ?? collect(), 'presupuesto-'.Str::slug($proyecto->codigo).'.xlsx');
    }

    /** El modelo vacío, para llenarlo a mano (?contrato=tym: el de tiempo y materiales). */
    public function modelo(Request $request)
    {
        if ($request->input('contrato') === Presupuesto::TYM) {
            return self::enviar(TymHoja::libro(null), 'modelo-presupuesto-tym.xlsx');
        }

        return $this->descargar(null, collect(), 'modelo-presupuesto.xlsx');
    }

    // ───────────────────────── Excel ─────────────────────────

    /** Títulos de la tabla (como la hoja; el centro de costo, que usan los vales, al final). */
    private const TITULOS = ['GRUPO DE PARTIDA', 'ITEM', 'DESCRIPCION', 'UNIDAD DE MEDIDA', 'METRADO', 'PRECIO', 'PARCIAL', 'CENTRO DE COSTO'];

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
            7 => ['Tipo de contrato', $p?->tipo_contrato ? Proyecto::MODALIDADES[$p->tipo_contrato] : null, null],
            8 => ['Moneda', $p?->moneda, null],
        ];
        foreach ($cab as $f => [$titulo, $valor, $extra]) {
            $hoja->setCellValue("B$f", $titulo);
            $hoja->setCellValueExplicit("C$f", (string) $valor, DataType::TYPE_STRING);
            if ($extra !== null) {
                $hoja->setCellValue("D$f", $extra);
            }
        }
        $hoja->getStyle('C3:D8')->getFont()->setBold(true);

        $ft = 10;
        $hoja->fromArray(self::TITULOS, null, "A$ft");
        $hoja->getStyle("A$ft:H$ft")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '002060']],
        ]);
        $f = $ft;
        $grupos = self::grupos($partidas->toArray());
        foreach ($partidas as $pt) {
            $f++;
            $hoja->setCellValueExplicit("A$f", $grupos[self::raiz($pt->item)] ?? '', DataType::TYPE_STRING);
            $hoja->getStyle("A$f")->getFont()->getColor()->setRGB(self::COLORES_NIVEL[1]);
            $hoja->setCellValueExplicit("H$f", (string) $pt->centro_costo, DataType::TYPE_STRING);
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
        $hoja->getStyle('H'.($ft + 1).":H$ultima")->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
        $hoja->getStyle('E'.($ft + 1).":F$ultima")->getNumberFormat()->setFormatCode('#,##0.00##');
        $hoja->getStyle('G'.($ft + 1).":G$ultima")->getNumberFormat()->setFormatCode('#,##0.00');
        if ($partidas->isNotEmpty()) {
            $hoja->getStyle("A$ft:H$f")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
            $f += 2;
            $hoja->setCellValue("C$f", 'TOTAL');
            $hoja->setCellValue("G$f", (float) ($p?->total ?? 0));
            $hoja->getStyle("C$f:G$f")->getFont()->setBold(true);
            $hoja->getStyle("G$f")->getNumberFormat()->setFormatCode('#,##0.00');
        }
        foreach (['A' => 30, 'B' => 16, 'C' => 70, 'D' => 11, 'E' => 12, 'F' => 12, 'G' => 15, 'H' => 16] as $col => $ancho) {
            $hoja->getColumnDimension($col)->setWidth($ancho);
        }
        $hoja->freezePane('A'.($ft + 1));
        if ($p?->base_fijada_en) {
            ModificatoriaHoja::agregar($libro, $p, $partidas);
        }

        return self::enviar($libro, $nombre);
    }

    private static function enviar(Spreadsheet $libro, string $nombre)
    {
        return response()->streamDownload(fn () => (new Xlsx($libro))->save('php://output'), $nombre,
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    /**
     * Lee la primera hoja: busca la fila de títulos (ITEM y DESCRIPCIÓN) en
     * las primeras 40 (pueden ocupar dos filas), la cabecera del S10 encima (Presupuesto,
     * Subpresupuesto, Cliente, Lugar) y las filas debajo. Las filas sin
     * ítem que tienen algo escrito (por ejemplo «COSTO DIRECTO» o «TOTAL»)
     * no se importan: se avisan como omitidas. El grupo de partida no se lee:
     * lo pone el sistema (es el título de primer nivel).
     *
     * @return array{cabecera: array<string, string>, filas: array<int, array<string, mixed>>, omitidas: array<int, array{fila: int, texto: string}>, con_centros: bool}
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
        // Como getFormattedValue(), pero sin seleccionar la celda: en hojas con muchas celdas unidas eso es muy lento.
        $libro = $hoja->getParentOrThrow();
        $texto = function ($c, $f) use ($celda, $libro) {
            $x = $celda($c, $f);
            $formato = $libro->getCellXfByIndex($x->getXfIndex())->getNumberFormat()->getFormatCode();

            return trim(preg_replace('/\s+/u', ' ', (string) NumberFormat::toFormattedString($x->getCalculatedValueString(), (string) $formato)));
        };

        $columnas = null;
        $filaTitulos = null;
        $primeraFila = null;
        for ($f = 1; $f <= min(40, $ultimaFila); $f++) {
            $titulos = array_map(fn ($c) => $texto($c, $f), range(1, $ultimaColumna));
            $col = $this->columnas($titulos);
            if (isset($col['item'], $col['descripcion'])) {
                if (preg_grep('/^CANTIDAD DE (HH|HM|HORAS|MESES)/', array_map(self::comparable(...), $titulos))) {
                    throw ValidationException::withMessages(['archivo' => ['Este Excel es el del contrato TYM (tiene horas y meses): elige TYM como tipo de contrato y vuelve a subirlo.']]);
                }
                $debajo = $f < $ultimaFila ? $this->columnas(array_map(fn ($c) => $texto($c, $f + 1), range(1, $ultimaColumna))) : [];
                $dosFilas = $this->sonTitulos($debajo, $texto($col['item'], $f + 1), $texto($col['descripcion'], $f + 1));
                // En dos filas manda la de abajo («METRADOS FINALES» arriba; «UND.» y «CANT.» debajo).
                $columnas = $dosFilas ? $debajo + array_diff($col, $debajo) : $col;
                $filaTitulos = $f;
                $primeraFila = $f + ($dosFilas ? 2 : 1);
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
        for ($f = $primeraFila; $f <= $ultimaFila; $f++) {
            $item = $texto($columnas['item'], $f);
            // Un ítem escrito como número puede venir como 6.0099999999999998: es 6.01.
            $numero = $celda($columnas['item'], $f)->getValue();
            if (is_float($numero) && preg_match('/^\d+\.\d{8,}$/', $item)) {
                $item = rtrim(rtrim(number_format($numero, 8, '.', ''), '0'), '.');
            }
            $leida = [
                'fila' => $f,
                'item' => ltrim($item, "'`´ "),
                'descripcion' => $texto($columnas['descripcion'], $f),
                'centro_costo' => isset($columnas['centro_costo']) ? ltrim($texto($columnas['centro_costo'], $f), "'`´ ") : '',
                'unidad' => isset($columnas['unidad']) ? $texto($columnas['unidad'], $f) : '',
                'metrado' => isset($columnas['metrado']) ? self::numero($celda($columnas['metrado'], $f)) : null,
                'precio' => isset($columnas['precio']) ? self::numero($celda($columnas['precio'], $f)) : null,
                'parcial_excel' => isset($columnas['parcial']) ? self::numero($celda($columnas['parcial'], $f)) : null,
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

        return ['cabecera' => $cabecera, 'filas' => $filas, 'omitidas' => $omitidas, 'con_centros' => isset($columnas['centro_costo'])];
    }

    /**
     * ¿La fila de debajo de los títulos es su segunda fila? Lo es si trae la
     * unidad o el metrado y no trae ni un ítem ni una descripción de verdad.
     */
    private function sonTitulos(array $columnas, string $item, string $descripcion): bool
    {
        return (isset($columnas['unidad']) || isset($columnas['metrado']))
            && ($item === '' || str_starts_with(self::comparable($item), 'ITEM'))
            && ($descripcion === '' || str_starts_with(self::comparable($descripcion), 'DESCRIPCION'));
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
            } elseif (str_starts_with($t, 'METRADO') || str_starts_with($t, 'CANTIDAD') || $t === 'CANT' || $t === 'CANT.') {
                $col['metrado'] ??= $n;
            } elseif (str_starts_with($t, 'PRECIO') || str_starts_with($t, 'P.U') || str_starts_with($t, 'COSTO UNITARIO')) {
                $col['precio'] ??= $n;
            } elseif (str_starts_with($t, 'PARCIAL') || str_starts_with($t, 'COSTO PARCIAL')) {
                $col['parcial'] ??= $n;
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
        $t = trim(str_replace([' ', "\u{A0}", 'S/.', 'S/', 'US$', '$'], '', (string) $v));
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
            return Presupuesto::proyectosVisibles($actor);
        }

        return Proyecto::visiblesPara($actor)
            ->orderByRaw('COALESCE(proyecto_padre_id, id)')->orderByRaw('proyecto_padre_id IS NOT NULL')->orderBy('codigo')->get();
    }

    /** Gerente: los de su empresa; empleado: si puede modificarlo o es su residente de obra. */
    public static function revisarAcceso(Request $request, Proyecto $proyecto): void
    {
        $actor = $request->user();
        if ($actor instanceof CuentaEmpleado) {
            abort_unless(Presupuesto::puedeVer($actor, $proyecto), 403, 'Solo el residente de obra y Control de proyecto de ese proyecto, o el administrador corporativo, ven su presupuesto.');
        } else {
            abort_unless($proyecto->esVisiblePara($actor), 404);
        }
    }

    public static function editor(Request $request, Proyecto $proyecto)
    {
        $actor = $request->user();
        abort_unless($actor instanceof CuentaEmpleado, 403, 'El gerente solo puede ver el presupuesto.');
        $editor = Presupuesto::editor($actor, $proyecto);
        abort_unless($editor, 403, 'Solo Control de proyecto de ese proyecto o el administrador corporativo pueden modificar su presupuesto.');

        return $editor;
    }

    private function datos(Request $request, Proyecto $proyecto, ?Presupuesto $p): array
    {
        $padre = $proyecto->proyecto_padre_id ? Proyecto::whereKey($proyecto->proyecto_padre_id)->value('codigo') : null;
        // El último cambio de cada partida: su motivo y documento salen en la tabla.
        $ultimos = $p?->base_fijada_en ? $p->cambios()->selectRaw('DISTINCT ON (presupuesto_partida_id) presupuesto_partida_id, motivo, documento')
            ->orderBy('presupuesto_partida_id')->orderByDesc('id')->get()->keyBy('presupuesto_partida_id') : collect();

        return [
            'proyecto' => self::proyecto($proyecto, $padre) + ['contrato_proyecto' => Presupuesto::contratoDe($proyecto)],
            'presupuesto' => $p ? array_merge($p->only(array_keys(Presupuesto::CABECERA)), [
                'id' => $p->id,
                'tipo_contrato' => $p->tipo_contrato,
                'moneda' => $p->moneda,
                'jornada' => $p->jornada,
                'total' => $p->total,
                'base_fijada_en' => $p->base_fijada_en?->toIso8601String(),
                'base_fijada_nombre' => $p->base_fijada_nombre,
                'base_total' => $p->base_total,
                'tiene_cambios' => $ultimos->isNotEmpty() || ($p->esTym() && $p->cambiosGastos()->exists()),
                'actualizado_nombre' => $p->actualizado_nombre,
                'actualizado_en' => $p->updated_at?->toIso8601String(),
            ]) : null,
            'partidas' => $p ? self::conGrupo($p->partidas()->withExists('apu')->get()->map(fn (PresupuestoPartida $pt) => [
                'id' => $pt->id,
                'tiene_apu' => (bool) $pt->apu_exists,
                'valoriza' => $pt->valoriza,
                'se_compra' => $pt->se_compra,
                // null en una partida nueva (o si la base no está fijada).
                'base' => $pt->base_descripcion === null ? null : ['descripcion' => $pt->base_descripcion, 'unidad' => $pt->base_unidad,
                    'metrado' => $pt->base_metrado, 'precio' => $pt->base_precio, 'parcial' => $pt->base_parcial,
                    'cantidad' => $pt->base_cantidad, 'horas' => $pt->base_horas, 'meses' => $pt->base_meses],
                'motivo' => $ultimos[$pt->id]->motivo ?? null,
                'documento' => $ultimos[$pt->id]->documento ?? null,
            ] + self::filaVista($pt->toArray()))->all()) : [],
            'eliminados' => PresupuestoEliminado::where('proyecto_id', $proyecto->id)->orderByDesc('id')->limit(20)->get()
                ->map(fn (PresupuestoEliminado $x) => $x->only(['id', 'moneda', 'total', 'partidas', 'apus', 'motivo', 'eliminado_nombre']) + ['eliminado_en' => $x->created_at->toIso8601String()]),
            'puede_editar' => $request->user() instanceof CuentaEmpleado && Presupuesto::editor($request->user(), $proyecto) !== null,
        ];
    }

    /** «01.02.03» → «01». */
    private static function raiz(?string $item): string
    {
        return explode('.', (string) $item, 2)[0];
    }

    /** Grupo de partida de cada título de primer nivel: «01» → «01 OBRAS PROVISIONALES». */
    private static function grupos(array $filas): array
    {
        $grupos = [];
        foreach ($filas as $f) {
            if (! str_contains((string) $f['item'], '.')) {
                $grupos[$f['item']] = trim($f['item'].' '.$f['descripcion']);
            }
        }

        return $grupos;
    }

    private static function conGrupo(array $filas): array
    {
        $grupos = self::grupos($filas);

        return array_map(fn ($f) => $f + ['grupo' => $grupos[self::raiz($f['item'])] ?? null], $filas);
    }

    /**
     * Partidas cuyo parcial escrito en el Excel no es metrado × precio (más de 5 céntimos).
     *
     * @return list<array{fila: int, item: string, excel: string, sistema: string}>
     */
    private static function diferencias(array $leidas, array $filas): array
    {
        $excel = array_column($leidas, 'parcial_excel', 'fila');
        $r = [];
        foreach ($filas as $f) {
            $suyo = $excel[$f['fila']] ?? null;
            if (! $f['es_titulo'] && is_numeric($suyo) && abs((float) $suyo - (float) $f['parcial']) > 0.05) {
                $r[] = ['fila' => $f['fila'], 'item' => $f['item'], 'excel' => number_format((float) $suyo, 2, '.', ''), 'sistema' => $f['parcial']];
            }
        }

        return $r;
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
            'cantidad' => $f['cantidad'] ?? null,
            'horas' => $f['horas'] ?? null,
            'meses' => $f['meses'] ?? null,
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
