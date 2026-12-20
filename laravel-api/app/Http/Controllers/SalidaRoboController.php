<?php

namespace App\Http\Controllers;

use App\Models\Almacen;
use App\Models\Area;
use App\Models\CuentaEmpleado;
use App\Models\Empleado;
use App\Models\Material;
use App\Models\MovimientoAlmacen;
use App\Models\Requerimiento;
use App\Models\SalidaRoboAlmacen;
use App\Models\TrasladoAlmacenSalida;
use App\Models\UnidadMedida;
use App\Services\AlmacenesACargo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * «Salida de material de almacén por caso de robo o extravío» (hojas del
 * almacenero de proyecto y del de sede principal): el responsable del
 * almacén elige una fila de su stock, escribe cantidad, estado, condición,
 * motivo, fecha del robo, comentario y documento sustentatorio, y da SALIDA:
 * el stock baja al instante (sin aprobación). Ve lo registrado y puede
 * anularlo con motivo (el material vuelve). Solo los almacenes a su cargo.
 */
class SalidaRoboController extends Controller
{
    /** Mis almacenes y los textos de estado, condición y motivo. */
    public function opciones(Request $request)
    {
        return response()->json([
            'almacenes' => $this->misAlmacenes($request)->map(fn ($a) => EnvioAlmacenController::almacen($a))->values(),
            'estados_material' => self::lista(TrasladoAlmacenSalida::ESTADOS_MATERIAL),
            'condiciones' => self::lista(TrasladoAlmacenSalida::CONDICIONES),
            'motivos' => self::lista(SalidaRoboAlmacen::MOTIVOS),
            'hoy' => now()->setTimezone(Requerimiento::ZONA)->toDateString(),
        ]);
    }

