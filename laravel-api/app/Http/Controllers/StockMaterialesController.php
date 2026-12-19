<?php

namespace App\Http\Controllers;

use App\Models\Almacen;
use App\Models\Area;
use App\Models\CambioUbicacionAlmacen;
use App\Models\CuentaEmpleado;
use App\Models\Material;
use App\Models\MovimientoAlmacen;
use App\Models\UnidadMedida;
use App\Models\User;
use App\Services\AlcanceStock;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * «2.3 Ver stock de materiales» (Almacén, paso 3): cada fila es material +
 * área que lo pidió + ubicación, con su cantidad y las guías con que llegó.
 * - vista «almacen»: el responsable del almacén; además «Actualizar
 *   ubicación» (toda la cantidad o una parte) e historial;
 * - vista «consulta»: residente, administradores y gerente (solo ver);
 * - vista «area»: «Stock de mi área» del área usuaria (solo ver).
 * Quién ve qué lo decide App\Services\AlcanceStock.
 */
class StockMaterialesController extends Controller
{
    public function opciones(Request $request)
    {
        $alcance = $this->alcance($request);

        return response()->json([
            'vista' => $alcance->vista,
            'puede_mover' => $alcance->puedeMover,
            'almacenes' => $alcance->almacenes->map(fn (Almacen $a) => [
                'id' => $a->id,
                'codigo' => $a->codigo,
                'nombre' => $a->nombre,
                'tipo' => $a->tipo,
                'tipo_texto' => Almacen::TIPOS[$a->tipo] ?? $a->tipo,
                'estado' => $a->estado,
                'proyecto' => $a->proyecto?->only(['id', 'codigo', 'nombre']),
                'responsable' => $a->responsable?->nombre_completo,
            ])->values(),
            'areas' => collect($alcance->areas)->map(fn ($n, $id) => ['id' => $id, 'nombre' => $n])->values(),
        ]);
    }

    /** Filas del stock. Filtros: almacen_id, buscar (descripción o código). */
    public function index(Request $request)
    {
        $request->validate([
            'almacen_id' => ['nullable', 'integer'],
            'buscar' => ['nullable', 'string', 'max:100'],
        ]);
        $alcance = $this->alcance($request);
        if ($request->filled('almacen_id')) {
            $alcance = $alcance->soloAlmacen((int) $request->query('almacen_id'));
            abort_if($alcance === null, 404, 'No ves ese almacén.');
        }

        $filas = $this->filas($alcance);
        $buscar = mb_strtoupper(trim((string) $request->query('buscar')));
        if ($buscar !== '') {
            $filas = $filas->filter(fn ($f) => str_contains($f['descripcion'], $buscar) || str_contains(mb_strtoupper((string) $f['codigo']), $buscar))->values();
        }

        return response()->json(['data' => $filas, 'puede_mover' => $alcance->puedeMover]);
    }

