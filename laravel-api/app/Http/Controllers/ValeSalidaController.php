<?php

namespace App\Http\Controllers;

use App\Models\Almacen;
use App\Models\CuentaEmpleado;
use App\Models\Empleado;
use App\Models\Presupuesto;
use App\Models\PresupuestoPartida;
use App\Models\Proyecto;
use App\Models\RequerimientoBorrador;
use App\Models\Trabajador;
use App\Models\UnidadMedida;
use App\Models\ValeEntrada;
use App\Models\ValeSalida;
use App\Models\ValeSalidaItem;
use App\Services\PendientesTrabajador;
use App\Services\ValeSalidaPdf;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * «Vales de salida» del ÁREA (/empleado/vales-salida): cada área de un
 * proyecto pide al almacén de ese proyecto el material que hay en stock
 * (el de su área con su requerimiento, o el del inventario inicial), con la
 * partida del presupuesto. Lo guarda (borrador) y lo solicita; el DIGITADOR
 * solo guarda y lo solicita el jefe de su área. Ven los vales todos los de
 * esa área en ese proyecto.
 */
class ValeSalidaController extends Controller
{
    /** Lugares desde los que puede pedir, con sus almacenes y la partida del presupuesto. */
    public function opciones(Request $request)
    {
        $cuenta = $this->cuenta($request);
        $lugares = $this->lugares($cuenta)->map(function (Empleado $e) {
            $almacenes = ValeSalida::almacenesPara($e);

            return $almacenes->isEmpty() ? null : [
                'empleado_id' => $e->id,
                'area_id' => $e->area_id,
                'area' => $e->area?->nombre,
                'proyecto' => ['id' => $e->proyecto->id, 'codigo' => $e->proyecto->codigo, 'nombre' => $e->proyecto->nombre],
                'digitador' => $e->digitador,
                'jefes' => $e->digitador ? RequerimientoBorrador::jefesDe($e)->pluck('nombre_completo')->values() : [],
                'almacenes' => $almacenes->map(fn ($a) => ['id' => $a->id, 'codigo' => $a->codigo, 'nombre' => $a->nombre])->values(),
            ];
        })->filter()->values();

        return response()->json([
            'lugares' => $lugares,
            'estados' => collect(ValeSalida::ESTADOS)->map(fn ($t, $v) => ['valor' => $v, 'texto' => $t])->values(),
            'maximo_items' => ValeSalida::MAXIMO_ITEMS,
            'tipos' => collect(ValeSalida::TIPOS)->map(fn ($t, $v) => ['valor' => $v, 'texto' => $t])->values(),
        ]);
    }

