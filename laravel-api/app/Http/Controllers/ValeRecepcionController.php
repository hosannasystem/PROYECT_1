<?php

namespace App\Http\Controllers;

use App\Models\Almacen;
use App\Models\CuentaEmpleado;
use App\Models\Empleado;
use App\Models\Material;
use App\Models\TrasladoAlmacenSalida;
use App\Models\UnidadMedida;
use App\Models\ValeEntrada;
use App\Models\ValeEntradaItem;
use App\Services\AlmacenesACargo;
use App\Services\ValeEntradaPdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/**
 * «Vales de entrada por recibir» (almacenero de obra): las devoluciones que
 * las áreas hicieron con un vale de entrada (ya autorizadas, o sin
 * autorización según el «Flujo de vales»). Recibe lo que llegó de cada
 * trabajador (estado de ingreso, condición, ubicación, comentario: el stock
 * sube), rechaza con motivo si no llegó nada, imprime el vale en A5 y
 * REPONE lo que volvió malogrado (en el mismo vale de salida).
 */
class ValeRecepcionController extends Controller
{
    public function opciones(Request $request)
    {
        return response()->json([
            'almacenes' => $this->misAlmacenes($request)->map(fn (Almacen $a) => ['id' => $a->id, 'codigo' => $a->codigo, 'nombre' => $a->nombre, 'proyecto' => $a->proyecto?->codigo])->values(),
            'estados_material' => collect(TrasladoAlmacenSalida::ESTADOS_MATERIAL)->map(fn ($t, $v) => ['valor' => $v, 'texto' => $t])->values(),
            'condiciones' => collect(TrasladoAlmacenSalida::CONDICIONES)->map(fn ($t, $v) => ['valor' => $v, 'texto' => $t])->values(),
        ]);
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
        $q = self::visibles(ValeEntrada::query(), $ids);
        $pendientes = (clone $q)->where('estado', ValeEntrada::POR_RECIBIR)->count();
        if ($request->query('vista') !== 'todos') {
            $q->where('estado', ValeEntrada::POR_RECIBIR);
        }
        if ($b = trim((string) $request->query('buscar'))) {
            $q->where(function (Builder $w) use ($b) {
                $w->where('solicitante_nombre', 'ilike', "%$b%")
                    ->orWhereHas('area', fn ($a) => $a->where('nombre', 'ilike', "%$b%"))
                    ->orWhereHas('items', fn ($i) => $i->where('trabajador_nombre', 'ilike', "%$b%")->orWhere('trabajador_codigo', 'ilike', "%$b%"));
                if (preg_match('/^(\d{1,6})(?:-(\d{4}))?$/', $b, $m)) {
                    $w->orWhere(fn ($n) => $n->where('correlativo', (int) $m[1])->when(isset($m[2]), fn ($y) => $y->where('anio', (int) $m[2])));
                }
            });
        }
        $vales = $q->with(['area:id,nombre', 'proyecto:id,codigo', 'almacen:id,codigo', 'salida:id,correlativo,anio'])->withCount('items')
            ->orderByRaw("CASE estado WHEN 'por_recibir' THEN 0 ELSE 1 END")
            ->orderByRaw('COALESCE(autorizado_en, solicitado_en)')->limit(500)->get();

        return response()->json(['data' => $vales->map(fn (ValeEntrada $v) => ValeEntradaController::resumen($v))->values(), 'pendientes' => $pendientes]);
    }

    public function show(Request $request, ValeEntrada $vale)
    {
        $this->almacenDe($request, $vale);

        return response()->json(['data' => $this->detalle($vale)]);
    }

    public function recibir(Request $request, ValeEntrada $vale)
    {
        $data = $request->validate([
            'items' => ['required', 'array', 'max:500'],
            'items.*.vale_entrada_item_id' => ['required', 'integer'],
            'items.*.cantidad_recibida' => ['nullable'],
            'items.*.estado_material' => ['nullable', 'string', 'max:10'],
            'items.*.condicion' => ['nullable', 'string', 'max:12'],
            'items.*.ubicacion' => ['nullable', 'string', 'max:60'],
            'items.*.comentario' => ['nullable', 'string', 'max:300'],
            'observaciones' => ['nullable', 'string', 'max:300'],
        ]);
        $vale->recibir($this->almacenero($request, $vale), $data['items'], $data['observaciones'] ?? null);
        $vale->refresh();
        $malos = $vale->items()->get()->filter(fn ($i) => $i->volvioMalogrado())->count();

        return response()->json([
            'message' => "Vale de entrada {$vale->numero} recibido: el stock ya subió.".($malos ? ' Lo que llegó malogrado o inoperativo quedó bloqueado; puedes reponerlo.' : ''),
            'data' => $this->detalle($vale),
        ]);
    }

