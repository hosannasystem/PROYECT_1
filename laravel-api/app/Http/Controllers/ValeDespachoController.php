<?php

namespace App\Http\Controllers;

use App\Models\Almacen;
use App\Models\CambioUbicacionAlmacen;
use App\Models\CuentaEmpleado;
use App\Models\Empleado;
use App\Models\MovimientoAlmacen;
use App\Models\ValeSalida;
use App\Models\ValeSalidaDespacho;
use App\Models\TrasladoAlmacenSalida;
use App\Models\ValeSalidaItem;
use App\Services\AlmacenesACargo;
use App\Services\PendientesTrabajador;
use App\Services\ValeSalidaPdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * «Vales de salida por despachar» (almacenero de obra): ve los vales que las
 * áreas pidieron a los almacenes a su cargo (ya autorizados, o sin
 * autorización según el «Flujo de vales»), verifica y ENTREGA todo o en
 * partes (salida 1, salida 2…; el stock baja), imprime cada salida en A5,
 * rechaza con motivo lo que no entregará, o cierra con motivo el saldo de
 * un vale entregado en parte.
 */
class ValeDespachoController extends Controller
{
    public function opciones(Request $request)
    {
        return response()->json([
            'almacenes' => $this->misAlmacenes($request)->map(fn (Almacen $a) => ['id' => $a->id, 'codigo' => $a->codigo, 'nombre' => $a->nombre, 'proyecto' => $a->proyecto?->codigo])->values(),
            'estados_material' => collect(TrasladoAlmacenSalida::ESTADOS_MATERIAL)->map(fn ($t, $v) => ['valor' => $v, 'texto' => $t])->values(),
            'condiciones' => collect(TrasladoAlmacenSalida::CONDICIONES)->map(fn ($t, $v) => ['valor' => $v, 'texto' => $t])->values(),
        ]);
    }

    /** Herramientas por devolver de los vales retornables de sus almacenes, por trabajador. */
    public function porDevolver(Request $request)
    {
        $request->validate(PendientesTrabajador::REGLAS);
        $salidas = ValeSalida::whereIn('almacen_id', $this->misAlmacenes($request)->keys()->all());

        return response()->json(PendientesTrabajador::respuesta($salidas, $request));
    }

    public function index(Request $request)
    {
        $request->validate([
            'almacen_id' => ['nullable', 'integer'],
            'vista' => ['nullable', Rule::in(['pendientes', 'todos'])],
            'buscar' => ['nullable', 'string', 'max:100'],
        ]);
        $ids = $this->misAlmacenes($request)->keys();
        if ($request->query('almacen_id')) {
            $ids = $ids->intersect([(int) $request->query('almacen_id')])->values();
        }
        $q = self::visibles(ValeSalida::query(), $ids);
        $pendientes = (clone $q)->whereIn('estado', [ValeSalida::POR_DESPACHAR, ValeSalida::PARCIAL])->count();
        if ($request->query('vista') !== 'todos') {
            $q->whereIn('estado', [ValeSalida::POR_DESPACHAR, ValeSalida::PARCIAL]);
        }
        if ($b = trim((string) $request->query('buscar'))) {
            $q->where(function (Builder $w) use ($b) {
                $w->where('solicitante_nombre', 'ilike', "%$b%")
                    ->orWhereHas('area', fn ($a) => $a->where('nombre', 'ilike', "%$b%"))
                    ->orWhereHas('items', fn ($i) => $i->where('descripcion', 'ilike', "%$b%"));
                if (preg_match('/^(\d{1,6})(?:-(\d{4}))?$/', $b, $m)) {
                    $w->orWhere(fn ($n) => $n->where('correlativo', (int) $m[1])->when(isset($m[2]), fn ($y) => $y->where('anio', (int) $m[2])));
                }
            });
        }
        $vales = $q->with(['area:id,nombre', 'proyecto:id,codigo', 'almacen:id,codigo'])->withCount(['items', 'despachos'])
            ->orderByRaw("CASE estado WHEN 'por_despachar' THEN 0 WHEN 'parcial' THEN 1 ELSE 2 END")
            ->orderByRaw('COALESCE(autorizado_en, solicitado_en)')->limit(500)->get();

        return response()->json([
            'data' => $vales->map(fn (ValeSalida $v) => [
                'id' => $v->id,
                'numero' => $v->numero,
                'estado' => $v->estado,
                'estado_texto' => ValeSalida::ESTADOS[$v->estado] ?? $v->estado,
                'tipo' => $v->tipo,
                'area' => $v->area?->nombre,
                'proyecto' => $v->proyecto?->codigo,
                'almacen' => $v->almacen?->codigo,
                'solicitante_nombre' => $v->solicitante_nombre,
                'autorizado_nombre' => $v->autorizado_nombre,
                'solicitado_en' => $v->solicitado_en?->toIso8601String(),
                'autorizado_en' => $v->autorizado_en?->toIso8601String(),
                'items_count' => $v->items_count,
                'despachos_count' => $v->despachos_count,
            ])->values(),
            'pendientes' => $pendientes,
        ]);
    }