    /**
     * Lo que ese lugar puede pedir a ese almacén: filas del stock con lo
     * disponible y sus requerimientos, y las partidas del presupuesto.
     */
    public function disponibles(Request $request)
    {
        $cuenta = $this->cuenta($request);
        $request->validate(['empleado_id' => ['required', 'integer'], 'almacen_id' => ['required', 'integer'], 'vale_id' => ['nullable', 'integer']]);
        $lugar = $this->lugar($cuenta, (int) $request->query('empleado_id'));
        $almacen = Almacen::where('empresa_id', $cuenta->empresa_id)->findOrFail((int) $request->query('almacen_id'));
        if ($m = ValeSalida::motivoNoPuedePedir($lugar, $almacen)) {
            throw ValidationException::withMessages(['almacen_id' => [$m]]);
        }
        $filas = ValeSalida::disponibles($lugar, $almacen, $request->query('vale_id') ? (int) $request->query('vale_id') : null);
        $unidades = UnidadMedida::whereIn('id', $filas->pluck('unidad_medida_id')->unique())->get()->keyBy('id');
        $codigos = \App\Models\Material::whereIn('id', $filas->pluck('material_id')->filter()->unique())->pluck('codigo', 'id');

        return response()->json([
            'filas' => $filas->map(fn ($f) => $f + [
                'clave' => md5(json_encode([$f['material_id'], $f['descripcion'], $f['unidad_medida_id'], $f['area_id'], $f['ubicacion'], $f['codigo_inventario']])),
                'codigo' => $f['material_id'] ? ($codigos[$f['material_id']] ?? null) : null,
                'unidad' => $unidades[$f['unidad_medida_id']]->abreviatura ?? $unidades[$f['unidad_medida_id']]->nombre ?? '',
                'area' => $f['area_id'] ? $lugar->area?->nombre : null,
            ])->values(),
            'partidas' => $this->partidas($almacen->proyecto_id),
            'sin_conformidad' => ValeSalida::sinConformidad($almacen->proyecto_id),
            // Para el vale retornable: los trabajadores activos de la obra (lista de Recursos Humanos).
            'trabajadores' => Trabajador::where('proyecto_id', Trabajador::proyectoDeLista(Proyecto::findOrFail($almacen->proyecto_id))->id)
                ->where('activo', true)->orderBy('codigo')->get(['id', 'codigo', 'nombre_completo', 'cargo'])
                ->map(fn ($t) => ['id' => $t->id, 'codigo' => $t->codigo, 'nombre' => $t->nombre_completo, 'cargo' => $t->cargo])->values(),
            // Y el staff activo de su área en esa obra (el código del staff es su DNI).
            'staff' => ValeSalida::staffResponsable($almacen, $lugar->area_id)
                ->map(fn ($e) => ['id' => $e->id, 'codigo' => $e->dni, 'nombre' => mb_strtoupper($e->nombre_completo), 'cargo' => $lugar->area?->nombre])->values(),
        ]);
    }

    /** Vales de las áreas donde trabaja (todos los de esa área en ese proyecto). */
    public function index(Request $request)
    {
        $cuenta = $this->cuenta($request);
        $request->validate(['estado' => ['nullable', Rule::in(array_keys(ValeSalida::ESTADOS))], 'buscar' => ['nullable', 'string', 'max:100']]);
        $lugares = $this->lugares($cuenta)->filter(fn ($e) => $e->proyecto_id !== null);
        if ($lugares->isEmpty()) {
            return response()->json(['data' => []]);
        }
        $vales = ValeSalida::where('empresa_id', $cuenta->empresa_id)
            ->where(function ($q) use ($lugares) {
                foreach ($lugares as $l) {
                    $q->orWhere(fn ($w) => $w->where('area_id', $l->area_id)->where('proyecto_id', $l->proyecto_id));
                }
            })
            ->when($request->query('estado'), fn ($q, $e) => $q->where('estado', $e))
            ->with(['area:id,nombre', 'proyecto:id,codigo', 'almacen:id,codigo'])->withCount('items')
            ->orderByRaw("CASE estado WHEN 'borrador' THEN 0 ELSE 1 END")->orderByDesc('id')->limit(500)->get();
        if ($t = mb_strtoupper(trim((string) $request->query('buscar')))) {
            $vales = $vales->filter(fn ($v) => str_contains((string) $v->numero, $t) || str_contains($v->solicitante_nombre, $t) || str_contains((string) $v->digitado_por_nombre, $t))->values();
        }

        return response()->json(['data' => $vales->map(fn ($v) => $this->resumen($v))->values()]);
    }

    /** Herramientas por devolver de los vales retornables de sus áreas, por trabajador. */
    public function porDevolver(Request $request)
    {
        $cuenta = $this->cuenta($request);
        $request->validate(PendientesTrabajador::REGLAS);
        $lugares = $this->lugares($cuenta)->filter(fn ($e) => $e->proyecto_id !== null);
        $salidas = ValeSalida::where('empresa_id', $cuenta->empresa_id)->where(function ($q) use ($lugares) {
            $q->whereRaw('false');
            foreach ($lugares as $l) {
                $q->orWhere(fn ($w) => $w->where('area_id', $l->area_id)->where('proyecto_id', $l->proyecto_id));
            }
        });

        return response()->json(PendientesTrabajador::respuesta($salidas, $request));
    }

    public function show(Request $request, ValeSalida $vale)
    {
        $cuenta = $this->cuenta($request);
        $this->verificarArea($cuenta, $vale);

        return response()->json(['data' => $this->detalle($cuenta, $vale)]);
    }

