<?php

namespace App\Http\Controllers;

use App\Models\Almacen;
use App\Models\CuentaEmpleado;
use App\Models\Empleado;
use App\Models\Material;
use App\Models\MovimientoAlmacen;
use App\Models\Requerimiento;
use App\Models\TrasladoAlmacen;
use App\Models\TrasladoAlmacenItem;
use App\Models\TrasladoAlmacenSalida;
use App\Models\UnidadMedida;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * «Movimiento entre almacenes», parte del logístico (hoja «Parte de
 * logístico»): 1) elige el almacén de origen; 2) busca el material en su
 * stock, escribe la cantidad, el requerimiento de referencia (con su ítem;
 * el área sale del requerimiento) y el almacén de destino; 3) solicita la
 * autorización al responsable del almacén y espera su aprobación. Ve el
 * estado, la guía, el tiempo de uso y la fecha de salida, y anula mientras
 * no salió.
 */
class TrasladoAlmacenController extends Controller
{
    public function opciones(Request $request)
    {
        $empresaId = $this->cuenta($request)->empresa_id;
        $almacenes = Almacen::where('empresa_id', $empresaId)->where('estado', 'activo')
            ->with(['proyecto:id,codigo,nombre', 'responsable:id,nombre_completo'])
            ->orderByRaw("CASE tipo WHEN 'sede_central' THEN 1 WHEN 'proyecto' THEN 2 ELSE 3 END")->orderBy('nombre')
            ->get()->map(fn (Almacen $a) => EnvioAlmacenController::almacen($a))->values();

        return response()->json([
            'almacenes' => $almacenes,
            'estados' => collect(TrasladoAlmacenItem::ESTADOS)->map(fn ($t, $v) => ['valor' => $v, 'texto' => $t])->values(),
        ]);
    }

    /** Paso 2 «Consultar material»: el stock del almacén de origen por material, con lo que está libre. */
    public function stock(Request $request)
    {
        $request->validate(['almacen_id' => ['required', 'integer'], 'buscar' => ['nullable', 'string', 'max:100']]);
        $almacen = $this->almacenDeEmpresa($request, (int) $request->query('almacen_id'));
        $buscar = mb_strtoupper(trim((string) $request->query('buscar')));

        $filas = MovimientoAlmacen::stockPorUbicacion([$almacen->id]);
        $codigos = Material::whereIn('id', $filas->pluck('material_id')->filter()->unique())->pluck('codigo', 'id');
        $unidades = UnidadMedida::whereIn('id', $filas->pluck('unidad_medida_id')->unique())->get(['id', 'nombre', 'abreviatura'])->keyBy('id');

        $data = $filas->groupBy(fn ($f) => ($f->material_id ?: 'd:'.$f->descripcion).'|'.$f->unidad_medida_id)
            ->map(function ($g) use ($almacen, $codigos, $unidades) {
                $f = $g->first();
                $stock = round((float) $g->sum('stock'), 3);

                return [
                    'material_id' => $f->material_id,
                    'codigo' => $f->material_id ? ($codigos[$f->material_id] ?? null) : null,
                    'descripcion' => $f->descripcion,
                    'unidad_medida_id' => $f->unidad_medida_id,
                    'unidad' => $unidades[$f->unidad_medida_id]?->nombre,
                    'stock' => $stock,
                    'libre' => max(0, TrasladoAlmacen::disponible($almacen->id, $f->material_id, $f->descripcion, $f->unidad_medida_id)),
                    'codigos_inventario' => $g->pluck('codigo_inventario')->filter()->values(),
                ];
            })
            ->filter(fn ($r) => $buscar === '' || str_contains(mb_strtoupper($r['descripcion']), $buscar) || str_contains(mb_strtoupper((string) $r['codigo']), $buscar)
                || $r['codigos_inventario']->contains(fn ($c) => str_contains($c, $buscar)))
            ->sortBy('descripcion')->values();

        return response()->json(['data' => $data]);
    }

