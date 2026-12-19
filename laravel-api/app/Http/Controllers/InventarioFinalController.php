<?php

namespace App\Http\Controllers;

use App\Models\Almacen;
use App\Models\CuentaEmpleado;
use App\Models\Empleado;
use App\Models\InventarioFinal;
use App\Models\InventarioFinalEvento;
use App\Models\InventarioFinalItem;
use App\Models\User;
use App\Services\AlcanceStock;
use App\Services\AlmacenesACargo;
use App\Services\InventarioFinalDocumento;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/**
 * Inventario final (Almacén, paso 7; ver InventarioFinal).
 *
 * Empleados (/empleado/inventario-final):
 * - el responsable de un almacén de obra lo crea desde el stock, escribe el
 *   estado y la condición, lo actualiza desde el stock, lo envía o lo anula;
 * - el residente de obra del proyecto lo revisa o lo devuelve;
 * - el administrador corporativo (y, en la transferencia, el nuevo
 *   almacenero) lo recibe o lo devuelve;
 * - el administrador de obra solo ve.
 * Cada uno ve los inventarios de los almacenes que ve en el stock («consulta»),
 * los de los almacenes a su cargo y aquellos en que es el nuevo almacenero.
 *
 * Gerente (/staff/inventario-final): ve todos; revisa o devuelve solo si el
 * proyecto no tiene residente de obra.
 *
 * Todos descargan el Excel y el PDF de lo que ven.
 */
class InventarioFinalController extends Controller
{
    // ───────────────────────────── Consultas ─────────────────────────────

    public function opciones(Request $request)
    {
        $actor = $this->actor($request);
        $aCargo = collect();
        if ($actor instanceof CuentaEmpleado) {
            $empleados = $this->empleados($actor);
            $aCargo = Almacen::where('empresa_id', $actor->empresa_id)->where('tipo', 'proyecto')->where('estado', '!=', 'cerrado')
                ->whereIn('responsable_id', $empleados->keys())->with('proyecto:id,codigo,nombre')->orderBy('codigo')->get();
        }
        $abiertos = InventarioFinal::whereIn('almacen_id', $aCargo->pluck('id'))->whereIn('estado', InventarioFinal::ABIERTOS)->pluck('id', 'almacen_id');

        return response()->json([
            'almacenes' => $aCargo->map(fn (Almacen $a) => [
                'id' => $a->id,
                'codigo' => $a->codigo,
                'nombre' => $a->nombre,
                'proyecto' => $a->proyecto?->only(['id', 'codigo', 'nombre']),
                'inventario_abierto_id' => $abiertos->get($a->id),
                // Para la transferencia: quiénes pueden quedar a cargo.
                'candidatos' => Empleado::with('area:id,nombre,modulos')->where('empresa_id', $a->empresa_id)->where('proyecto_id', $a->proyecto_id)
                    ->where('activo', true)->whereNull('user_id')->where('id', '!=', $a->responsable_id)->orderBy('nombre_completo')->get()
                    ->filter(fn (Empleado $e) => Almacen::motivoResponsableInvalido($e, 'proyecto', $a->proyecto_id) === null)
                    ->map(fn (Empleado $e) => ['id' => $e->id, 'nombre_completo' => $e->nombre_completo, 'area' => $e->area?->nombre, 'tiene_acceso' => $e->cuenta_empleado_id !== null])
                    ->values(),
            ])->values(),
            'tipos' => collect(InventarioFinal::TIPOS)->map(fn ($t, $v) => ['valor' => $v, 'texto' => $t])->values(),
            'estados_material' => collect(InventarioFinalItem::ESTADOS_MATERIAL)->map(fn ($t, $v) => ['valor' => $v, 'texto' => $t])->values(),
            'condiciones' => collect(InventarioFinalItem::CONDICIONES)->map(fn ($t, $v) => ['valor' => $v, 'texto' => $t])->values(),
        ]);
    }

    /** Inventarios que ve (los más nuevos primero); ?almacen_id, ?pendientes=1 (los que esperan una acción suya). */
    public function index(Request $request)
    {
        $request->validate(['almacen_id' => ['nullable', 'integer'], 'pendientes' => ['nullable', 'boolean']]);
        $actor = $this->actor($request);
        $lista = $this->visibles($actor)
            ->when($request->filled('almacen_id'), fn ($q) => $q->where('almacen_id', (int) $request->query('almacen_id')))
            ->with(['almacen.proyecto:id,codigo,nombre'])->withCount('items')
            ->orderByDesc('id')->get()
            ->map(fn (InventarioFinal $i) => $this->resumen($i, $actor));
        if ($request->boolean('pendientes')) {
            $lista = $lista->filter(fn ($i) => $i['acciones']['revisar'] || $i['acciones']['recibir'] || $i['acciones']['editar']);
        }

        return response()->json(['data' => $lista->values()]);
    }