    public function rechazar(Request $request, ValeEntrada $vale)
    {
        $vale->rechazarEnAlmacen($this->almacenero($request, $vale), $request->input('motivo'));

        return response()->json(['message' => "Vale de entrada {$vale->numero} rechazado.", 'data' => $this->detalle($vale->fresh())]);
    }

    /** Filas del stock con las que se puede reponer lo que volvió malogrado. */
    public function filasReponer(Request $request, ValeEntrada $vale, ValeEntradaItem $item)
    {
        $this->almacenDe($request, $vale);
        abort_unless($item->vale_entrada_id === $vale->id, 404);
        $motivo = ValeEntrada::motivoNoSeRepone($item);
        $filas = $motivo ? collect() : ValeEntrada::filasParaReponer($item);
        $unidades = UnidadMedida::whereIn('id', $filas->pluck('unidad_medida_id')->unique())->get()->keyBy('id');
        $codigos = Material::whereIn('id', $filas->pluck('material_id')->filter()->unique())->pluck('codigo', 'id');
        $areas = \App\Models\Area::whereIn('id', $filas->pluck('area_id')->filter()->unique())->pluck('nombre', 'id');

        return response()->json([
            'motivo' => $motivo,
            'cantidad' => $item->cantidad_recibida,
            'filas' => $filas->map(fn ($f) => $f + [
                'codigo' => $f['material_id'] ? ($codigos[$f['material_id']] ?? null) : null,
                'unidad' => $unidades[$f['unidad_medida_id']]->abreviatura ?? $unidades[$f['unidad_medida_id']]->nombre ?? '',
                'area' => $f['area_id'] ? ($areas[$f['area_id']] ?? null) : null,
            ])->values(),
        ]);
    }

    public function reponer(Request $request, ValeEntrada $vale, ValeEntradaItem $item)
    {
        abort_unless($item->vale_entrada_id === $vale->id, 404);
        $data = $request->validate([
            'material_id' => ['nullable', 'integer'],
            'descripcion' => ['nullable', 'string', 'max:300'],
            'unidad_medida_id' => ['required', 'integer'],
            'area_id' => ['nullable', 'integer'],
            'ubicacion' => ['nullable', 'string', 'max:60'],
            'codigo_inventario' => ['nullable', 'string', 'max:60'],
        ]);
        $nuevo = ValeEntrada::reponer($this->almacenero($request, $vale), $item, $data);
        $salida = $nuevo->vale;

        return response()->json([
            'message' => "Reposición agregada como ítem {$nuevo->item} del vale de salida {$salida->numero}: entrégala desde «Vales por despachar».",
            'vale_salida_id' => $salida->id,
            'data' => $this->detalle($vale->fresh()),
        ]);
    }

    public function pdf(Request $request, ValeEntrada $vale, ValeEntradaPdf $pdf)
    {
        $this->almacenDe($request, $vale);

        return $pdf->generar($vale);
    }

    // ───────────────────────── Ayudas ─────────────────────────

    /** Lo que el almacén ve: solicitado y que no espera autorización (o que ya la tuvo). */
    public static function visibles(Builder $q, iterable $almacenIds): Builder
    {
        return $q->whereIn('almacen_id', collect($almacenIds)->values()->all())
            ->whereNotIn('estado', [ValeEntrada::BORRADOR, ValeEntrada::POR_AUTORIZAR])
            ->where(fn ($w) => $w->whereNull('autoriza_area_id')->orWhereNotNull('autorizado_por'));
    }

    private function detalle(ValeEntrada $v): array
    {
        $d = ValeEntradaController::datos($v);
        $d['puede'] = [
            'recibir' => $v->estado === ValeEntrada::POR_RECIBIR,
            'rechazar' => $v->estado === ValeEntrada::POR_RECIBIR,
        ];
        // Qué filas se pueden reponer ahora.
        $d['items'] = collect($d['items'])->map(function ($i) use ($v) {
            $i['puede_reponer'] = $i['malogrado'] && ValeEntrada::motivoNoSeRepone($v->items->firstWhere('id', $i['id'])) === null;

            return $i;
        })->values()->all();

        return $d;
    }

    private function misAlmacenes(Request $request): Collection
    {
        return AlmacenesACargo::almacenes($this->cuenta($request))->where('tipo', 'proyecto');
    }

    private function almacenDe(Request $request, ValeEntrada $v): Almacen
    {
        $a = $this->misAlmacenes($request)->get($v->almacen_id);
        abort_unless($a && self::visibles(ValeEntrada::whereKey($v->id), [$a->id])->exists(), 404);

        return $a;
    }

    private function almacenero(Request $request, ValeEntrada $v): Empleado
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
