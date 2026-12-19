<?php

namespace App\Http\Controllers;

use App\Models\Almacen;
use App\Models\CodificacionAlmacen;
use App\Models\CuentaEmpleado;
use App\Models\Material;
use App\Models\MovimientoAlmacen;
use App\Models\Requerimiento;
use App\Models\UnidadMedida;
use App\Models\User;
use App\Services\AlcanceStock;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Codificación para inventario (hoja «2.3 Botón de crear codificación para
 * inventario - digitar»; Almacén, paso 4).
 * - El responsable del almacén (vista «almacen») elige un área y un
 *   requerimiento ya recibido, ve una fila por cada unidad que puede
 *   codificar y escribe el código de las que quiera; luego corrige o quita
 *   un código mientras el material no haya salido.
 * - Residente, administradores (vista «consulta») y el gerente solo ven lo
 *   codificado de los almacenes que ven en el stock.
 */
class CodificacionAlmacenController extends Controller
{
    public function opciones(Request $request)
    {
        $alcance = $this->alcance($request);

        return response()->json([
            'vista' => $alcance->vista,
            'puede_codificar' => $alcance->puedeMover,
            'almacenes' => $alcance->almacenes->map(fn (Almacen $a) => [
                'id' => $a->id,
                'codigo' => $a->codigo,
                'nombre' => $a->nombre,
                'tipo_texto' => Almacen::TIPOS[$a->tipo] ?? $a->tipo,
                'proyecto' => $a->proyecto?->only(['id', 'codigo', 'nombre']),
            ])->values(),
        ]);
    }

    /** Áreas con sus requerimientos recibidos en el almacén (para elegir). */
    public function requerimientos(Request $request)
    {
        $almacen = $this->almacen($request, $this->alcance($request));
        $ids = DB::table('movimientos_almacen')->where('almacen_id', $almacen->id)->whereNotNull('requerimiento_id')
            ->whereIn('origen', [MovimientoAlmacen::ORIGEN_RECEPCION, MovimientoAlmacen::ORIGEN_REINGRESO])
            ->distinct()->pluck('requerimiento_id');
        $codificados = CodificacionAlmacen::where('almacen_id', $almacen->id)->where('estado', CodificacionAlmacen::VIGENTE)
            ->whereIn('requerimiento_id', $ids)->selectRaw('requerimiento_id, COUNT(*) AS n')->groupBy('requerimiento_id')->pluck('n', 'requerimiento_id');
        $reqs = Requerimiento::whereIn('id', $ids)->with('area:id,nombre')->orderByDesc('anio')->orderByDesc('correlativo')->get();

        return response()->json([
            'data' => $reqs->groupBy('area_id')->map(fn ($g) => [
                'area_id' => $g->first()->area_id,
                'area' => $g->first()->area?->nombre ?? $g->first()->area_nombre,
                'requerimientos' => $g->map(fn (Requerimiento $r) => [
                    'id' => $r->id,
                    'numero' => $r->numero,
                    'fecha' => $r->fecha?->toDateString(),
                    'codificados' => (int) ($codificados[$r->id] ?? 0),
                ])->values(),
            ])->sortBy('area')->values(),
        ]);
    }