    /**
     * Las filas del stock de mis almacenes (?almacen_id) para elegir qué se
     * robó o extravió, con su guía de compra y ref. de requerimiento.
     */
    public function stock(Request $request)
    {
        $request->validate(['almacen_id' => ['nullable', 'integer']]);
        $mios = $this->misAlmacenes($request);
        if ($request->query('almacen_id')) {
            $mios = $mios->only([(int) $request->query('almacen_id')]);
        }
        $stock = MovimientoAlmacen::stockPorUbicacion($mios->keys());
        if ($stock->isEmpty()) {
            return response()->json(['data' => []]);
        }
        $areas = Area::whereIn('id', $stock->pluck('area_id')->filter()->unique())->pluck('nombre', 'id');
        $unidades = UnidadMedida::whereIn('id', $stock->pluck('unidad_medida_id')->unique())->pluck('nombre', 'id');
        $codigos = Material::whereIn('id', $stock->pluck('material_id')->filter()->unique())->pluck('codigo', 'id');
        // Guías de compra y requerimientos con que llegó cada fila.
        $grupo = 'almacen_id, material_id, codigo_inventario, CASE WHEN material_id IS NULL THEN descripcion END, unidad_medida_id, area_id, ubicacion';
        $reqPorFila = DB::table('movimientos_almacen')->whereIn('almacen_id', $mios->keys())->where('tipo', MovimientoAlmacen::ENTRADA)
            ->selectRaw("almacen_id, material_id, codigo_inventario, MIN(descripcion) AS descripcion, unidad_medida_id, area_id, ubicacion, string_agg(DISTINCT requerimiento_id::text, ',') AS reqs,
                string_agg(DISTINCT (".SalidaRoboAlmacen::SQL_GUIA_COMPRA."), ',') AS guias_compra")
            ->groupByRaw($grupo)->get()
            ->keyBy(fn ($f) => self::claveFila($f));
        $numeros = Requerimiento::withoutGlobalScopes()
            ->whereIn('id', $reqPorFila->flatMap(fn ($f) => explode(',', (string) $f->reqs))->filter()->unique()->map(fn ($i) => (int) $i)->values())
            ->get()->mapWithKeys(fn ($r) => [$r->id => $r->numero]);

        $res = $stock->map(function ($f) use ($mios, $areas, $unidades, $codigos, $reqPorFila, $numeros) {
            $reqs = collect(explode(',', (string) ($reqPorFila[self::claveFila($f)]->reqs ?? '')))->filter()->map(fn ($i) => $numeros[(int) $i] ?? null)->filter()->unique()->sort()->values();

            return [
                'clave' => self::claveFila($f),
                'almacen' => EnvioAlmacenController::almacen($mios[$f->almacen_id]),
                'material_id' => $f->material_id ? (int) $f->material_id : null,
                'codigo' => $f->material_id ? ($codigos[$f->material_id] ?? null) : null,
                'descripcion' => $f->descripcion,
                'unidad_medida_id' => (int) $f->unidad_medida_id,
                'unidad' => $unidades[$f->unidad_medida_id] ?? null,
                'area_id' => $f->area_id ? (int) $f->area_id : null,
                'area' => $f->area_id ? ($areas[$f->area_id] ?? null) : 'INVENTARIO INICIAL',
                'ubicacion' => $f->ubicacion,
                'codigo_inventario' => $f->codigo_inventario,
                'stock' => round((float) $f->stock, 3),
                'guias_compra' => collect(explode(',', (string) ($reqPorFila[self::claveFila($f)]->guias_compra ?? '')))->map(fn ($g) => trim($g))->filter()->unique()->sort()->implode(', ') ?: null,
                'requerimientos' => $reqs->implode(', ') ?: null,
            ];
        })->sortBy([['almacen.codigo', 'asc'], ['descripcion', 'asc'], ['area', 'asc'], ['ubicacion', 'asc']])->values();

        return response()->json(['data' => $res]);
    }

    /**
     * SALIDA: almacen_id, la fila (material_id o descripcion, unidad_medida_id,
     * area_id, ubicacion, codigo_inventario), cantidad, estado_material,
     * condicion, motivo, fecha_robo, comentario y documento_sustento.
     */
    public function store(Request $request)
    {
        $data = $request->validate([
            'almacen_id' => ['required', 'integer'],
            'material_id' => ['nullable', 'integer'],
            'descripcion' => ['nullable', 'string', 'max:300'],
            'unidad_medida_id' => ['nullable', 'integer'],
            'area_id' => ['nullable', 'integer'],
            'ubicacion' => ['nullable', 'string', 'max:50'],
            'codigo_inventario' => ['nullable', 'string', 'max:50'],
            'cantidad' => ['nullable'],
            'estado_material' => ['nullable', 'string'],
            'condicion' => ['nullable', 'string'],
            'motivo' => ['nullable', 'string'],
            'fecha_robo' => ['nullable', 'string', 'max:10'],
            'comentario' => ['nullable', 'string', 'max:300'],
            'documento_sustento' => ['nullable', 'string', 'max:200'],
        ]);
        $almacen = $this->misAlmacenes($request)->get((int) $data['almacen_id']);
        abort_unless($almacen, 404, 'Ese almacén no está a tu cargo.');
        $s = SalidaRoboAlmacen::registrar($this->empleados($request)[$almacen->responsable_id], $almacen, [
            'material_id' => $data['material_id'] ?? null,
            'descripcion' => $data['descripcion'] ?? null,
            'unidad_medida_id' => $data['unidad_medida_id'] ?? null,
            'area_id' => $data['area_id'] ?? null,
            'ubicacion' => $data['ubicacion'] ?? null,
            'codigo_inventario' => $data['codigo_inventario'] ?? null,
            'cantidad' => $data['cantidad'] ?? null,
            'estado_material' => $data['estado_material'] ?? null,
            'condicion' => $data['condicion'] ?? null,
            'motivo' => $data['motivo'] ?? null,
            'fecha_robo' => $data['fecha_robo'] ?? null,
            'comentario' => $data['comentario'] ?? null,
            'documento_sustento' => $data['documento_sustento'] ?? null,
        ]);

        return response()->json([
            'message' => 'Salida '.$s->numero.' registrada: el stock de '.$almacen->codigo.' bajó.',
            'data' => self::fila(self::consulta()->findOrFail($s->id)),
        ], 201);
    }

    /** Lo registrado en mis almacenes. Filtros ?estado, ?motivo, ?almacen_id, ?buscar. */
    public function index(Request $request)
    {
        self::validarFiltros($request);
        $ids = $this->misAlmacenes($request)->keys();
        $q = self::consulta()->whereIn('almacen_id', $ids);
        self::filtrar($q, $request);
        $pagina = $q->paginate((int) ($request->query('por_pagina') ?: 20));

        return response()->json([
            'data' => collect($pagina->items())->map(fn ($s) => self::fila($s))->values(),
            'total' => $pagina->total(),
            'pagina' => $pagina->currentPage(),
            'por_pagina' => $pagina->perPage(),
            'por_estado' => SalidaRoboAlmacen::whereIn('almacen_id', $ids)->selectRaw('estado, COUNT(*) AS n')->groupBy('estado')->pluck('n', 'estado'),
        ]);
    }

    public function anular(Request $request, SalidaRoboAlmacen $salida)
    {
        $data = $request->validate(['motivo' => ['nullable', 'string', 'max:300']]);
        $almacen = $this->misAlmacenes($request)->get($salida->almacen_id);
        abort_unless($almacen, 404, 'Esa salida no es de un almacén a tu cargo.');
        $salida->anular($this->empleados($request)[$almacen->responsable_id], $data['motivo'] ?? null);

        return response()->json(['message' => 'Anulada: el material volvió a tu stock.', 'data' => self::fila(self::consulta()->findOrFail($salida->id))]);
    }

    // ───────────────────────── Para reusar (consulta) ─────────────────────────

    public static function consulta(): Builder
    {
        return SalidaRoboAlmacen::query()
            ->with(['almacen:id,codigo,nombre,tipo', 'area:id,nombre', 'material:id,codigo', 'unidadMedida:id,nombre',
                'prestamos.trasladoItem:id,traslado_almacen_id,item', 'prestamos.trasladoItem.traslado:id,anio,correlativo,almacen_origen_id', 'prestamos.trasladoItem.traslado.origen:id,codigo'])
            ->orderByDesc('anio')->orderByDesc('correlativo');
    }

    public static function validarFiltros(Request $request): void
    {
        $request->validate([
            'estado' => ['nullable', Rule::in(array_keys(SalidaRoboAlmacen::ESTADOS))],
            'motivo' => ['nullable', Rule::in(array_keys(SalidaRoboAlmacen::MOTIVOS))],
            'almacen_id' => ['nullable', 'integer'],
            'buscar' => ['nullable', 'string', 'max:100'],
            'por_pagina' => ['nullable', 'integer', 'min:5', 'max:100'],
        ]);
    }

    /** Filtros ?estado, ?motivo, ?almacen_id y ?buscar (descripción, código, número, guía, requerimiento, documento). */
    public static function filtrar(Builder $q, Request $request): void
    {
        $q->when($request->query('estado'), fn ($w, $e) => $w->where('estado', $e))
            ->when($request->query('motivo'), fn ($w, $m) => $w->where('motivo', $m))
            ->when($request->query('almacen_id'), fn ($w, $a) => $w->where('almacen_id', $a));
        $buscar = trim((string) $request->query('buscar'));
        if ($buscar !== '') {
            $like = '%'.str_replace(['%', '_'], ['\%', '\_'], mb_strtoupper($buscar)).'%';
            $q->where(fn ($w) => $w->whereRaw('UPPER(descripcion) LIKE ?', [$like])->orWhere('codigo_inventario', 'like', $like)
                ->orWhere('guias_compra', 'like', $like)->orWhere('requerimientos', 'like', $like)->orWhere('documento_sustento', 'like', $like)
                ->orWhereRaw("LPAD(correlativo::text, 4, '0') || '-' || anio LIKE ?", [$like]));
        }
    }

    public static function fila(SalidaRoboAlmacen $s): array
    {
        return [
            'id' => $s->id,
            'numero' => $s->numero,
            'registrado_en' => $s->created_at,
            'almacenero' => $s->empleado_nombre,
            'almacen' => $s->almacen ? ['id' => $s->almacen->id, 'codigo' => $s->almacen->codigo, 'nombre' => $s->almacen->nombre, 'tipo_texto' => Almacen::TIPOS[$s->almacen->tipo] ?? $s->almacen->tipo] : null,
            'material_id' => $s->material_id,
            'codigo' => $s->material?->codigo,
            'descripcion' => $s->descripcion,
            'cantidad' => (float) $s->cantidad,
            'unidad' => $s->unidadMedida?->nombre,
            'estado_material' => $s->estado_material,
            'estado_material_texto' => TrasladoAlmacenSalida::ESTADOS_MATERIAL[$s->estado_material] ?? $s->estado_material,
            'condicion' => $s->condicion,
            'condicion_texto' => TrasladoAlmacenSalida::CONDICIONES[$s->condicion] ?? $s->condicion,
            'codigo_inventario' => $s->codigo_inventario,
            'guias_compra' => $s->guias_compra,
            'requerimientos' => $s->requerimientos,
            'area' => $s->area_id ? $s->area?->nombre : 'INVENTARIO INICIAL',
            'ubicacion' => $s->ubicacion,
            'motivo' => $s->motivo,
            'motivo_texto' => SalidaRoboAlmacen::MOTIVOS[$s->motivo] ?? $s->motivo,
            'fecha_robo' => $s->fecha_robo?->toDateString(),
            'comentario' => $s->comentario,
            'documento_sustento' => $s->documento_sustento,
            'fecha_salida' => $s->fecha_salida?->toDateString(),
            'estado' => $s->estado,
            'estado_texto' => SalidaRoboAlmacen::ESTADOS[$s->estado] ?? $s->estado,
            'motivo_anulacion' => $s->motivo_anulacion,
            'anulado_en' => $s->anulado_en,
            // Si era prestado: de qué préstamo (y de qué almacén) y cuánto.
            'prestamos' => $s->prestamos->map(fn ($p) => [
                'prestamo' => $p->trasladoItem?->traslado?->numero,
                'item' => $p->trasladoItem?->item,
                'presto' => $p->trasladoItem?->traslado?->origen?->codigo,
                'cantidad' => (float) $p->cantidad,
            ])->values(),
        ];
    }

    // ───────────────────────── Ayudas ─────────────────────────

    private static function lista(array $textos): Collection
    {
        return collect($textos)->map(fn ($t, $v) => ['valor' => $v, 'texto' => $t])->values();
    }

    /** «almacén|material|descripción|unidad|área|ubicación|código» de una fila del stock. */
    private static function claveFila(object $f): string
    {
        return implode('|', [$f->almacen_id, $f->material_id ?? '', $f->material_id ? '' : $f->descripcion, $f->unidad_medida_id, $f->area_id ?? '', $f->ubicacion ?? '', $f->codigo_inventario ?? '']);
    }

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