    public function store(Request $request)
    {
        $cuenta = $this->cuenta($request);
        $request->validate(['empleado_id' => ['required', 'integer'], 'almacen_id' => ['required', 'integer'], 'solicitar' => ['nullable', 'boolean']],
            ['almacen_id.required' => 'Elige el almacén.', 'empleado_id.required' => 'Elige desde qué lugar pides el vale.']);
        $lugar = $this->lugar($cuenta, (int) $request->input('empleado_id'));
        $almacen = Almacen::where('empresa_id', $cuenta->empresa_id)->find((int) $request->input('almacen_id'));
        if (! $almacen) {
            throw ValidationException::withMessages(['almacen_id' => ['Elige el almacén.']]);
        }
        $vale = ValeSalida::guardar(null, $lugar, $almacen, $request->only(['tipo', 'fecha_devolucion', 'observaciones', 'items']), $request->boolean('solicitar'));

        return response()->json(['message' => $this->mensaje($vale), 'data' => $this->detalle($cuenta, $vale)], 201);
    }

    public function update(Request $request, ValeSalida $vale)
    {
        $cuenta = $this->cuenta($request);
        $this->verificarArea($cuenta, $vale);
        $request->validate(['empleado_id' => ['required', 'integer'], 'solicitar' => ['nullable', 'boolean']]);
        $lugar = $this->lugar($cuenta, (int) $request->input('empleado_id'));
        $vale = ValeSalida::guardar($vale, $lugar, $vale->almacen, $request->only(['tipo', 'fecha_devolucion', 'observaciones', 'items']), $request->boolean('solicitar'));

        return response()->json(['message' => $this->mensaje($vale), 'data' => $this->detalle($cuenta, $vale)]);
    }

    public function destroy(Request $request, ValeSalida $vale)
    {
        $cuenta = $this->cuenta($request);
        $this->verificarArea($cuenta, $vale);
        $lugar = $this->lugarDelVale($cuenta, $vale, fn ($l) => $vale->puedeCorregir($l));
        $vale->borrar($lugar);

        return response()->json(['message' => 'Vale borrado.']);
    }

    public function anular(Request $request, ValeSalida $vale)
    {
        $cuenta = $this->cuenta($request);
        $this->verificarArea($cuenta, $vale);
        $lugar = $this->lugarDelVale($cuenta, $vale, fn ($l) => ! $l->digitador);
        $vale->anular($lugar, $request->input('motivo'));

        return response()->json(['message' => "Vale {$vale->numero} anulado.", 'data' => $this->detalle($cuenta, $vale->fresh())]);
    }

    // ───────────────────────── Ayudas ─────────────────────────

    private function mensaje(ValeSalida $v): string
    {
        return match ($v->estado) {
            ValeSalida::BORRADOR => 'Vale guardado (todavía no se solicita).',
            ValeSalida::POR_AUTORIZAR => "Vale {$v->numero} solicitado: espera la autorización de ".($v->autorizaArea?->nombre ?? 'su área').'.',
            default => "Vale {$v->numero} solicitado: ya lo ve el almacén.",
        };
    }

    protected function resumen(ValeSalida $v): array
    {
        return [
            'id' => $v->id,
            'numero' => $v->numero,
            'tipo' => $v->tipo,
            'tipo_texto' => ValeSalida::TIPOS[$v->tipo] ?? $v->tipo,
            'estado' => $v->estado,
            'estado_texto' => ValeSalida::ESTADOS[$v->estado] ?? $v->estado,
            'area' => $v->area?->nombre,
            'proyecto' => $v->proyecto?->codigo,
            'almacen' => $v->almacen?->codigo,
            'solicitante_nombre' => $v->solicitante_nombre,
            'digitado_por_nombre' => $v->digitado_por_nombre,
            'items_count' => $v->items_count ?? $v->items()->count(),
            'solicitado_en' => $v->solicitado_en?->toIso8601String(),
            'actualizado_en' => $v->updated_at?->toIso8601String(),
        ];
    }

