<?php

namespace App\Http\Controllers;

use App\Models\Almacen;
use App\Models\Area;
use App\Models\CuentaEmpleado;
use App\Models\DevolucionAlmacen;
use App\Models\DevolucionAlmacenItem;
use App\Models\Empleado;
use App\Models\Material;
use App\Models\MovimientoAlmacen;
use App\Models\TrasladoAlmacenSalida;
use App\Models\UnidadMedida;
use App\Services\AlmacenesACargo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/**
 * «Salida de material entre almacenes» (hoja «Parte de almacenero de
 * proyecto»): el responsable del almacén de obra devuelve lo que le
 * prestaron por un movimiento entre almacenes al almacén que lo prestó.
 * - «Material prestado»: lo que falta devolver; elige cuánto, de qué fila
 *   de su stock, estado, condición y la guía de salida; el stock baja.
 * - «Salida de material entre almacenes»: lo enviado, con la fecha de
 *   recepción y si llegó conforme cuando el otro almacén lo recibe; anula
 *   mientras está en ruta.
 * Solo los almacenes a su cargo.
 */
class DevolucionSalidaController extends Controller
{
    /** Mis almacenes y los textos de estado y condición. */
    public function opciones(Request $request)
    {
        return response()->json([
            'almacenes' => $this->misAlmacenes($request)->map(fn ($a) => EnvioAlmacenController::almacen($a))->values(),
            'estados_material' => collect(TrasladoAlmacenSalida::ESTADOS_MATERIAL)->map(fn ($t, $v) => ['valor' => $v, 'texto' => $t])->values(),
            'condiciones' => collect(TrasladoAlmacenSalida::CONDICIONES)->map(fn ($t, $v) => ['valor' => $v, 'texto' => $t])->values(),
        ]);
    }

    /**
     * Lo prestado a mis almacenes que falta devolver (?almacen_id), con las
     * filas de su stock donde está ese material para elegir de dónde sale.
     */
    public function prestamos(Request $request)
    {
        $request->validate(['almacen_id' => ['nullable', 'integer']]);
        $mios = $this->misAlmacenes($request);
        if ($request->query('almacen_id')) {
            $mios = $mios->only([(int) $request->query('almacen_id')]);
        }
        $todos = Almacen::whereIn('id', $mios->keys())->orWhereIn('id', function ($q) use ($mios) {
            $q->select('almacen_origen_id')->from('traslados_almacen')->whereIn('almacen_destino_id', $mios->keys());
        })->get(['id', 'codigo', 'nombre', 'tipo'])->keyBy('id');
        $unidades = fn ($ids) => UnidadMedida::whereIn('id', $ids)->pluck('nombre', 'id');
        $res = collect();
        foreach ($mios as $almacen) {
            $prestamos = DevolucionAlmacen::prestamos($almacen->id);
            if ($prestamos->isEmpty()) {
                continue;
            }
            $stock = MovimientoAlmacen::stockPorUbicacion([$almacen->id]);
            $areas = Area::whereIn('id', $stock->pluck('area_id')->filter()->unique())->pluck('nombre', 'id');
            $um = $unidades($prestamos->pluck('unidad_medida_id')->unique());
            $codigos = Material::whereIn('id', $prestamos->pluck('material_id')->filter()->unique())->pluck('codigo', 'id');
            foreach ($prestamos as $p) {
                $filas = $stock->filter(fn ($f) => (int) $f->unidad_medida_id === (int) $p->unidad_medida_id
                    && ($p->material_id ? (int) $f->material_id === (int) $p->material_id : ($f->material_id === null && $f->descripcion === $p->descripcion)))
                    ->map(fn ($f) => [
                        'clave' => self::claveFila($f->area_id, $f->ubicacion, $f->codigo_inventario),
                        'area_id' => $f->area_id,
                        'area' => $f->area_id ? ($areas[$f->area_id] ?? null) : 'INVENTARIO INICIAL',
                        'ubicacion' => $f->ubicacion,
                        'codigo_inventario' => $f->codigo_inventario,
                        'stock' => (float) $f->stock,
                    ])->values();
                $sugerida = self::claveFila($p->fila_area_id, $p->fila_ubicacion, $p->fila_codigo);
                $res->push([
                    'traslado_salida_id' => $p->traslado_salida_id,
                    'almacen' => EnvioAlmacenController::almacen($almacen),
                    'prestamo' => str_pad((string) $p->correlativo, 4, '0', STR_PAD_LEFT).'-'.$p->anio,
                    'prestamo_item' => $p->item,
                    'presto' => ($d = $todos->get($p->almacen_destino_id)) ? ['id' => $d->id, 'codigo' => $d->codigo, 'nombre' => $d->nombre] : null,
                    'material_id' => $p->material_id,
                    'codigo' => $p->material_id ? ($codigos[$p->material_id] ?? null) : null,
                    'descripcion' => $p->descripcion,
                    'unidad' => $um[$p->unidad_medida_id] ?? null,
                    'codigo_inventario' => $p->codigo_inventario,
                    'estado_material' => $p->estado_material,
                    'condicion' => $p->condicion,
                    'guias_compra' => $p->guias_compra,
                    'guia_traslado' => $p->guia_traslado,
                    'tiempo_uso' => $p->tiempo_uso,
                    'fecha_recepcion' => $p->fecha_recepcion,
                    'prestado' => (float) $p->prestado,
                    'devuelto' => (float) $p->devuelto,
                    'pendiente' => (float) $p->pendiente,
                    'filas' => $filas,
                    // La fila donde entró el préstamo, si todavía tiene stock; si no, la primera.
                    'fila' => $filas->firstWhere('clave', $sugerida)['clave'] ?? $filas->first()['clave'] ?? null,
                ]);
            }
        }

        return response()->json(['data' => $res->values()]);
    }