    /**
     * Historial de cambios de ubicación de un material (y área) en un
     * almacén: fecha, de → a, cantidad y quién. Sin material: todo el almacén.
     */
    public function historial(Request $request)
    {
        $data = $request->validate([
            'almacen_id' => ['required', 'integer'],
            'material_id' => ['nullable', 'integer'],
            'descripcion' => ['nullable', 'string', 'max:300'],
            'unidad_medida_id' => ['nullable', 'integer'],
            'area_id' => ['nullable', 'integer'],
            'codigo_inventario' => ['nullable', 'string', 'max:50'],
        ]);
        $alcance = $this->alcance($request)->soloAlmacen((int) $data['almacen_id']);
        abort_if($alcance === null, 404, 'No ves ese almacén.');
        $areaId = isset($data['area_id']) ? (int) $data['area_id'] : null;
        abort_unless($alcance->vista !== 'area' || ($areaId !== null && $alcance->ve((int) $data['almacen_id'], $areaId)), 404, 'No ves esa área.');

        $q = CambioUbicacionAlmacen::where('almacen_id', $data['almacen_id'])
            ->when(! empty($data['material_id']), fn ($q) => $q->where('material_id', $data['material_id']))
            ->when(empty($data['material_id']) && ! empty($data['descripcion']), fn ($q) => $q->whereNull('material_id')->where('descripcion', mb_strtoupper(trim($data['descripcion']))))
            ->when(! empty($data['unidad_medida_id']), fn ($q) => $q->where('unidad_medida_id', $data['unidad_medida_id']))
            ->when($areaId !== null, fn ($q) => $q->where('area_id', $areaId))
            // Lo del inventario inicial se separa por su código.
            ->when(! empty($data['codigo_inventario']), fn ($q) => $q->where('codigo_inventario', mb_strtoupper(trim($data['codigo_inventario']))))
            ->when(empty($data['codigo_inventario']) && (! empty($data['material_id']) || ! empty($data['descripcion'])), fn ($q) => $q->whereNull('codigo_inventario'))
            ->when($alcance->vista === 'area', fn ($q) => $q->whereIn('area_id', array_keys($alcance->areas)))
            ->with(['area:id,nombre'])
            ->orderByDesc('created_at')->orderByDesc('id')->limit(300);

        return response()->json(['data' => $q->get()->map(fn (CambioUbicacionAlmacen $c) => [
            'id' => $c->id,
            'fecha' => $c->created_at?->toIso8601String(),
            'descripcion' => $c->descripcion,
            'area' => $c->area?->nombre,
            'desde' => $c->desde,
            'hasta' => $c->hasta,
            'cantidad' => (float) $c->cantidad,
            'quien' => $c->empleado_nombre,
        ])]);
    }

    /**
     * «Actualizar ubicación de material»: varios cambios juntos, todo o nada.
     * cambios[]: almacen_id, material_id | descripcion, unidad_medida_id,
     * area_id, codigo_inventario (si vino del inventario inicial), ubicacion
     * (la actual), hasta (la nueva) y cantidad.
     */
    public function ubicaciones(Request $request)
    {
        $alcance = $this->alcance($request);
        abort_unless($alcance->puedeMover, 403, 'Solo el responsable del almacén actualiza la ubicación.');
        $request->validate([
            'cambios' => ['required', 'array', 'min:1', 'max:200'],
            'cambios.*.almacen_id' => ['required', 'integer'],
            'cambios.*.material_id' => ['nullable', 'integer'],
            'cambios.*.descripcion' => ['nullable', 'string', 'max:300'],
            'cambios.*.unidad_medida_id' => ['required', 'integer'],
            'cambios.*.area_id' => ['nullable', 'integer'],
            'cambios.*.codigo_inventario' => ['nullable', 'string', 'max:50'],
            'cambios.*.ubicacion' => ['nullable', 'string', 'max:50'],
            'cambios.*.hasta' => ['nullable', 'string', 'max:60'],
            'cambios.*.cantidad' => ['nullable'],
        ], [
            'cambios.required' => 'No hay cambios para guardar.',
        ]);

        $errores = [];
        $hechos = 0;
        try {
            DB::transaction(function () use ($request, $alcance, &$errores, &$hechos) {
                foreach ($request->input('cambios') as $n => $c) {
                    $almacen = $alcance->almacenes->get((int) $c['almacen_id']);
                    if (! $almacen) {
                        $errores["cambios.$n.hasta"] = ['Ese almacén no está a tu cargo.'];

                        continue;
                    }
                    try {
                        CambioUbicacionAlmacen::mover($almacen, [
                            'material_id' => $c['material_id'] ?? null,
                            'descripcion' => isset($c['descripcion']) ? mb_strtoupper(trim($c['descripcion'])) : null,
                            'unidad_medida_id' => (int) $c['unidad_medida_id'],
                            'area_id' => $c['area_id'] ?? null,
                            'codigo_inventario' => $c['codigo_inventario'] ?? null,
                            'ubicacion' => $c['ubicacion'] ?? null,
                        ], $c['hasta'] ?? null, $c['cantidad'] ?? null, $alcance->responsable);
                        $hechos++;
                    } catch (ValidationException $e) {
                        foreach ($e->errors() as $campo => $msgs) {
                            $errores["cambios.$n.$campo"] = $msgs;
                        }
                    }
                }
                if ($errores) {
                    throw ValidationException::withMessages($errores);
                }
            });
        } catch (ValidationException $e) {
            return response()->json(['message' => 'Revisa los datos marcados: no se guardó ningún cambio.', 'errors' => $e->errors()], 422);
        }

        return response()->json([
            'message' => $hechos === 1 ? 'Ubicación actualizada.' : "$hechos ubicaciones actualizadas.",
            'data' => $this->filas($alcance),
        ]);
    }