    protected function detalle(CuentaEmpleado $cuenta, ValeSalida $v): array
    {
        $v->load(['items.unidadMedida:id,nombre,abreviatura', 'items.material:id,codigo', 'items.requerimientoItem.requerimiento', 'items.responsables', 'autorizaArea:id,nombre', 'area:id,nombre', 'proyecto:id,codigo,nombre', 'almacen:id,codigo,nombre', 'creador:id,nombre_completo,digitador']);
        $lugares = $this->lugares($cuenta);
        $corrige = $lugares->first(fn ($l) => $v->puedeCorregir($l));
        $delArea = $lugares->first(fn ($l) => ! $l->digitador && $l->area_id === $v->area_id && $l->proyecto_id === $v->proyecto_id);

        return array_merge($this->resumen($v), [
            'proyecto' => ['id' => $v->proyecto->id, 'codigo' => $v->proyecto->codigo, 'nombre' => $v->proyecto->nombre],
            'almacen' => ['id' => $v->almacen->id, 'codigo' => $v->almacen->codigo, 'nombre' => $v->almacen->nombre],
            'area_id' => $v->area_id,
            'empleado_id' => $v->empleado_id,
            'creado_por' => $v->creado_por,
            'creado_nombre' => $v->creador?->nombre_completo,
            'observaciones' => $v->observaciones,
            'fecha_devolucion' => $v->fecha_devolucion?->toDateString(),
            'formato_version' => $v->formato_version,
            'formato_fecha' => $v->formato_fecha?->toDateString(),
            'autoriza_area' => $v->autorizaArea?->nombre,
            'autorizado_nombre' => $v->autorizado_nombre,
            'autorizado_en' => $v->autorizado_en?->toIso8601String(),
            'rechazado_nombre' => $v->rechazado_nombre,
            'motivo_rechazo' => $v->motivo_rechazo,
            'anulado_nombre' => $v->anulado_nombre,
            'motivo_anulacion' => $v->motivo_anulacion,
            'cerrado_nombre' => $v->cerrado_nombre,
            'motivo_cierre' => $v->motivo_cierre,
            'items' => $v->items->map(fn (ValeSalidaItem $i) => [
                'id' => $i->id,
                'item' => $i->item,
                'material_id' => $i->material_id,
                'codigo' => $i->material?->codigo,
                'descripcion' => $i->descripcion,
                'unidad_medida_id' => $i->unidad_medida_id,
                'unidad' => $i->unidadMedida?->abreviatura ?? $i->unidadMedida?->nombre,
                'area_id' => $i->stock_area_id,
                'ubicacion' => $i->ubicacion,
                'codigo_inventario' => $i->codigo_inventario,
                'requerimiento_item_id' => $i->requerimiento_item_id,
                'requerimiento' => $i->requerimientoItem ? $i->requerimientoItem->requerimiento?->numero.' (ítem '.$i->requerimientoItem->item.')' : null,
                'presupuesto_partida_id' => $i->presupuesto_partida_id,
                'partida_item' => $i->partida_item,
                'partida_descripcion' => $i->partida_descripcion,
                'centro_costo' => $i->centro_costo,
                'partida_pedida' => $i->partida_pedida,
                'motivo_partida' => $i->motivo_partida,
                'cantidad' => $i->cantidad,
                'cantidad_entregada' => $i->cantidad_entregada,
                'observaciones' => $i->observaciones,
                'es_reposicion' => $i->reposicion_de_id !== null,
                'responsables' => ValeDespachoController::responsables($i),
            ])->values(),
            // Entregas del almacén (salida 1, salida 2…), cada una con su PDF.
            'despachos' => ValeDespachoController::despachos($v),
            // Retornable: sus vales de entrada (devoluciones) y lo que cada trabajador tiene por devolver.
            'entradas' => $v->tipo === ValeSalida::RETORNABLE ? $v->entradas()->where('estado', '<>', ValeEntrada::BORRADOR)->get()->map(fn ($e) => ValeEntradaController::resumen($e))->values() : [],
            'por_devolver' => $v->tipo === ValeSalida::RETORNABLE ? ValeEntrada::porDevolver($v)->values() : [],
            // Con qué lugar actúa quien lo mira.
            'mi_empleado_id' => $corrige?->id ?? $delArea?->id,
            'puede' => [
                'corregir' => (bool) $corrige,
                'solicitar' => $corrige !== null && ! $corrige->digitador,
                'borrar' => (bool) $corrige,
                'anular' => $delArea !== null && in_array($v->estado, [ValeSalida::POR_AUTORIZAR, ValeSalida::POR_DESPACHAR], true) && ! $v->despachos()->exists(),
                'devolver' => $delArea !== null && ValeEntrada::motivoNoPuedeDevolver($delArea, $v) === null && ValeEntrada::porDevolver($v)->sum('por_devolver') > 0,
            ],
        ]);
    }