    public function show(Request $request, ValeSalida $vale)
    {
        $this->almacenDe($request, $vale);

        return response()->json(['data' => $this->detalle($vale)]);
    }

    public function despachar(Request $request, ValeSalida $vale)
    {
        $data = $request->validate([
            'items' => ['required', 'array', 'max:'.ValeSalida::MAXIMO_ITEMS],
            'items.*.vale_salida_item_id' => ['required', 'integer'],
            'items.*.cantidad' => ['nullable'],
            'items.*.responsables' => ['nullable', 'array', 'max:200'],
            'items.*.responsables.*.vale_salida_responsable_id' => ['required', 'integer'],
            'items.*.responsables.*.cantidad' => ['nullable'],
            'items.*.estado_material' => ['nullable', 'string', 'max:10'],
            'items.*.condicion' => ['nullable', 'string', 'max:12'],
            'recibe_nombre' => ['nullable', 'string', 'max:200'],
            'observaciones' => ['nullable', 'string', 'max:300'],
        ]);
        $quien = $this->almacenero($request, $vale);
        $d = $vale->despachar($quien, $data['items'], $data['recibe_nombre'] ?? null, $data['observaciones'] ?? null);
        $vale->refresh();

        return response()->json([
            'message' => "Salida {$d->numero} del vale {$vale->numero} entregada: el stock ya bajó.".($vale->estado === ValeSalida::PARCIAL ? ' Falta entregar una parte.' : ' El vale quedó atendido.'),
            'despacho' => $d->numero,
            'data' => $this->detalle($vale),
        ]);
    }

    public function rechazar(Request $request, ValeSalida $vale)
    {
        $vale->rechazarEnAlmacen($this->almacenero($request, $vale), $request->input('motivo'));

        return response()->json(['message' => "Vale {$vale->numero} rechazado.", 'data' => $this->detalle($vale->fresh())]);
    }

    public function cerrar(Request $request, ValeSalida $vale)
    {
        $vale->cerrarSaldo($this->almacenero($request, $vale), $request->input('motivo'));

        return response()->json(['message' => "Vale {$vale->numero} cerrado: lo que faltaba ya no se entregará.", 'data' => $this->detalle($vale->fresh())]);
    }

    /** PDF A5 del vale como se pidió. */
    public function pdfPedido(Request $request, ValeSalida $vale, ValeSalidaPdf $pdf)
    {
        $this->almacenDe($request, $vale);

        return $pdf->generar($vale);
    }

    public function pdf(Request $request, ValeSalida $vale, int $numero, ValeSalidaPdf $pdf)
    {
        $this->almacenDe($request, $vale);

        return $pdf->generar($vale, $vale->despachos()->where('numero', $numero)->firstOrFail());
    }

    // ───────────────────────── Para reusar ─────────────────────────

