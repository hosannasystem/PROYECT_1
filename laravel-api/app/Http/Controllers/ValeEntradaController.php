<?php

namespace App\Http\Controllers;

use App\Models\CuentaEmpleado;
use App\Models\Empleado;
use App\Models\TrasladoAlmacenSalida;
use App\Models\ValeEntrada;
use App\Models\ValeEntradaItem;
use App\Models\ValeSalida;
use App\Services\ValeEntradaPdf;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * «Vales de entrada» del ÁREA (/empleado/vales-entrada): el área que pidió
 * un vale de salida RETORNABLE devuelve al almacén lo que se llevaron sus
 * trabajadores (todo o una parte). Lo guarda (borrador) y lo solicita; el
 * DIGITADOR solo guarda y lo solicita el jefe de su área.
 */
class ValeEntradaController extends Controller
{
    /** Lugares desde los que puede devolver, con sus vales de salida que tienen algo por devolver. */
    public function opciones(Request $request)
    {
        $cuenta = $this->cuenta($request);
        $lugares = $this->lugares($cuenta)->filter(fn ($e) => $e->proyecto_id !== null)->map(fn (Empleado $e) => [
            'empleado_id' => $e->id,
            'area_id' => $e->area_id,
            'area' => $e->area?->nombre,
            'proyecto' => ['id' => $e->proyecto->id, 'codigo' => $e->proyecto->codigo, 'nombre' => $e->proyecto->nombre],
            'digitador' => $e->digitador,
            'salidas' => ValeEntrada::salidasDevolvibles($e)->map(fn (ValeSalida $v) => [
                'id' => $v->id,
                'numero' => $v->numero,
                'almacen' => $v->almacen?->codigo,
                'estado_texto' => ValeSalida::ESTADOS[$v->estado] ?? $v->estado,
                'fecha_devolucion' => $v->fecha_devolucion?->toDateString(),
                'solicitante_nombre' => $v->solicitante_nombre,
            ])->values(),
        ])->values();

        return response()->json([
            'lugares' => $lugares,
            'estados' => collect(ValeEntrada::ESTADOS)->map(fn ($t, $v) => ['valor' => $v, 'texto' => $t])->values(),
        ]);
    }

    /** Lo que cada trabajador tiene por devolver de ese vale de salida. */
    public function pendientes(Request $request)
    {
        $cuenta = $this->cuenta($request);
        $request->validate(['empleado_id' => ['required', 'integer'], 'vale_salida_id' => ['required', 'integer'], 'vale_id' => ['nullable', 'integer']]);
        $lugar = $this->lugar($cuenta, (int) $request->query('empleado_id'));
        $salida = ValeSalida::where('empresa_id', $cuenta->empresa_id)->findOrFail((int) $request->query('vale_salida_id'));
        if ($m = ValeEntrada::motivoNoPuedeDevolver($lugar, $salida)) {
            throw ValidationException::withMessages(['vale_salida_id' => [$m]]);
        }

        return response()->json(['salida' => $this->salidaResumen($salida), 'filas' => ValeEntrada::porDevolver($salida, $request->query('vale_id') ? (int) $request->query('vale_id') : null)->values()]);
    }