    /** PDF A5 del vale como se pidió, desde que se solicita. */
    public function pdfPedido(Request $request, ValeSalida $vale, ValeSalidaPdf $pdf)
    {
        $this->verificarArea($this->cuenta($request), $vale);
        abort_if($vale->estado === ValeSalida::BORRADOR, 404);

        return $pdf->generar($vale);
    }

    /** PDF A5 de una salida (entrega) del vale, para el área que lo pidió. */
    public function pdf(Request $request, ValeSalida $vale, int $numero, ValeSalidaPdf $pdf)
    {
        $this->verificarArea($this->cuenta($request), $vale);

        return $pdf->generar($vale, $vale->despachos()->where('numero', $numero)->firstOrFail());
    }

    /** Partidas (no títulos) del presupuesto del proyecto, si ya está conforme, para elegir. */
    private function partidas(int $proyectoId): array
    {
        $p = Presupuesto::where('proyecto_id', $proyectoId)->whereNotNull('base_fijada_en')->first();
        if (! $p) {
            return [];
        }

        return PresupuestoPartida::where('presupuesto_id', $p->id)->where('es_titulo', false)->orderBy('orden')
            ->get(['id', 'item', 'descripcion', 'centro_costo', 'unidad', 'metrado'])
            ->map(fn ($x) => ['id' => $x->id, 'item' => $x->item, 'descripcion' => $x->descripcion, 'centro_costo' => $x->centro_costo, 'unidad' => $x->unidad, 'metrado' => $x->metrado])
            ->all();
    }

    /** @return Collection<int, Empleado> */
    protected function lugares(CuentaEmpleado $cuenta): Collection
    {
        return $cuenta->empleadosActivos()->with(['area:id,nombre,tipo', 'proyecto:id,codigo,nombre'])->orderBy('proyecto_id')->orderBy('id')->get();
    }

    private function lugar(CuentaEmpleado $cuenta, int $empleadoId): Empleado
    {
        $l = $this->lugares($cuenta)->firstWhere('id', $empleadoId);
        if (! $l) {
            throw ValidationException::withMessages(['empleado_id' => ['Ese lugar de trabajo no es tuyo o ya no está activo.']]);
        }

        return $l;
    }

    /** El vale es de un área y proyecto donde trabaja (si no, no existe para él). */
    private function verificarArea(CuentaEmpleado $cuenta, ValeSalida $v): void
    {
        abort_unless($v->empresa_id === $cuenta->empresa_id
            && $this->lugares($cuenta)->contains(fn ($l) => $l->area_id === $v->area_id && $l->proyecto_id === $v->proyecto_id), 404);
    }

    private function lugarDelVale(CuentaEmpleado $cuenta, ValeSalida $v, callable $condicion): Empleado
    {
        $l = $this->lugares($cuenta)->first(fn ($l) => $l->area_id === $v->area_id && $l->proyecto_id === $v->proyecto_id && $condicion($l));
        if (! $l) {
            throw ValidationException::withMessages(['vale' => ['No puedes hacer esto con este vale.']]);
        }

        return $l;
    }

    protected function cuenta(Request $request): CuentaEmpleado
    {
        $cuenta = $request->user();
        abort_unless($cuenta instanceof CuentaEmpleado, 403);

        return $cuenta;
    }
}