    /**
     * Requerimientos aprobados para elegir el de referencia (y su ítem).
     * ?buscar=0001-0007-2026 o parte; ?item=ID trae el requerimiento de ese ítem.
     */
    public function requerimientos(Request $request)
    {
        $request->validate(['buscar' => ['nullable', 'string', 'max:50'], 'item' => ['nullable', 'integer']]);
        $empresaId = $this->cuenta($request)->empresa_id;
        $buscar = trim((string) $request->query('buscar'));
        $q = Requerimiento::where('empresa_id', $empresaId)->whereIn('estado', Requerimiento::ESTADOS_LOGISTICA)
            ->with(['items' => fn ($i) => $i->orderBy('item'), 'items.unidadMedida:id,nombre', 'proyecto:id,codigo']);
        if ($request->filled('item')) {
            $q->whereHas('items', fn ($i) => $i->whereKey((int) $request->query('item')));
        } elseif ($buscar !== '') {
            $like = '%'.str_replace(['%', '_'], ['\%', '\_'], mb_strtoupper($buscar)).'%';
            $q->where(fn ($w) => $w->whereRaw("LPAD(correlativo::text, 4, '0') || '-' || LPAD(codigo_area::text, 4, '0') || '-' || anio LIKE ?", [$like])
                ->orWhere('area_nombre', 'like', $like));
        }

        return response()->json(['data' => $q->orderByDesc('id')->limit(20)->get()->map(fn (Requerimiento $r) => [
            'id' => $r->id,
            'numero' => $r->numero,
            'area_id' => $r->area_id,
            'area' => $r->area_nombre,
            'proyecto_id' => $r->proyecto_id,
            'proyecto' => $r->proyecto?->codigo,
            'items' => $r->items->map(fn ($i) => [
                'id' => $i->id, 'item' => $i->item, 'material_id' => $i->material_id, 'descripcion' => $i->descripcion,
                'unidad' => $i->unidadMedida?->nombre, 'cantidad' => (float) $i->cantidad,
            ])->values(),
        ])->values()]);
    }

    /** Paso 3 «Solicitar autorización al responsable». */
    public function store(Request $request)
    {
        $data = $request->validate([
            'almacen_origen_id' => ['required', 'integer'],
            'almacen_destino_id' => ['required', 'integer'],
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.requerimiento_item_id' => ['required', 'integer'],
            'items.*.material_id' => ['nullable', 'integer'],
            'items.*.descripcion' => ['nullable', 'string', 'max:300'],
            'items.*.unidad_medida_id' => ['required', 'integer'],
            'items.*.cantidad' => ['required'],
        ], [
            'almacen_origen_id.required' => 'Elige el almacén de origen.',
            'almacen_destino_id.required' => 'Elige el almacén de destino.',
            'items.required' => 'Agrega al menos un material.',
            'items.*.requerimiento_item_id.required' => 'Elige el requerimiento de referencia y su ítem.',
            'items.*.cantidad.required' => 'Escribe la cantidad.',
        ]);
        $cuenta = $this->cuenta($request);
        $origen = $this->almacenDeEmpresa($request, (int) $data['almacen_origen_id']);
        $destino = $this->almacenDeEmpresa($request, (int) $data['almacen_destino_id']);
        $t = TrasladoAlmacen::solicitar($this->logistico($cuenta), $origen, $destino, $data['items']);

        return response()->json([
            'message' => 'Solicitud '.$t->numero.' enviada: espera la aprobación del responsable del almacén '.$origen->codigo.'.',
            'data' => ['id' => $t->id, 'numero' => $t->numero],
        ], 201);
    }

    /** Lista de lo pedido (una fila por material), con filtros. */
    public function index(Request $request)
    {
        $request->validate([
            'estado' => ['nullable', Rule::in(array_keys(TrasladoAlmacenItem::ESTADOS))],
            'almacen_id' => ['nullable', 'integer'],
            'buscar' => ['nullable', 'string', 'max:100'],
            'por_pagina' => ['nullable', 'integer', 'min:5', 'max:100'],
        ]);
        $empresaId = $this->cuenta($request)->empresa_id;
        $q = self::consulta()->whereHas('traslado', fn ($t) => $t->where('empresa_id', $empresaId));
        self::filtrar($q, $request);
        $pagina = $q->paginate((int) ($request->query('por_pagina') ?: 20));
        $porEstado = TrasladoAlmacenItem::whereHas('traslado', fn ($t) => $t->where('empresa_id', $empresaId))
            ->selectRaw('estado, COUNT(*) AS n')->groupBy('estado')->pluck('n', 'estado');

        return response()->json([
            'data' => collect($pagina->items())->map(fn ($i) => self::fila($i))->values(),
            'total' => $pagina->total(),
            'pagina' => $pagina->currentPage(),
            'por_pagina' => $pagina->perPage(),
            'por_estado' => $porEstado,
        ]);
    }

    public function anular(Request $request, TrasladoAlmacenItem $item)
    {
        $data = $request->validate(['motivo' => ['nullable', 'string', 'max:300']]);
        abort_unless($item->traslado->empresa_id === $this->cuenta($request)->empresa_id, 404);
        $item->anular($data['motivo'] ?? null);

        return response()->json(['message' => 'Ítem anulado.', 'data' => self::fila(self::consulta()->findOrFail($item->id))]);
    }

    // ─────────── Formato común (lo usan también las pantallas de los almaceneros) ───────────

    /** Consulta con todo lo que muestra una fila. */
    public static function consulta(): Builder
    {
        return TrasladoAlmacenItem::query()
            ->with(['traslado.origen:id,codigo,nombre,tipo', 'traslado.destino:id,codigo,nombre,tipo', 'requerimiento:id,correlativo,codigo_area,anio',
                'requerimientoItem:id,item', 'area:id,nombre', 'material:id,codigo', 'unidadMedida:id,nombre', 'salidas.area:id,nombre'])
            ->orderByDesc('traslado_almacen_id')->orderBy('item');
    }