    public function show(Request $request, int $id)
    {
        $actor = $this->actor($request);
        $inv = $this->buscar($actor, $id);

        return response()->json(['data' => $this->detalle($inv, $actor)]);
    }

    public function excel(Request $request, int $id)
    {
        return (new InventarioFinalDocumento)->excel($this->buscar($this->actor($request), $id));
    }

    public function pdf(Request $request, int $id)
    {
        return (new InventarioFinalDocumento)->pdf($this->buscar($this->actor($request), $id));
    }

    // ───────────────────────── Almacenero (elabora) ─────────────────────────

    public function store(Request $request)
    {
        $data = $request->validate([
            'almacen_id' => ['required', 'integer'],
            'tipo' => ['required', Rule::in(array_keys(InventarioFinal::TIPOS))],
            'motivo' => ['nullable', 'string', 'max:200'],
            'nuevo_responsable_id' => ['nullable', 'integer'],
        ], ['tipo.in' => 'Elige el tipo de inventario: FINAL o TRANSFERENCIA.', 'tipo.required' => 'Elige el tipo de inventario: FINAL o TRANSFERENCIA.']);
        $cuenta = $this->cuenta($request);
        $almacen = Almacen::where('empresa_id', $cuenta->empresa_id)->findOrFail($data['almacen_id']);
        $quien = $this->empleados($cuenta)->get($almacen->responsable_id);
        abort_unless($quien, 403, 'Solo el responsable del almacén elabora el inventario final.');
        $inv = InventarioFinal::crear($almacen, $data['tipo'], $data['motivo'] ?? null, $data['nuevo_responsable_id'] ?? null, $quien);

        return response()->json(['data' => $this->detalle($inv->fresh(), $cuenta)], 201);
    }

    public function guardarItems(Request $request, int $id)
    {
        $data = $request->validate([
            'items' => ['required', 'array', 'max:5000'],
            'items.*.id' => ['required', 'integer'],
            'items.*.estado_material' => ['nullable', 'string', 'max:20'],
            'items.*.condicion' => ['nullable', 'string', 'max:20'],
        ]);
        [$inv, $quien, $cuenta] = $this->delResponsable($request, $id);
        $inv->guardarItems($data['items'], $quien);

        return response()->json(['data' => $this->detalle($inv->fresh(), $cuenta)]);
    }

    public function actualizarStock(Request $request, int $id)
    {
        [$inv, $quien, $cuenta] = $this->delResponsable($request, $id);
        $inv->actualizarDesdeStock($quien);

        return response()->json(['data' => $this->detalle($inv->fresh(), $cuenta)]);
    }

    public function enviar(Request $request, int $id)
    {
        [$inv, $quien, $cuenta] = $this->delResponsable($request, $id);
        $inv->enviar($quien);

        return response()->json(['data' => $this->detalle($inv->fresh(), $cuenta)]);
    }

    public function anular(Request $request, int $id)
    {
        [$inv, $quien, $cuenta] = $this->delResponsable($request, $id);
        $inv->anular($quien);

        return response()->json(['data' => $this->detalle($inv->fresh(), $cuenta)]);
    }

    // ─────────────────────── Revisar, recibir, devolver ───────────────────────

    public function revisar(Request $request, int $id)
    {
        $actor = $this->actor($request);
        $inv = $this->buscar($actor, $id);
        $inv->revisar($this->firmante($actor, fn ($q) => $inv->puedeRevisar($q)));

        return response()->json(['data' => $this->detalle($inv->fresh(), $actor)]);
    }

    public function recibir(Request $request, int $id)
    {
        $actor = $this->actor($request);
        $inv = $this->buscar($actor, $id);
        $inv->recibir($this->firmante($actor, fn ($q) => ($inv->recibido_adm_en === null && $inv->puedeRecibirComoAdministrador($q))
            || ($inv->recibido_nuevo_en === null && $inv->puedeRecibirComoNuevo($q))));

        return response()->json(['data' => $this->detalle($inv->fresh(), $actor)]);
    }