    /**
     * Lo que el almacén ve: ya solicitado y que no espera autorización (o
     * que ya la tuvo). Lo rechazado o anulado antes de autorizar, no.
     */
    public static function visibles(Builder $q, iterable $almacenIds): Builder
    {
        return $q->whereIn('almacen_id', collect($almacenIds)->values()->all())
            ->whereNotIn('estado', [ValeSalida::BORRADOR, ValeSalida::POR_AUTORIZAR])
            ->where(fn ($w) => $w->whereNull('autoriza_area_id')->orWhereNotNull('autorizado_por'));
    }

    /** Las entregas del vale, con lo que salió en cada una. */
    public static function despachos(ValeSalida $v): array
    {
        $items = $v->items()->pluck('item', 'id');

        return $v->despachos()->with('items.responsables.responsable')->orderBy('numero')->get()->map(fn (ValeSalidaDespacho $d) => [
            'numero' => $d->numero,
            'fecha' => $d->fecha?->toDateString(),
            'empleado_nombre' => $d->empleado_nombre,
            'recibe_nombre' => $d->recibe_nombre,
            'observaciones' => $d->observaciones,
            'items' => $d->items->map(fn ($i) => [
                'vale_salida_item_id' => $i->vale_salida_item_id,
                'item' => $items[$i->vale_salida_item_id] ?? null,
                'cantidad' => $i->cantidad,
                'estado_material' => $i->estado_material,
                'estado_material_texto' => $i->estado_material ? (TrasladoAlmacenSalida::ESTADOS_MATERIAL[$i->estado_material] ?? $i->estado_material) : null,
                'condicion' => $i->condicion,
                'condicion_texto' => $i->condicion ? (TrasladoAlmacenSalida::CONDICIONES[$i->condicion] ?? $i->condicion) : null,
                // Vale retornable: a quién se entregó.
                'responsables' => $i->responsables->map(fn ($r) => ['codigo' => $r->responsable?->trabajador_codigo, 'nombre' => $r->responsable?->trabajador_nombre, 'cantidad' => $r->cantidad])
                    ->sortBy('codigo')->values(),
            ])->sortBy('item')->values(),
        ])->values()->all();
    }

    /** Responsables (trabajadores o staff) de un ítem (vale retornable), con lo que les falta recibir. */
    public static function responsables(ValeSalidaItem $i): array
    {
        return $i->responsables->map(fn ($r) => [
            'id' => $r->id,
            'trabajador_id' => $r->trabajador_id,
            'empleado_id' => $r->empleado_id,
            'es_staff' => $r->esStaff(),
            'codigo' => $r->trabajador_codigo,
            'nombre' => $r->trabajador_nombre,
            'cantidad' => $r->cantidad,
            'cantidad_entregada' => $r->cantidad_entregada,
            'pendiente' => $r->pendiente(),
        ])->values()->all();
    }