    /** Vales de entrada de las áreas donde trabaja (todos los de esa área en ese proyecto). */
    public function index(Request $request)
    {
        $cuenta = $this->cuenta($request);
        $request->validate(['estado' => ['nullable', Rule::in(array_keys(ValeEntrada::ESTADOS))], 'buscar' => ['nullable', 'string', 'max:100'], 'vale_salida_id' => ['nullable', 'integer']]);
        $lugares = $this->lugares($cuenta)->filter(fn ($e) => $e->proyecto_id !== null);
        if ($lugares->isEmpty()) {
            return response()->json(['data' => []]);
        }
        $vales = ValeEntrada::where('empresa_id', $cuenta->empresa_id)
            ->where(function ($q) use ($lugares) {
                foreach ($lugares as $l) {
                    $q->orWhere(fn ($w) => $w->where('area_id', $l->area_id)->where('proyecto_id', $l->proyecto_id));
                }
            })
            ->when($request->query('estado'), fn ($q, $e) => $q->where('estado', $e))
            ->when($request->query('vale_salida_id'), fn ($q, $id) => $q->where('vale_salida_id', (int) $id))
            ->with(['area:id,nombre', 'proyecto:id,codigo', 'almacen:id,codigo', 'salida:id,correlativo,anio'])->withCount('items')
            ->orderByRaw("CASE estado WHEN 'borrador' THEN 0 ELSE 1 END")->orderByDesc('id')->limit(500)->get();
        if ($t = mb_strtoupper(trim((string) $request->query('buscar')))) {
            $vales = $vales->filter(fn ($v) => str_contains((string) $v->numero, $t) || str_contains((string) $v->salida?->numero, $t)
                || str_contains($v->solicitante_nombre, $t) || str_contains((string) $v->digitado_por_nombre, $t))->values();
        }

        return response()->json(['data' => $vales->map(fn ($v) => $this->resumen($v))->values()]);
    }

    public function show(Request $request, ValeEntrada $vale)
    {
        $cuenta = $this->cuenta($request);
        $this->verificarArea($cuenta, $vale);

        return response()->json(['data' => $this->detalle($cuenta, $vale)]);
    }

    public function store(Request $request)
    {
        $cuenta = $this->cuenta($request);
        $request->validate(['empleado_id' => ['required', 'integer'], 'vale_salida_id' => ['required', 'integer'], 'solicitar' => ['nullable', 'boolean'], 'items' => ['nullable', 'array', 'max:500']],
            ['vale_salida_id.required' => 'Elige el vale de salida que se devuelve.', 'empleado_id.required' => 'Elige desde qué lugar haces el vale.']);
        $lugar = $this->lugar($cuenta, (int) $request->input('empleado_id'));
        $salida = ValeSalida::where('empresa_id', $cuenta->empresa_id)->find((int) $request->input('vale_salida_id'));
        if (! $salida) {
            throw ValidationException::withMessages(['vale_salida_id' => ['Elige el vale de salida que se devuelve.']]);
        }
        $vale = ValeEntrada::guardar(null, $lugar, $salida, $request->only(['observaciones', 'items']), $request->boolean('solicitar'));

        return response()->json(['message' => $this->mensaje($vale), 'data' => $this->detalle($cuenta, $vale)], 201);
    }

    public function update(Request $request, ValeEntrada $vale)
    {
        $cuenta = $this->cuenta($request);
        $this->verificarArea($cuenta, $vale);
        $request->validate(['empleado_id' => ['required', 'integer'], 'solicitar' => ['nullable', 'boolean'], 'items' => ['nullable', 'array', 'max:500']]);
        $lugar = $this->lugar($cuenta, (int) $request->input('empleado_id'));
        $vale = ValeEntrada::guardar($vale, $lugar, $vale->salida, $request->only(['observaciones', 'items']), $request->boolean('solicitar'));

        return response()->json(['message' => $this->mensaje($vale), 'data' => $this->detalle($cuenta, $vale)]);
    }

    public function destroy(Request $request, ValeEntrada $vale)
    {
        $cuenta = $this->cuenta($request);
        $this->verificarArea($cuenta, $vale);
        $vale->borrar($this->lugarDelVale($cuenta, $vale, fn ($l) => $vale->puedeCorregir($l)));

        return response()->json(['message' => 'Vale de entrada borrado.']);
    }

    public function anular(Request $request, ValeEntrada $vale)
    {
        $cuenta = $this->cuenta($request);
        $this->verificarArea($cuenta, $vale);
        $vale->anular($this->lugarDelVale($cuenta, $vale, fn ($l) => ! $l->digitador), $request->input('motivo'));

        return response()->json(['message' => "Vale de entrada {$vale->numero} anulado.", 'data' => $this->detalle($cuenta, $vale->fresh())]);
    }