    /**
     * Devolver: almacen_id (la obra) e items con traslado_salida_id,
     * cantidad, fila (area_id, ubicacion, codigo_inventario), estado_material,
     * condicion y guia_salida.
     */
    public function store(Request $request)
    {
        $data = $request->validate([
            'almacen_id' => ['required', 'integer'],
            'items' => ['nullable', 'array', 'max:200'],
            'items.*.traslado_salida_id' => ['nullable', 'integer'],
            'items.*.cantidad' => ['nullable'],
            'items.*.area_id' => ['nullable', 'integer'],
            'items.*.ubicacion' => ['nullable', 'string', 'max:50'],
            'items.*.codigo_inventario' => ['nullable', 'string', 'max:50'],
            'items.*.estado_material' => ['nullable', 'string'],
            'items.*.condicion' => ['nullable', 'string'],
            'items.*.guia_salida' => ['nullable', 'string', 'max:30'],
        ]);
        $almacen = $this->misAlmacenes($request)->get((int) $data['almacen_id']);
        abort_unless($almacen, 404, 'Ese almacén no está a tu cargo.');
        $items = array_map(fn ($it) => [
            'traslado_salida_id' => $it['traslado_salida_id'] ?? null,
            'cantidad' => $it['cantidad'] ?? null,
            'area_id' => $it['area_id'] ?? null,
            'ubicacion' => $it['ubicacion'] ?? null,
            'codigo_inventario' => $it['codigo_inventario'] ?? null,
            'estado_material' => $it['estado_material'] ?? null,
            'condicion' => $it['condicion'] ?? null,
            'guia_salida' => $it['guia_salida'] ?? null,
        ], $data['items'] ?? []);
        $hechas = DevolucionAlmacen::enviar($this->empleados($request)[$almacen->responsable_id], $almacen, $items);
        $n = $hechas->sum(fn ($d) => $d->items->count());

        return response()->json([
            'message' => ($n === 1 ? 'Se envió 1 material' : "Se enviaron $n materiales").' (devolución '.$hechas->pluck('numero')->implode(', ').'): el stock bajó y el almacén que lo prestó ya lo ve para recibirlo.',
            'data' => $hechas->pluck('id'),
        ], 201);
    }

    /** Lo devuelto desde mis almacenes. Filtros ?estado, ?almacen_id, ?buscar. */
    public function index(Request $request)
    {
        $request->validate([
            'estado' => ['nullable', Rule::in(array_keys(DevolucionAlmacenItem::ESTADOS))],
            'almacen_id' => ['nullable', 'integer'],
            'buscar' => ['nullable', 'string', 'max:100'],
            'por_pagina' => ['nullable', 'integer', 'min:5', 'max:100'],
        ]);
        $ids = $this->misAlmacenes($request)->keys();
        $base = fn () => DevolucionAlmacenItem::whereHas('devolucion', fn ($d) => $d->whereIn('almacen_origen_id', $ids));
        $q = self::consulta()->whereHas('devolucion', fn ($d) => $d->whereIn('almacen_origen_id', $ids));
        self::filtrar($q, $request);
        $pagina = $q->paginate((int) ($request->query('por_pagina') ?: 20));

        return response()->json([
            'data' => collect($pagina->items())->map(fn ($i) => self::fila($i))->values(),
            'total' => $pagina->total(),
            'pagina' => $pagina->currentPage(),
            'por_pagina' => $pagina->perPage(),
            'por_estado' => $base()->selectRaw('estado, COUNT(*) AS n')->groupBy('estado')->pluck('n', 'estado'),
        ]);
    }

    public function anular(Request $request, DevolucionAlmacenItem $item)
    {
        $data = $request->validate(['motivo' => ['nullable', 'string', 'max:300']]);
        $almacen = $this->misAlmacenes($request)->get($item->devolucion->almacen_origen_id);
        abort_unless($almacen, 404, 'Esa devolución no es de un almacén a tu cargo.');
        $item->anular($this->empleados($request)[$almacen->responsable_id], $data['motivo'] ?? null);

        return response()->json(['message' => 'Anulado: el material volvió a tu stock.', 'data' => self::fila(self::consulta()->findOrFail($item->id))]);
    }

    // ───────────────────────── Para reusar (recepción y consulta) ─────────────────────────