    private function detalle(ValeSalida $v): array
    {
        $v->load(['items.responsables', 'items.unidadMedida:id,nombre,abreviatura', 'items.material:id,codigo', 'items.requerimientoItem.requerimiento', 'area:id,nombre',
            'proyecto:id,codigo,nombre', 'almacen:id,codigo,nombre', 'items.stockArea:id,nombre']);
        $hay = $v->despachos()->exists();

        return [
            'id' => $v->id,
            'numero' => $v->numero,
            'tipo' => $v->tipo,
            'tipo_texto' => ValeSalida::TIPOS[$v->tipo] ?? $v->tipo,
            'estado' => $v->estado,
            'estado_texto' => ValeSalida::ESTADOS[$v->estado] ?? $v->estado,
            'area' => $v->area?->nombre,
            'proyecto' => ['id' => $v->proyecto->id, 'codigo' => $v->proyecto->codigo, 'nombre' => $v->proyecto->nombre],
            'almacen' => ['id' => $v->almacen->id, 'codigo' => $v->almacen->codigo, 'nombre' => $v->almacen->nombre],
            'solicitante_nombre' => $v->solicitante_nombre,
            'digitado_por_nombre' => $v->digitado_por_nombre,
            'solicitado_en' => $v->solicitado_en?->toIso8601String(),
            'autorizado_nombre' => $v->autorizado_nombre,
            'autorizado_en' => $v->autorizado_en?->toIso8601String(),
            'observaciones' => $v->observaciones,
            'fecha_devolucion' => $v->fecha_devolucion?->toDateString(),
            'rechazado_nombre' => $v->rechazado_nombre,
            'motivo_rechazo' => $v->motivo_rechazo,
            'anulado_nombre' => $v->anulado_nombre,
            'motivo_anulacion' => $v->motivo_anulacion,
            'cerrado_nombre' => $v->cerrado_nombre,
            'motivo_cierre' => $v->motivo_cierre,
            'items' => $v->items->map(fn (ValeSalidaItem $i) => [
                'id' => $i->id,
                'item' => $i->item,
                'codigo' => $i->material?->codigo,
                'descripcion' => $i->descripcion,
                'unidad' => $i->unidadMedida?->abreviatura ?? $i->unidadMedida?->nombre,
                'stock_area' => $i->stockArea?->nombre,
                'ubicacion' => $i->ubicacion,
                'codigo_inventario' => $i->codigo_inventario,
                'requerimiento' => $i->requerimientoItem ? $i->requerimientoItem->requerimiento?->numero.' (ítem '.$i->requerimientoItem->item.')' : null,
                'partida_item' => $i->partida_item,
                'partida_descripcion' => $i->partida_descripcion,
                'centro_costo' => $i->centro_costo,
                'partida_pedida' => $i->partida_pedida,
                'motivo_partida' => $i->motivo_partida,
                'cantidad' => $i->cantidad,
                'cantidad_entregada' => $i->cantidad_entregada,
                'pendiente' => $i->pendiente(),
                'observaciones' => $i->observaciones,
                'es_reposicion' => $i->reposicion_de_id !== null,
                'responsables' => self::responsables($i),
                // Estado del material según su última entrada al almacén (para proponerlo).
                'estado_material' => MovimientoAlmacen::deFila(DB::table('movimientos_almacen'), $v->almacen_id, $i->clave())
                    ->where('tipo', MovimientoAlmacen::ENTRADA)->whereNotNull('estado_material')->orderByDesc('id')->value('estado_material'),
                // Lo que hay ahora en su fila del stock.
                'stock' => round(CambioUbicacionAlmacen::saldoDe($v->almacen_id, $i->clave()), 3),
            ])->values(),
            'despachos' => self::despachos($v),
            'puede' => [
                'despachar' => in_array($v->estado, [ValeSalida::POR_DESPACHAR, ValeSalida::PARCIAL], true),
                'rechazar' => $v->estado === ValeSalida::POR_DESPACHAR && ! $hay,
                'cerrar' => $v->estado === ValeSalida::PARCIAL,
            ],
        ];
    }

    private function misAlmacenes(Request $request): Collection
    {
        return AlmacenesACargo::almacenes($this->cuenta($request))->where('tipo', 'proyecto');
    }

    /** El vale es de un almacén a mi cargo y el almacén lo ve (si no, no existe para mí). */
    private function almacenDe(Request $request, ValeSalida $v): Almacen
    {
        $a = $this->misAlmacenes($request)->get($v->almacen_id);
        abort_unless($a && self::visibles(ValeSalida::whereKey($v->id), [$a->id])->exists(), 404);

        return $a;
    }

    private function almacenero(Request $request, ValeSalida $v): Empleado
    {
        $a = $this->almacenDe($request, $v);

        return AlmacenesACargo::empleados($this->cuenta($request))->get($a->responsable_id);
    }

    private function cuenta(Request $request): CuentaEmpleado
    {
        $cuenta = $request->user();
        abort_unless($cuenta instanceof CuentaEmpleado, 403);

        return $cuenta;
    }
}