    public function pdf(Request $request, ValeEntrada $vale, ValeEntradaPdf $pdf)
    {
        $this->verificarArea($this->cuenta($request), $vale);
        abort_if($vale->estado === ValeEntrada::BORRADOR, 404);

        return $pdf->generar($vale);
    }

    // ───────────────────────── Para reusar ─────────────────────────

    private function mensaje(ValeEntrada $v): string
    {
        return match ($v->estado) {
            ValeEntrada::BORRADOR => 'Vale de entrada guardado (todavía no se solicita).',
            ValeEntrada::POR_AUTORIZAR => "Vale de entrada {$v->numero} solicitado: espera la autorización de ".($v->autorizaArea?->nombre ?? 'su área').'.',
            default => "Vale de entrada {$v->numero} solicitado: lleva las herramientas al almacén.",
        };
    }

    public static function salidaResumen(ValeSalida $s): array
    {
        return [
            'id' => $s->id,
            'numero' => $s->numero,
            'estado' => $s->estado,
            'estado_texto' => ValeSalida::ESTADOS[$s->estado] ?? $s->estado,
            'fecha_devolucion' => $s->fecha_devolucion?->toDateString(),
            'solicitante_nombre' => $s->solicitante_nombre,
            'almacen' => $s->almacen?->codigo,
        ];
    }

    public static function resumen(ValeEntrada $v): array
    {
        return [
            'id' => $v->id,
            'numero' => $v->numero,
            'tipo' => $v->tipo,
            'tipo_texto' => $v->tipo ? ValeEntrada::TIPOS[$v->tipo] : null,
            'estado' => $v->estado,
            'estado_texto' => ValeEntrada::ESTADOS[$v->estado] ?? $v->estado,
            'vale_salida_id' => $v->vale_salida_id,
            'vale_salida' => $v->salida?->numero,
            'area' => $v->area?->nombre,
            'proyecto' => $v->proyecto?->codigo,
            'almacen' => $v->almacen?->codigo,
            'solicitante_nombre' => $v->solicitante_nombre,
            'digitado_por_nombre' => $v->digitado_por_nombre,
            'autorizado_nombre' => $v->autorizado_nombre,
            'rechazado_nombre' => $v->rechazado_nombre,
            'recibido_nombre' => $v->recibido_nombre,
            'items_count' => $v->items_count ?? $v->items()->count(),
            'solicitado_en' => $v->solicitado_en?->toIso8601String(),
            'recibido_en' => $v->recibido_en?->toIso8601String(),
            'actualizado_en' => $v->updated_at?->toIso8601String(),
        ];
    }