    public function devolver(Request $request, int $id)
    {
        $request->validate(['observacion' => ['nullable', 'string', 'max:1000']]);
        $actor = $this->actor($request);
        $inv = $this->buscar($actor, $id);
        $inv->devolver($this->firmante($actor, fn ($q) => $this->puedeDevolver($inv, $q)), $request->input('observacion'));

        return response()->json(['data' => $this->detalle($inv->fresh(), $actor)]);
    }

    // ───────────────────────────── Ayudas ─────────────────────────────

    private function actor(Request $request): CuentaEmpleado|User
    {
        $actor = $request->user();
        abort_unless(($actor instanceof CuentaEmpleado || $actor instanceof User) && $actor->empresa_id !== null, 403);

        return $actor;
    }

    private function cuenta(Request $request): CuentaEmpleado
    {
        $actor = $this->actor($request);
        abort_unless($actor instanceof CuentaEmpleado, 403);

        return $actor;
    }

    /** Registros activos de la cuenta (con su área), por id. */
    private function empleados(CuentaEmpleado $cuenta): Collection
    {
        return $cuenta->empleadosActivos()->with('area:id,nombre,modulos,tipo')->get()->keyBy('id');
    }

    /** Inventarios que ve quien pide. */
    private function visibles(CuentaEmpleado|User $actor)
    {
        $q = InventarioFinal::where('empresa_id', $actor->empresa_id);
        if ($actor instanceof User) {
            return $q;
        }
        $consulta = AlcanceStock::de($actor, 'consulta')?->almacenes->keys()->all() ?? [];
        $todos = $actor->empleados()->pluck('id');
        $aCargo = Almacen::where('empresa_id', $actor->empresa_id)->whereIn('responsable_id', $todos)->pluck('id');

        return $q->where(fn ($w) => $w->whereIn('almacen_id', [...$consulta, ...$aCargo->all()])
            ->orWhereIn('responsable_id', $todos)->orWhereIn('nuevo_responsable_id', $todos));
    }

    private function buscar(CuentaEmpleado|User $actor, int $id): InventarioFinal
    {
        return $this->visibles($actor)->with(['almacen.proyecto'])->findOrFail($id);
    }

    /** El inventario, su responsable (uno de mis registros) y mi cuenta. */
    private function delResponsable(Request $request, int $id): array
    {
        $cuenta = $this->cuenta($request);
        $inv = $this->buscar($cuenta, $id);
        $quien = $this->empleados($cuenta)->get($inv->responsable_id);
        abort_unless($quien, 403, 'Solo el responsable del almacén cambia este inventario.');

        return [$inv, $quien, $cuenta];
    }

    /**
     * Quién firma: el gerente, o el primero de mis registros activos que
     * puede hacerlo (si ninguno puede, el primero, y el modelo explica el porqué).
     */
    private function firmante(CuentaEmpleado|User $actor, callable $puede): Empleado|User
    {
        if ($actor instanceof User) {
            return $actor;
        }
        $empleados = $this->empleados($actor);
        abort_if($empleados->isEmpty(), 403);

        return $empleados->first(fn (Empleado $e) => $puede($e)) ?? $empleados->first();
    }

    private function puedeDevolver(InventarioFinal $inv, Empleado|User $q): bool
    {
        return match ($inv->estado) {
            InventarioFinal::ENVIADO => $inv->puedeRevisar($q),
            InventarioFinal::REVISADO => ($inv->recibido_adm_en === null && $inv->puedeRecibirComoAdministrador($q))
                || ($inv->recibido_nuevo_en === null && $inv->puedeRecibirComoNuevo($q)),
            default => false,
        };
    }

    /** Qué puede hacer quien pide con el inventario. */
    private function acciones(InventarioFinal $inv, CuentaEmpleado|User $actor): array
    {
        $quienes = $actor instanceof User ? collect([$actor]) : $this->empleados($actor)->values();
        $alguno = fn (callable $f) => $quienes->contains(fn ($q) => $f($q));
        $editable = in_array($inv->estado, InventarioFinal::EDITABLES, true);

        return [
            'editar' => $editable && $actor instanceof CuentaEmpleado && $inv->almacen->responsable_id === $inv->responsable_id
                && $quienes->contains('id', $inv->responsable_id),
            'revisar' => $inv->estado === InventarioFinal::ENVIADO && $alguno(fn ($q) => $inv->puedeRevisar($q)),
            'recibir' => $inv->estado === InventarioFinal::REVISADO && $alguno(fn ($q) => ($inv->recibido_adm_en === null && $inv->puedeRecibirComoAdministrador($q))
                || ($inv->recibido_nuevo_en === null && $inv->puedeRecibirComoNuevo($q))),
            'devolver' => $alguno(fn ($q) => $this->puedeDevolver($inv, $q)),
        ];
    }