    /** Lo recibido con el requerimiento: por material, cuánto llegó, cuántos códigos tiene y cuántas unidades faltan. */
    public function pendientes(Request $request)
    {
        $alcance = $this->alcance($request);
        $almacen = $this->almacen($request, $alcance);
        $req = $this->requerimiento($request, $almacen);
        $filas = CodificacionAlmacen::pendientes($almacen, $req->id);
        $unidades = UnidadMedida::whereIn('id', $filas->pluck('unidad_medida_id'))->pluck('abreviatura', 'id');
        $codigos = Material::whereIn('id', $filas->pluck('material_id')->filter())->pluck('codigo', 'id');

        return response()->json([
            'requerimiento' => ['id' => $req->id, 'numero' => $req->numero, 'area_id' => $req->area_id, 'area' => $req->area?->nombre ?? $req->area_nombre],
            'data' => $filas->map(fn ($f) => [
                'material_id' => $f['material_id'],
                'codigo_material' => $f['material_id'] ? ($codigos[$f['material_id']] ?? null) : null,
                'descripcion' => $f['descripcion'],
                'unidad_medida_id' => $f['unidad_medida_id'],
                'unidad' => $unidades[$f['unidad_medida_id']] ?? null,
                'area_id' => $f['area_id'],
                'recibido' => $f['recibido'],
                'codificados' => $f['codificados'],
                'por_codificar' => $alcance->puedeMover ? $f['por_codificar'] : 0,
                'decimales' => $f['decimales'],
            ])->values(),
        ]);
    }