    public static function consulta(): Builder
    {
        return DevolucionAlmacenItem::query()
            ->with(['devolucion.origen:id,codigo,nombre,tipo', 'devolucion.destino:id,codigo,nombre,tipo', 'trasladoItem.traslado:id,anio,correlativo',
                'trasladoItem:id,traslado_almacen_id,item,tiempo_uso,guia', 'area:id,nombre', 'material:id,codigo', 'unidadMedida:id,nombre'])
            ->orderByDesc('devolucion_almacen_id')->orderBy('item');
    }

    /** Filtros ?estado, ?almacen_id (origen o destino) y ?buscar (descripción, código, número, guías). */
    public static function filtrar(Builder $q, Request $request): void
    {
        $q->when($request->query('estado'), fn ($w, $e) => $w->where('estado', $e))
            ->when($request->query('almacen_id'), fn ($w, $a) => $w->whereHas('devolucion', fn ($d) => $d->where(fn ($o) => $o->where('almacen_origen_id', $a)->orWhere('almacen_destino_id', $a))));
        $buscar = trim((string) $request->query('buscar'));
        if ($buscar !== '') {
            $like = '%'.str_replace(['%', '_'], ['\%', '\_'], mb_strtoupper($buscar)).'%';
            $q->where(fn ($w) => $w->where('descripcion', 'like', $like)->orWhere('guia_salida', 'like', $like)->orWhere('guia_entrada', 'like', $like)
                ->orWhere('codigo_inventario', 'like', $like)
                ->orWhereHas('devolucion', fn ($d) => $d->whereRaw("LPAD(correlativo::text, 4, '0') || '-' || anio LIKE ?", [$like])));
        }
    }

    public static function fila(DevolucionAlmacenItem $i): array
    {
        $alm = fn (?Almacen $a) => $a ? ['id' => $a->id, 'codigo' => $a->codigo, 'nombre' => $a->nombre, 'tipo_texto' => Almacen::TIPOS[$a->tipo] ?? $a->tipo] : null;
        $t = $i->trasladoItem;

        return [
            'id' => $i->id,
            'devolucion_id' => $i->devolucion_almacen_id,
            'numero' => $i->devolucion->numero,
            'item' => $i->item,
            'fecha' => $i->devolucion->created_at,
            'almacenero' => $i->devolucion->empleado_nombre,
            'origen' => $alm($i->devolucion->origen),
            'destino' => $alm($i->devolucion->destino),
            'prestamo' => $t?->traslado?->numero,
            'prestamo_item' => $t?->item,
            'tiempo_uso' => $t?->tiempo_uso,
            'material_id' => $i->material_id,
            'codigo' => $i->material?->codigo,
            'descripcion' => $i->descripcion,
            'unidad' => $i->unidadMedida?->nombre,
            'cantidad' => (float) $i->cantidad,
            'area' => $i->area_id ? $i->area?->nombre : 'INVENTARIO INICIAL',
            'ubicacion' => $i->ubicacion,
            'codigo_inventario' => $i->codigo_inventario,
            'estado_material' => $i->estado_material,
            'estado_material_texto' => TrasladoAlmacenSalida::ESTADOS_MATERIAL[$i->estado_material] ?? $i->estado_material,
            'condicion' => $i->condicion,
            'condicion_texto' => TrasladoAlmacenSalida::CONDICIONES[$i->condicion] ?? $i->condicion,
            'guias_compra' => $i->guias_compra,
            'guia_salida' => $i->guia_salida,
            'fecha_salida' => $i->devolucion->fecha_salida?->toDateString(),
            'estado' => $i->estado,
            'estado_texto' => DevolucionAlmacenItem::ESTADOS[$i->estado] ?? $i->estado,
            'guia_entrada' => $i->guia_entrada,
            'cantidad_recibida' => $i->cantidad_recibida === null ? null : (float) $i->cantidad_recibida,
            'fecha_recepcion' => $i->fecha_recepcion?->toDateString(),
            'ubicacion_sede' => $i->ubicacion_sede,
            'agregar_almacen' => $i->agregar_almacen,
            'faltante' => $i->cantidad_recibida === null ? null : round((float) $i->cantidad - (float) $i->cantidad_recibida, 3),
            'comentario' => $i->comentario,
            'motivo_anulacion' => $i->motivo_anulacion,
        ];
    }

    /** «área|ubicación|código» de una fila del stock, para elegirla en la pantalla. */
    private static function claveFila(?int $area, ?string $ubicacion, ?string $codigo): string
    {
        return ($area ?? '').'|'.($ubicacion ?? '').'|'.($codigo ?? '');
    }

    // ───────────────────────── Ayudas ─────────────────────────

    private function misAlmacenes(Request $request): Collection
    {
        return AlmacenesACargo::almacenes($this->cuenta($request));
    }

    /** @return Collection<int, Empleado> */
    private function empleados(Request $request): Collection
    {
        return AlmacenesACargo::empleados($this->cuenta($request));
    }

    private function cuenta(Request $request): CuentaEmpleado
    {
        $cuenta = $request->user();
        abort_unless($cuenta instanceof CuentaEmpleado, 403);

        return $cuenta;
    }
}