    /** Todo el vale de entrada, para cualquiera que lo ve (área, autorizador, almacén). */
    public static function datos(ValeEntrada $v): array
    {
        $v->load(['items.salidaItem.unidadMedida:id,nombre,abreviatura', 'items.salidaItem.material:id,codigo', 'items.salidaItem.stockArea:id,nombre', 'items.reposicion',
            'salida.almacen:id,codigo', 'autorizaArea:id,nombre', 'area:id,nombre', 'proyecto:id,codigo,nombre', 'almacen:id,codigo,nombre', 'creador:id,nombre_completo']);

        return array_merge(self::resumen($v), [
            'proyecto' => ['id' => $v->proyecto->id, 'codigo' => $v->proyecto->codigo, 'nombre' => $v->proyecto->nombre],
            'almacen' => ['id' => $v->almacen->id, 'codigo' => $v->almacen->codigo, 'nombre' => $v->almacen->nombre],
            'salida' => self::salidaResumen($v->salida),
            'area_id' => $v->area_id,
            'empleado_id' => $v->empleado_id,
            'creado_por' => $v->creado_por,
            'creado_nombre' => $v->creador?->nombre_completo,
            'observaciones' => $v->observaciones,
            'formato_version' => $v->formato_version,
            'formato_fecha' => $v->formato_fecha?->toDateString(),
            'autoriza_area' => $v->autorizaArea?->nombre,
            'autorizado_en' => $v->autorizado_en?->toIso8601String(),
            'motivo_rechazo' => $v->motivo_rechazo,
            'anulado_nombre' => $v->anulado_nombre,
            'motivo_anulacion' => $v->motivo_anulacion,
            'fecha_devolucion' => $v->fecha_devolucion?->toDateString(),
            'observaciones_almacen' => $v->observaciones_almacen,
            'items' => $v->items->map(function (ValeEntradaItem $i) {
                $s = $i->salidaItem;

                return [
                    'id' => $i->id,
                    'item' => $i->item,
                    'vale_salida_item_id' => $i->vale_salida_item_id,
                    'salida_item' => $s->item,
                    'vale_salida_responsable_id' => $i->vale_salida_responsable_id,
                    'codigo' => $s->material?->codigo,
                    'descripcion' => $s->descripcion,
                    'unidad' => $s->unidadMedida?->abreviatura ?? $s->unidadMedida?->nombre,
                    'stock_area' => $s->stockArea?->nombre,
                    'codigo_inventario' => $s->codigo_inventario,
                    'ubicacion_salida' => $s->ubicacion,
                    'partida_item' => $s->partida_item,
                    'partida_descripcion' => $s->partida_descripcion,
                    'centro_costo' => $s->centro_costo,
                    'trabajador_codigo' => $i->trabajador_codigo,
                    'trabajador_nombre' => $i->trabajador_nombre,
                    'cantidad' => $i->cantidad,
                    'comentario' => $i->comentario,
                    'cantidad_recibida' => $i->cantidad_recibida,
                    'estado_material' => $i->estado_material,
                    'estado_material_texto' => $i->estado_material ? (TrasladoAlmacenSalida::ESTADOS_MATERIAL[$i->estado_material] ?? $i->estado_material) : null,
                    'condicion' => $i->condicion,
                    'condicion_texto' => $i->condicion ? (TrasladoAlmacenSalida::CONDICIONES[$i->condicion] ?? $i->condicion) : null,
                    'ubicacion' => $i->ubicacion,
                    'comentario_almacen' => $i->comentario_almacen,
                    'malogrado' => $i->volvioMalogrado(),
                    // Reposición: el ítem nuevo del vale de salida que lo reemplaza.
                    'reposicion' => $i->reposicion ? ['item' => $i->reposicion->item, 'codigo_inventario' => $i->reposicion->codigo_inventario,
                        'cantidad' => $i->reposicion->cantidad, 'cantidad_entregada' => $i->reposicion->cantidad_entregada] : null,
                ];
            })->values(),
        ]);
    }

    protected function detalle(CuentaEmpleado $cuenta, ValeEntrada $v): array
    {
        $lugares = $this->lugares($cuenta);
        $corrige = $lugares->first(fn ($l) => $v->puedeCorregir($l));
        $delArea = $lugares->first(fn ($l) => ! $l->digitador && $l->area_id === $v->area_id && $l->proyecto_id === $v->proyecto_id);

        return array_merge(self::datos($v), [
            'mi_empleado_id' => $corrige?->id ?? $delArea?->id,
            'puede' => [
                'corregir' => (bool) $corrige,
                'solicitar' => $corrige !== null && ! $corrige->digitador,
                'borrar' => (bool) $corrige,
                'anular' => $delArea !== null && in_array($v->estado, ValeEntrada::EN_TRAMITE, true),
            ],
        ]);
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

    private function verificarArea(CuentaEmpleado $cuenta, ValeEntrada $v): void
    {
        abort_unless($v->empresa_id === $cuenta->empresa_id
            && $this->lugares($cuenta)->contains(fn ($l) => $l->area_id === $v->area_id && $l->proyecto_id === $v->proyecto_id), 404);
    }

    private function lugarDelVale(CuentaEmpleado $cuenta, ValeEntrada $v, callable $condicion): Empleado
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