    /** Guarda los códigos escritos: items[] = {material_id, descripcion, unidad_medida_id, area_id, codigo}, uno por unidad. */
    public function codificar(Request $request)
    {
        $alcance = $this->alcance($request, true);
        $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:500'],
            'items.*.material_id' => ['nullable', 'integer'],
            'items.*.descripcion' => ['nullable', 'string', 'max:300'],
            'items.*.unidad_medida_id' => ['required', 'integer'],
            'items.*.area_id' => ['nullable', 'integer'],
            'items.*.codigo' => ['nullable', 'string', 'max:60'],
        ], ['items.required' => 'Escribe al menos un código.']);
        $almacen = $this->almacen($request, $alcance);
        $req = $this->requerimiento($request, $almacen);

        $hechos = CodificacionAlmacen::codificar($almacen, $req->id, $request->input('items'), $alcance->responsable);
        $n = $hechos->count();

        return response()->json([
            'message' => $n === 1 ? 'Se guardó 1 código.' : "Se guardaron $n códigos.",
            'data' => $hechos->map(fn ($c) => $this->fila($c->load(['requerimiento:id,correlativo,codigo_area,anio', 'area:id,nombre', 'unidadMedida:id,abreviatura']), $alcance))->values(),
        ], 201);
    }

    /** Lo codificado (lo más nuevo primero): por almacén, requerimiento o código/descripción. */
    public function index(Request $request)
    {
        $request->validate([
            'almacen_id' => ['nullable', 'integer'],
            'requerimiento_id' => ['nullable', 'integer'],
            'buscar' => ['nullable', 'string', 'max:100'],
            'quitados' => ['nullable', 'boolean'],
        ]);
        $alcance = $this->alcance($request);
        $ids = $request->filled('almacen_id') ? [$this->almacen($request, $alcance)->id] : $alcance->almacenes->keys()->all();
        $buscar = mb_strtoupper(trim((string) $request->query('buscar')));

        $q = CodificacionAlmacen::whereIn('almacen_id', $ids)
            ->when($request->filled('requerimiento_id'), fn ($q) => $q->where('requerimiento_id', (int) $request->query('requerimiento_id')))
            ->when(! $request->boolean('quitados'), fn ($q) => $q->where('estado', CodificacionAlmacen::VIGENTE))
            ->when($buscar !== '', fn ($q) => $q->where(fn ($w) => $w->where('codigo_inventario', 'like', "%$buscar%")->orWhere('descripcion', 'like', "%$buscar%")))
            ->with(['requerimiento:id,correlativo,codigo_area,anio', 'area:id,nombre', 'unidadMedida:id,abreviatura'])
            ->orderByDesc('created_at')->orderByDesc('id')->limit(1000);

        return response()->json(['data' => $q->get()->map(fn ($c) => $this->fila($c, $alcance))->values()]);
    }

    public function corregir(Request $request, int $id)
    {
        $alcance = $this->alcance($request, true);
        $request->validate(['codigo' => ['nullable', 'string', 'max:60']]);
        $c = $this->codificacion($id, $alcance);
        $anterior = $c->codigo_inventario;
        $c->corregir($request->input('codigo'), $alcance->responsable);

        return response()->json(['message' => "Código $anterior cambiado a {$c->codigo_inventario}.", 'data' => $this->fila($c->fresh(['requerimiento', 'area', 'unidadMedida']), $alcance)]);
    }

    public function quitar(Request $request, int $id)
    {
        $alcance = $this->alcance($request, true);
        $c = $this->codificacion($id, $alcance);
        $c->quitar($alcance->responsable);

        return response()->json(['message' => "Código {$c->codigo_inventario} quitado: la unidad vuelve al stock sin código."]);
    }

    private function fila(CodificacionAlmacen $c, AlcanceStock $alcance): array
    {
        return [
            'id' => $c->id,
            'almacen_id' => $c->almacen_id,
            'almacen' => $alcance->almacenes->get($c->almacen_id)?->codigo,
            'requerimiento_id' => $c->requerimiento_id,
            'requerimiento' => $c->requerimiento?->numero,
            'area' => $c->area?->nombre,
            'descripcion' => $c->descripcion,
            'unidad' => $c->unidadMedida?->abreviatura,
            'codigo_inventario' => $c->codigo_inventario,
            'ubicacion' => $c->ubicacion,
            'empleado' => $c->empleado_nombre,
            'creado_en' => $c->created_at?->toIso8601String(),
            'estado' => $c->estado,
            'quitado_por' => $c->quitado_por,
            'quitado_en' => $c->quitado_en?->toIso8601String(),
            'puede_cambiar' => $alcance->puedeMover && $c->estado === CodificacionAlmacen::VIGENTE,
        ];
    }

    private function codificacion(int $id, AlcanceStock $alcance): CodificacionAlmacen
    {
        $c = CodificacionAlmacen::findOrFail($id);
        abort_unless($alcance->almacenes->has($c->almacen_id), 404);

        return $c;
    }

    private function almacen(Request $request, AlcanceStock $alcance): Almacen
    {
        $request->validate(['almacen_id' => ['required', 'integer']], ['almacen_id.required' => 'Elige el almacén.']);
        $almacen = $alcance->almacenes->get((int) $request->input('almacen_id'));
        abort_if($almacen === null, 404, 'No ves ese almacén.');

        return $almacen;
    }

    /** El requerimiento, si llegó algo de él a este almacén. */
    private function requerimiento(Request $request, Almacen $almacen): Requerimiento
    {
        $request->validate(['requerimiento_id' => ['required', 'integer']], ['requerimiento_id.required' => 'Elige el requerimiento.']);
        $req = Requerimiento::with('area:id,nombre')->find((int) $request->input('requerimiento_id'));
        $llego = $req && DB::table('movimientos_almacen')->where('almacen_id', $almacen->id)->where('requerimiento_id', $req->id)->exists();
        abort_unless($llego, 404, 'Ese requerimiento no llegó a este almacén.');

        return $req;
    }

    /**
     * Alcance: el empleado elige ?vista=almacen (responsable: codifica,
     * corrige y quita) o consulta (solo ver); el gerente, consulta.
     */
    private function alcance(Request $request, bool $paraCambiar = false): AlcanceStock
    {
        $actor = $request->user();
        abort_unless(($actor instanceof CuentaEmpleado || $actor instanceof User) && $actor->empresa_id !== null, 403);
        $vista = $actor instanceof User ? 'consulta' : (string) $request->input('vista', 'almacen');
        abort_unless(in_array($vista, ['almacen', 'consulta'], true), 422, 'Vista no válida.');
        $alcance = AlcanceStock::de($actor, $vista);
        abort_if($alcance === null, 403, $vista === 'almacen' ? 'No eres responsable de ningún almacén.' : 'No tienes acceso a la codificación.');
        abort_if($paraCambiar && ! $alcance->puedeMover, 403, 'Solo el responsable del almacén codifica.');

        return $alcance;
    }
}