    /** Filtros ?estado, ?almacen_id (origen o destino) y ?buscar (descripción, número, guía). */
    public static function filtrar(Builder $q, Request $request): void
    {
        $q->when($request->query('estado'), fn ($w, $e) => $w->where('estado', $e))
            ->when($request->query('almacen_id'), fn ($w, $a) => $w->whereHas('traslado', fn ($t) => $t->where(fn ($o) => $o->where('almacen_origen_id', $a)->orWhere('almacen_destino_id', $a))));
        $buscar = trim((string) $request->query('buscar'));
        if ($buscar !== '') {
            $like = '%'.str_replace(['%', '_'], ['\%', '\_'], mb_strtoupper($buscar)).'%';
            $q->where(fn ($w) => $w->where('descripcion', 'like', $like)->orWhere('guia', 'like', $like)
                ->orWhereHas('traslado', fn ($t) => $t->whereRaw("LPAD(correlativo::text, 4, '0') || '-' || anio LIKE ?", [$like])));
        }
    }

    public static function fila(TrasladoAlmacenItem $i): array
    {
        $alm = fn (?Almacen $a) => $a ? ['id' => $a->id, 'codigo' => $a->codigo, 'nombre' => $a->nombre, 'tipo_texto' => Almacen::TIPOS[$a->tipo] ?? $a->tipo] : null;

        return [
            'id' => $i->id,
            'traslado_id' => $i->traslado_almacen_id,
            'numero' => $i->traslado->numero,
            'item' => $i->item,
            'fecha' => $i->traslado->created_at,
            'logistico' => $i->traslado->empleado_nombre,
            'origen' => $alm($i->traslado->origen),
            'destino' => $alm($i->traslado->destino),
            'requerimiento' => $i->requerimiento?->numero,
            'requerimiento_item' => $i->requerimientoItem?->item,
            'area' => $i->area?->nombre,
            'material_id' => $i->material_id,
            'codigo' => $i->material?->codigo,
            'descripcion' => $i->descripcion,
            'unidad' => $i->unidadMedida?->nombre,
            'cantidad' => (float) $i->cantidad,
            'estado' => $i->estado,
            'estado_texto' => TrasladoAlmacenItem::ESTADOS[$i->estado] ?? $i->estado,
            'tiempo_uso' => $i->tiempo_uso,
            'motivo_rechazo' => $i->motivo_rechazo,
            'revisado_nombre' => $i->revisado_nombre,
            'revisado_en' => $i->revisado_en,
            'guia' => $i->guia,
            'fecha_salida' => $i->fecha_salida?->toDateString(),
            'salidas' => $i->salidas->map(fn (TrasladoAlmacenSalida $s) => [
                'area' => $s->area?->nombre,
                'ubicacion' => $s->ubicacion,
                'codigo_inventario' => $s->codigo_inventario,
                'cantidad' => (float) $s->cantidad,
                'estado_material' => $s->estado_material,
                'estado_material_texto' => TrasladoAlmacenSalida::ESTADOS_MATERIAL[$s->estado_material] ?? $s->estado_material,
                'condicion' => $s->condicion,
                'condicion_texto' => TrasladoAlmacenSalida::CONDICIONES[$s->condicion] ?? $s->condicion,
                'guias' => $s->guias,
            ])->values(),
            'cantidad_recibida' => $i->cantidad_recibida === null ? null : (float) $i->cantidad_recibida,
            'fecha_recepcion' => $i->fecha_recepcion?->toDateString(),
            'ubicacion' => $i->ubicacion,
            'ubicacion_ingresante' => $i->ubicacion_ingresante,
            'agregar_almacen' => $i->agregar_almacen,
            'comentario' => $i->comentario,
            'motivo_anulacion' => $i->motivo_anulacion,
            'anulado_en' => $i->anulado_en,
        ];
    }

    // ───────────────────────── Ayudas ─────────────────────────

    private function almacenDeEmpresa(Request $request, int $id): Almacen
    {
        $a = Almacen::find($id);
        abort_unless($a && $a->empresa_id === $this->cuenta($request)->empresa_id, 404, 'Ese almacén no existe.');

        return $a;
    }

    private function logistico(CuentaEmpleado $cuenta): Empleado
    {
        return $cuenta->empleadosActivos()->whereHas('area', fn ($q) => $q->whereJsonContains('modulos', 'logistica'))
            ->orderBy('id')->firstOrFail();
    }

    private function cuenta(Request $request): CuentaEmpleado
    {
        $cuenta = $request->user();
        abort_unless($cuenta instanceof CuentaEmpleado, 403);

        return $cuenta;
    }
}