    /** Filas del stock según el alcance, con datos para mostrar. */
    private function filas(AlcanceStock $alcance): Collection
    {
        $crudas = collect();
        foreach ($alcance->filtros as [$almacenes, $areas]) {
            $crudas = $crudas->merge(MovimientoAlmacen::stockPorUbicacion($almacenes, $areas));
        }
        // Un mismo filtro puede repetirse (dos lugares de trabajo): una fila por clave.
        $crudas = $crudas->unique(fn ($f) => implode('|', [$f->almacen_id, $f->material_id, $f->codigo_inventario, $f->material_id ? '' : $f->descripcion, $f->unidad_medida_id, $f->area_id, $f->ubicacion]));
        $unidades = UnidadMedida::whereIn('id', $crudas->pluck('unidad_medida_id')->unique())->pluck('abreviatura', 'id');
        $codigos = Material::whereIn('id', $crudas->pluck('material_id')->filter()->unique())->pluck('codigo', 'id');
        $areas = Area::whereIn('id', $crudas->pluck('area_id')->filter()->unique())->pluck('nombre', 'id');

        return $crudas->map(fn ($f) => [
            'almacen_id' => (int) $f->almacen_id,
            'almacen' => $alcance->almacenes->get($f->almacen_id)?->codigo,
            'material_id' => $f->material_id ? (int) $f->material_id : null,
            // Su código de inventario (inventario inicial o codificación) o, si no tiene, el del catálogo.
            'codigo' => $f->codigo_inventario ?: ($f->material_id ? ($codigos[$f->material_id] ?? null) : null),
            'codigo_inventario' => $f->codigo_inventario,
            'descripcion' => $f->descripcion,
            'unidad_medida_id' => (int) $f->unidad_medida_id,
            'unidad' => $unidades[$f->unidad_medida_id] ?? null,
            'area_id' => $f->area_id ? (int) $f->area_id : null,
            'area' => $f->area_id ? ($areas[$f->area_id] ?? null) : ($f->codigo_inventario ? 'INVENTARIO INICIAL' : null),
            'ubicacion' => $f->ubicacion,
            'stock' => round((float) $f->stock, 3),
            // «A, B» de un cambio de ubicación + «A»: sin repetir.
            'guias' => collect(explode(',', (string) $f->guias))->map(fn ($g) => trim($g))->filter()->unique()->sort()->values()->all(),
        ])->sortBy([['descripcion', 'asc'], ['almacen', 'asc'], ['area', 'asc'], ['ubicacion', 'asc']])->values();
    }

    private function alcance(Request $request): AlcanceStock
    {
        $actor = $request->user();
        abort_unless(($actor instanceof CuentaEmpleado || $actor instanceof User) && $actor->empresa_id !== null, 403);
        $vista = $actor instanceof User ? 'consulta' : (string) $request->input('vista', 'almacen');
        abort_unless(in_array($vista, AlcanceStock::VISTAS, true), 422, 'Vista no válida.');
        $alcance = AlcanceStock::de($actor, $vista);
        abort_if($alcance === null, 403, match ($vista) {
            'almacen' => 'Tu área no tiene el módulo Almacén.',
            default => 'No tienes acceso al stock de materiales.',
        });

        return $alcance;
    }
}