    private function resumen(InventarioFinal $inv, CuentaEmpleado|User $actor): array
    {
        $f = fn ($t) => $t?->toIso8601String();

        return [
            'id' => $inv->id,
            'numero' => $inv->numero,
            'tipo' => $inv->tipo,
            'tipo_texto' => InventarioFinal::TIPOS[$inv->tipo] ?? $inv->tipo,
            'estado' => $inv->estado,
            'estado_texto' => InventarioFinal::ESTADOS_TEXTO[$inv->estado] ?? $inv->estado,
            'motivo' => $inv->motivo,
            'almacen' => ['id' => $inv->almacen->id, 'codigo' => $inv->almacen->codigo, 'nombre' => $inv->almacen->nombre, 'estado' => $inv->almacen->estado],
            'proyecto' => $inv->almacen->proyecto?->only(['id', 'codigo', 'nombre']),
            'responsable_nombre' => $inv->responsable_nombre,
            'nuevo_responsable_nombre' => $inv->nuevo_responsable_nombre,
            'items_count' => $inv->items_count ?? $inv->items()->count(),
            'creado_en' => $f($inv->created_at),
            'firmas' => [
                // Devuelto o en borrador: falta firmar (enviarlo otra vez).
                'elaborado' => ['nombre' => $inv->responsable_nombre, 'cargo' => $inv->responsable_cargo, 'fecha' => in_array($inv->estado, InventarioFinal::EDITABLES, true) ? null : $f($inv->enviado_en)],
                'revisado' => ['nombre' => $inv->revisado_por, 'cargo' => $inv->revisado_cargo, 'fecha' => $f($inv->revisado_en)],
                'recibido_adm' => ['nombre' => $inv->recibido_adm_por, 'cargo' => $inv->recibido_adm_cargo, 'fecha' => $f($inv->recibido_adm_en)],
                'recibido_nuevo' => $inv->tipo === InventarioFinal::TRANSFERENCIA
                    ? ['nombre' => $inv->recibido_nuevo_en ? $inv->nuevo_responsable_nombre : null, 'cargo' => $inv->recibido_nuevo_cargo, 'fecha' => $f($inv->recibido_nuevo_en)]
                    : null,
            ],
            'observacion' => $inv->estado === InventarioFinal::OBSERVADO ? $inv->observacion : null,
            'observado_por' => $inv->estado === InventarioFinal::OBSERVADO ? $inv->observado_por : null,
            'observado_en' => $inv->estado === InventarioFinal::OBSERVADO ? $f($inv->observado_en) : null,
            'recibido_en' => $f($inv->recibido_en),
            'anulado_en' => $f($inv->anulado_en),
            'acciones' => $this->acciones($inv, $actor),
        ];
    }

    private function detalle(InventarioFinal $inv, CuentaEmpleado|User $actor): array
    {
        $inv->loadMissing(['almacen.proyecto', 'items.unidadMedida:id,abreviatura,nombre', 'eventos']);
        $doc = (new InventarioFinalDocumento)->cabecera($inv);

        return $this->resumen($inv, $actor) + [
            'empresa' => $doc['empresa'],
            'fecha_fin_obra' => $doc['fecha_fin_obra'],
            'responsables' => $doc['responsables'],
            'items' => $inv->items->map(fn ($i) => [
                'id' => $i->id,
                'item' => $i->item,
                'descripcion' => $i->descripcion,
                'codigo' => $i->codigo_inventario ?? $i->codigo,
                'codigo_inventario' => $i->codigo_inventario,
                'cantidad' => (float) $i->cantidad,
                'unidad' => $i->unidadMedida?->abreviatura,
                'unidad_nombre' => $i->unidadMedida?->nombre,
                'area' => $i->area_nombre,
                'ubicacion' => $i->ubicacion,
                'guias' => $i->guias,
                'estado_material' => $i->estado_material,
                'condicion' => $i->condicion,
            ])->values(),
            'eventos' => $inv->eventos->map(fn (InventarioFinalEvento $e) => [
                'accion' => $e->accion,
                'nombre' => $e->nombre,
                'cargo' => $e->cargo,
                'observacion' => $e->observacion,
                'fecha' => $e->created_at?->toIso8601String(),
            ])->values(),
        ];
    }
}
