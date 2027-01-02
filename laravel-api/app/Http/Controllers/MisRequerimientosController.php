<?php

namespace App\Http\Controllers;

use App\Models\Area;
use App\Models\CuentaEmpleado;
use App\Models\Empleado;
use App\Models\FaseProyecto;
use App\Models\FlujoAprobacion;
use App\Models\Material;
use App\Models\Proyecto;
use App\Models\Requerimiento;
use App\Models\RequerimientoAprobacion;
use App\Models\RequerimientoBorrador;
use App\Models\TipoRequerimiento;
use App\Models\UnidadMedida;
use App\Models\User;
use App\Services\AprobacionPrecios;
use App\Services\AprobacionRequerimientos;
use App\Services\BuscadorMateriales;
use App\Services\CentrosAdicionales;
use App\Services\PedidoCorporativo;
use App\Services\PedidoPorGasto;
use App\Services\PedidoPorPartida;
use App\Services\QuienPide;
use App\Services\RequerimientoPdf;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Requerimientos del empleado que entró (actor «empleado»): cualquier
 * empleado con acceso puede pedir. Si trabaja en varios lugares, elige
 * desde cuál pide (eso fija el área y el proyecto).
 * - Crear: número automático (correlativo por área y año), fecha de hoy y
 *   los niveles de aprobación copiados del flujo que configuró el gerente.
 * - Ver los suyos y anularlos mientras sigan pendientes de aprobación.
 * - El gerente (actor «staff») también pide, para una obra, lo que dejó para él
 *   en «Quién puede pedir» y, para la oficina central, lo de sus presupuestos
 *   corporativos: su lugar es el área «Gerente general», sin empleado.
 */
class MisRequerimientosController extends Controller
{
    public const MAXIMO_ITEMS = 200;

    /** Lo que necesita el formulario: lugares, tipos, unidades, fases. */
    public function opciones(Request $request)
    {
        $cuenta = $this->cuenta($request);
        $empresaId = $cuenta->empresa_id;

        $datos = function (Empleado $e, ?Proyecto $obra) use ($empresaId) {
            return [
                'empleado_id' => (int) $e->id,
                'gerente' => $e->gerente,
                'area' => $e->area?->nombre,
                'codigo_area' => $e->area?->codigo,
                'proyecto' => $obra?->only(['id', 'codigo', 'nombre']),
                // Quién aprobará (para mostrarlo antes de enviar).
                'aprobadores' => FlujoAprobacion::areasDe($empresaId, $e, false)->pluck('nombre')->all(),
                'aprobadores_restringido' => FlujoAprobacion::areasDe($empresaId, $e, true)->pluck('nombre')->all(),
                // DIGITADOR: solo guarda; lo envía uno de sus jefes (misma área y lugar).
                'digitador' => (bool) $e->digitador,
                // Producción y Residente cargan a una partida; si el presupuesto es TYM, también los administradores.
                'usa_partidas' => ! ($oficina = $e->gerente && $obra === null) && PedidoPorPartida::leToca($e),
                // Con APUs, además eligen los materiales de la partida.
                'elige_insumos' => ! $oficina && PedidoPorPartida::eligeInsumos($e),
                // Residente, administrador de obra y administrador corporativo cargan a un gasto general.
                'usa_gastos' => ! $oficina && PedidoPorGasto::leToca($e),
                // Para la oficina central, las partidas de los presupuestos corporativos.
                'usa_corporativos' => PedidoCorporativo::usa($e),
                'obliga_cargo' => PedidoPorGasto::obliga($e, false),
                'centros_de_otras' => CentrosAdicionales::soloDeOtras($e),
                'obliga_cargo_restringido' => PedidoPorGasto::obliga($e, true),
                // Su presupuesto sigue en borrador: el aviso con que no podrá enviar.
                'sin_conformidad' => PedidoPorGasto::sinConformidad($e, false),
                'sin_conformidad_restringido' => PedidoPorGasto::sinConformidad($e, true),
                'pide_restringidos' => PedidoPorGasto::eligeObra($e),
                'jefes' => $e->digitador ? RequerimientoBorrador::jefesDe($e)->pluck('nombre_completo')->values() : [],
            ];
        };
        // El administrador corporativo elige si pide para la oficina central o para una obra: lo que cambia con cada una.
        $obras = Proyecto::where('empresa_id', $empresaId)->where('estado', '<>', 'terminado')->orderBy('codigo')->get(['id', 'codigo', 'nombre']);
        $lugares = $this->lugares($cuenta)->map(fn (Empleado $e) => $datos($e, $e->proyecto) + [
            'obras' => $e->digitador || ! PedidoPorGasto::eligeObra($e) ? [] : $obras->map(function (Proyecto $o) use ($e, $datos) {
                $para = clone $e;
                $para->paraProyectoId = $o->id;

                return $datos($para, $o);
            })->filter(fn ($d) => ! $e->gerente || $d['usa_partidas'] || $d['usa_gastos'])->values()->all(),
        ])->values();

        return response()->json([
            'lugares' => $lugares,
            'tipos' => TipoRequerimiento::where('empresa_id', $empresaId)->where('activo', true)
                ->when(! $lugares->contains('pide_restringidos', true), fn ($q) => $q->where('clase', '<>', TipoRequerimiento::RESTRINGIDO))
                ->orderBy('codigo')->get(['id', 'nombre', 'codigo', 'clase']),
            'unidades' => UnidadMedida::where('empresa_id', $empresaId)->where('activo', true)
                ->orderBy('nombre')->get(['id', 'nombre', 'abreviatura']),
            'fases' => FaseProyecto::where('empresa_id', $empresaId)->where('activo', true)
                ->orderBy('codigo')->get(['id', 'nombre', 'codigo']),
            'estados' => collect(Requerimiento::ESTADOS)->map(fn ($t, $v) => ['valor' => $v, 'texto' => $t])->values(),
            'hoy' => now(Requerimiento::ZONA)->toDateString(),
            'maximo_items' => self::MAXIMO_ITEMS,
            // A quién llamar si falta un centro de costo.
            'administradores' => AprobacionPrecios::administradoresCorporativos($empresaId)->orderBy('id')->pluck('nombre_completo')->map(fn ($n) => mb_strtoupper($n))->unique()->values(),
        ]);
    }

    /** Buscar en el catálogo de materiales (activos) para elegir en el detalle. */
    public function materiales(Request $request)
    {
        $cuenta = $this->cuenta($request);

        return response()->json(['data' => BuscadorMateriales::buscar($cuenta->empresa_id, (string) $request->query('buscar', ''))]);
    }

    /** Las partidas del presupuesto para las que se puede pedir desde ese lugar (sin precios). */
    public function partidas(Request $request)
    {
        return response()->json(['data' => PedidoPorPartida::partidas($lugar = $this->lugar($request)), 'cerradas' => PedidoPorPartida::cerradas($lugar)]);
    }

    /** Los gastos generales a los que se puede cargar un pedido desde ese lugar (sin precios). */
    public function gastos(Request $request)
    {
        return response()->json(['data' => PedidoPorGasto::gastos($lugar = $this->lugar($request)), 'cerradas' => PedidoPorGasto::cerrados($lugar)]);
    }

    /** Los centros de costo adicionales: lo que no está en el presupuesto. */
    public function centros(Request $request)
    {
        return response()->json(['data' => CentrosAdicionales::paraPedir($this->lugar($request))]);
    }

    /** Las partidas de los presupuestos corporativos, para la oficina central (sin precios). */
    public function corporativos(Request $request)
    {
        return response()->json(['data' => PedidoCorporativo::partidas($this->lugar($request))]);
    }

    /** Los insumos de una partida (o su complemento): previsto, ya pedido y lo que queda; y sus subcontratos, equipos y herramientas. Solo cantidades. */
    public function insumos(Request $request, int $partida)
    {
        $lugar = $this->lugar($request);
        $p = PedidoPorPartida::partida($lugar, $partida);
        abort_unless($p, 404, QuienPide::porQueNo($lugar->empresa_id, QuienPide::PARTIDA, $partida) ?? 'Esa partida no es de tu obra o ya no se valoriza.');

        return response()->json(['partida' => PedidoPorPartida::partidaVista($p) + ['recursos' => PedidoPorPartida::recursosConPedidos($p, $lugar->empresa_id)->values()], 'insumos' => PedidoPorPartida::insumos($p, $lugar->empresa_id)->values()]);
    }

    private function lugar(Request $request): Empleado
    {
        $request->validate(['empleado_id' => ['required', 'integer'], 'proyecto_id' => ['nullable', 'integer']]);
        $lugar = $this->lugares($this->cuenta($request))->firstWhere('id', (int) $request->query('empleado_id'));
        abort_unless($lugar, 404, 'Ese lugar de trabajo no es tuyo o ya no está activo.');

        return $this->paraObra($lugar, $request->integer('proyecto_id') ?: null);
    }

    /** El administrador corporativo y el gerente pueden pedir para una obra; los demás, solo para la suya. */
    private function paraObra(Empleado $lugar, ?int $obra): Empleado
    {
        if ($obra === null || $obra === $lugar->proyecto_id) {
            return $lugar;
        }
        if (! PedidoPorGasto::eligeObra($lugar)) {
            throw ValidationException::withMessages(['proyecto_id' => ['Desde este lugar no se pide para otra obra.']]);
        }
        if (! Proyecto::where('empresa_id', $lugar->empresa_id)->where('estado', '<>', 'terminado')->whereKey($obra)->exists()) {
            throw ValidationException::withMessages(['proyecto_id' => ['Esa obra no existe o ya terminó: elige otra.']]);
        }
        $lugar->paraProyectoId = $obra;

        return $lugar;
    }

    public function index(Request $request)
    {
        $cuenta = $this->cuenta($request);
        $request->validate(['estado' => ['nullable', 'string'], 'por_pagina' => ['nullable', 'integer', 'min:5', 'max:100']]);

        $pagina = Requerimiento::where('empresa_id', $cuenta->empresa_id)
            ->when($cuenta instanceof User, fn ($q) => $q->where('user_id', $cuenta->id), fn ($q) => $q->whereIn('empleado_id', $cuenta->empleados()->pluck('id')))
            ->when($request->query('estado'), fn ($q, $estado) => $q->where('estado', $estado))
            ->with(['tipoRequerimiento:id,nombre', 'proyecto:id,codigo,nombre'])
            ->withCount('items')
            ->conAvance()->conAlmacen()
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate((int) $request->query('por_pagina', 20));

        return response()->json($pagina);
    }

    public function show(Request $request, Requerimiento $requerimiento)
    {
        $cuenta = $this->cuenta($request);
        $this->verificarPropio($cuenta, $requerimiento);

        return response()->json(['data' => $requerimiento->paraFormato() + [
            'seguimiento_proveedores' => $requerimiento->seguimientoProveedores(),
        ]]);
    }

    public function pdf(Request $request, Requerimiento $requerimiento, RequerimientoPdf $pdf)
    {
        $this->verificarPropio($this->cuenta($request), $requerimiento);

        return $pdf->generar($requerimiento);
    }

    public function store(Request $request)
    {
        $cuenta = $this->cuenta($request);
        $empresaId = $cuenta->empresa_id;

        $data = $request->validate([
            'empleado_id' => ['required', 'integer'],
            'proyecto_id' => ['nullable', 'integer'], // el administrador corporativo, para una obra
            'tipo_requerimiento_id' => ['required', 'integer'],
            'items' => ['required', 'array', 'min:1', 'max:'.self::MAXIMO_ITEMS],
            'items.*.material_id' => ['nullable', 'integer'],
            'items.*.descripcion' => ['nullable', 'string', 'max:300'],
            'items.*.unidad_medida_id' => ['nullable', 'integer'],
            'items.*.cantidad' => ['required', 'numeric', 'gt:0', 'max:99999999999'],
            'items.*.centro_costo' => ['nullable', 'string', 'max:50'],
            'items.*.observaciones' => ['nullable', 'string', 'max:300'],
            'items.*.fase_proyecto_id' => ['nullable', 'integer'],
            'items.*.presupuesto_partida_id' => ['nullable', 'integer'],
            'items.*.presupuesto_gasto_id' => ['nullable', 'integer'],
            'items.*.centro_adicional_id' => ['nullable', 'integer'],
            'items.*.corporativo_partida_id' => ['nullable', 'integer'],
            'items.*.insumo_clave' => ['nullable', 'string', 'max:330'],
            'items.*.compra_clave' => ['nullable', 'string', 'max:330'],
            'items.*.recurso_clave' => ['nullable', 'string', 'max:345'],
            // El mismo material para varias partidas: cuánto necesita cada una.
            'items.*.partes' => ['nullable', 'array', 'min:2', 'max:100'],
            'items.*.partes.*.presupuesto_partida_id' => ['required', 'integer'],
            'items.*.partes.*.insumo_clave' => ['nullable', 'string', 'max:330'],
            'items.*.partes.*.compra_clave' => ['nullable', 'string', 'max:330'],
            'items.*.partes.*.recurso_clave' => ['nullable', 'string', 'max:345'],
            'items.*.partes.*.centro_costo' => ['nullable', 'string', 'max:50'],
            'items.*.partes.*.cantidad' => ['required', 'numeric', 'gt:0', 'max:99999999999'],
            // El jefe envía lo que guardó un digitador de su área.
            'borrador_id' => ['nullable', 'integer'],
        ], [
            'empleado_id.required' => 'Elige desde qué lugar haces el requerimiento.',
            'tipo_requerimiento_id.required' => 'Elige el tipo de requerimiento.',
            'items.required' => 'Agrega al menos un ítem.',
            'items.min' => 'Agrega al menos un ítem.',
            'items.max' => 'Puede haber como máximo '.self::MAXIMO_ITEMS.' ítems.',
            'items.*.cantidad.required' => 'Escribe la cantidad.',
            'items.*.cantidad.numeric' => 'La cantidad debe ser un número.',
            'items.*.cantidad.gt' => 'La cantidad debe ser mayor que 0.',
            'items.*.cantidad.max' => 'La cantidad es demasiado grande.',
            'items.*.partes.*.cantidad.*' => 'Escribe cuánto necesita cada partida (un número mayor que 0).',
            'items.*.partes.*.centro_costo.max' => 'El centro de costo puede tener como máximo 50 letras.',
            'items.*.partes.*' => 'Revisa las partidas de este ítem.',
            'items.*.descripcion.max' => 'La descripción puede tener como máximo 300 letras.',
            'items.*.centro_costo.max' => 'El centro de costo puede tener como máximo 50 letras.',
            'items.*.observaciones.max' => 'Las observaciones pueden tener como máximo 300 letras.',
        ]);

        // Lugar desde el que pide.
        $empleado = $this->lugares($cuenta)->firstWhere('id', (int) $data['empleado_id']);
        if (! $empleado) {
            throw ValidationException::withMessages(['empleado_id' => ['Ese lugar de trabajo no es tuyo o ya no está activo.']]);
        }
        if ($empleado->digitador) {
            throw ValidationException::withMessages(['empleado_id' => ['En este lugar eres DIGITADOR: guarda el requerimiento y el jefe de tu área lo enviará.']]);
        }
        $empleado = $this->paraObra($empleado, isset($data['proyecto_id']) ? (int) $data['proyecto_id'] : null);
        if ($empleado->gerente && $empleado->obraDelPedido() === null && ! PedidoCorporativo::usa($empleado)) {
            throw ValidationException::withMessages(['proyecto_id' => ['Elige para qué proyecto es. Para la oficina central, primero aprueba un presupuesto corporativo.']]);
        }
        $borrador = null;
        if (! empty($data['borrador_id'])) {
            $borrador = RequerimientoBorrador::where('empresa_id', $empresaId)->find((int) $data['borrador_id']);
            if (! $borrador || $borrador->area_id !== $empleado->area_id || $borrador->proyecto_id !== $empleado->proyecto_id) {
                throw ValidationException::withMessages(['borrador_id' => ['Ese requerimiento guardado no es de tu área.']]);
            }
        }

        $tipo = TipoRequerimiento::where('empresa_id', $empresaId)->find($data['tipo_requerimiento_id']);
        $clase = $tipo ? Requerimiento::claseDeTipo($tipo, $empleado) : null;
        if (! $tipo || ! $tipo->activo) {
            throw ValidationException::withMessages(['tipo_requerimiento_id' => ['Ese tipo de requerimiento no existe o está inactivo.']]);
        }
        if ($clase === null) {
            throw ValidationException::withMessages(['tipo_requerimiento_id' => ["Los requerimientos de {$tipo->nombre} los hace administración."]]);
        }

        if ($tipo->clase === TipoRequerimiento::RESTRINGIDO && $empleado->obraDelPedido() === null) {
            throw ValidationException::withMessages(['proyecto_id' => ["El requerimiento de {$tipo->nombre} es para un proyecto: elige cuál."]]);
        }

        $niveles = FlujoAprobacion::areasDe($empresaId, $empleado, $tipo->clase === TipoRequerimiento::RESTRINGIDO);
        if ($niveles->isEmpty()) {
            throw ValidationException::withMessages(['empleado_id' => ['El gerente aún no configuró quién aprueba estos requerimientos. Avísale.']]);
        }

        if ($aviso = PedidoPorGasto::sinConformidad($empleado, $tipo->clase === TipoRequerimiento::RESTRINGIDO)) {
            throw ValidationException::withMessages(['empleado_id' => [$aviso]]);
        }
        $items = $this->validarItems($empresaId, $clase, $data['items'], $empleado, PedidoPorGasto::obliga($empleado, $tipo->clase === TipoRequerimiento::RESTRINGIDO));

        try {
            $requerimiento = DB::transaction(function () use ($cuenta, $empresaId, $empleado, $tipo, $clase, $niveles, $items, $borrador) {
                if ($borrador && RequerimientoBorrador::whereKey($borrador->id)->lockForUpdate()->value('estado') !== RequerimientoBorrador::BORRADOR) {
                    throw ValidationException::withMessages(['borrador_id' => ['Ese requerimiento guardado ya fue enviado o descartado.']]);
                }
                $hoy = now(Requerimiento::ZONA);
                $area = $empleado->area;
                $req = new Requerimiento;
                $req->forceFill([
                    'empresa_id' => $empresaId,
                    'area_id' => $area->id,
                    'proyecto_id' => $empleado->obraDelPedido(),
                    'tipo_requerimiento_id' => $tipo->id,
                    'empleado_id' => $empleado->gerente ? null : $empleado->id,
                    'user_id' => $empleado->gerente ? $cuenta->id : null,
                    'correlativo' => Requerimiento::siguienteCorrelativo($area->id, (int) $hoy->year),
                    'codigo_area' => $area->fresh()->codigo,
                    'anio' => (int) $hoy->year,
                    'fecha' => $hoy->toDateString(),
                    'clase' => $clase,
                    'orden_momento' => $clase === Requerimiento::CLASE_MATERIAL ? $tipo->orden_momento : TipoRequerimiento::ORDEN_ANTES,
                    'estado' => Requerimiento::PENDIENTE,
                    'nivel_actual' => 1,
                    'solicitante_nombre' => mb_strtoupper($empleado->nombre_completo),
                    'area_nombre' => $area->nombre,
                    'digitado_por_nombre' => $borrador?->empleado_nombre,
                ])->save();
                if ($borrador) {
                    RequerimientoBorrador::whereKey($borrador->id)->update([
                        'estado' => RequerimientoBorrador::ENVIADO,
                        'requerimiento_id' => $req->id,
                        'revisado_por' => $empleado->id,
                        'revisado_nombre' => mb_strtoupper($empleado->nombre_completo),
                        'revisado_en' => now(),
                        'updated_at' => now(),
                    ]);
                }

                foreach (PedidoCorporativo::anotar(PedidoPorPartida::anotarExcesos($items)) as $i => $item) {
                    $repartos = Arr::pull($item, 'repartos', []);
                    $req->items()->create(['item' => $i + 1] + $item)->repartos()->createMany($repartos);
                }
                foreach ($niveles->values() as $i => $area) {
                    $ap = new RequerimientoAprobacion;
                    $ap->forceFill(['requerimiento_id' => $req->id, 'nivel' => $i + 1, 'area_id' => $area->id])->save();
                }

                // Lo que pide el gerente lo aprueba él mismo: queda aprobado al enviarlo.
                return $empleado->gerente ? app(AprobacionRequerimientos::class)->aprobar($req, $cuenta) : $req;
            });
        } catch (QueryException $e) {
            // Dos requerimientos de la misma área al mismo tiempo: casi imposible con el bloqueo, pero por si acaso.
            if (str_contains($e->getMessage(), 'requerimientos_empresa_id_area_id_anio_correlativo_unique')) {
                throw ValidationException::withMessages(['empleado_id' => ['Otro requerimiento de tu área se guardó al mismo tiempo. Vuelve a intentarlo.']]);
            }
            throw $e;
        }

        return response()->json(['data' => $requerimiento->paraFormato()], 201);
    }

    /** El solicitante anula su requerimiento mientras siga pendiente de aprobación. */
    public function anular(Request $request, Requerimiento $requerimiento)
    {
        $cuenta = $this->cuenta($request);
        $this->verificarPropio($cuenta, $requerimiento);
        $data = $request->validate(['motivo' => ['required', 'string', 'max:300']], [
            'motivo.required' => 'Escribe por qué lo anulas.',
            'motivo.max' => 'El motivo puede tener como máximo 300 letras.',
        ]);

        $actualizado = Requerimiento::whereKey($requerimiento->id)->where('estado', Requerimiento::PENDIENTE)->update([
            'estado' => Requerimiento::ANULADO,
            'nivel_actual' => null,
            'motivo_anulacion' => $this->texto($data['motivo']),
            'anulado_en' => now(),
            'updated_at' => now(),
        ]);
        abort_if($actualizado === 0, 409, 'Solo se puede anular un requerimiento pendiente de aprobación.');

        return response()->json(['data' => $requerimiento->fresh()->paraFormato()]);
    }

    /**
     * Revisa cada ítem y lo deja listo para guardar:
     * - del catálogo (material_id, solo en materiales): descripción y unidad salen del catálogo;
     * - a mano: descripción y unidad obligatorias;
     * - de un insumo del presupuesto: la partida es de su obra y la unidad es
     *   la de ese insumo (o la de su complemento), para poder sumar lo pedido;
     * - de un subcontrato, equipo o herramienta del APU: solo se anota a cuál va
     *   (se controla por monto); sin unidad, va con la del APU;
     * - para varias partidas (`partes`): cada una se revisa igual y queda en `repartos`;
     * - para la oficina central puede ir a una partida de un presupuesto corporativo;
     * - con $obligaCargo, cada uno se carga a una partida, a un gasto general o,
     *   si no está en el presupuesto, a un centro de costo adicional.
     */
    public function validarItems(int $empresaId, string $clase, array $items, Empleado $lugar, bool $obligaCargo): array
    {
        // Lo validado por Laravel puede venir con las filas en otro orden (ej. catálogo y a mano mezclados): se ordena por su número.
        ksort($items);
        $materiales = Material::where('empresa_id', $empresaId)
            ->whereIn('id', collect($items)->pluck('material_id')->filter()->all())->get()->keyBy('id');
        $unidades = UnidadMedida::where('empresa_id', $empresaId)->get()->keyBy('id');
        $fases = FaseProyecto::where('empresa_id', $empresaId)->get()->keyBy('id');

        $usaPartidas = PedidoPorPartida::usa($lugar);
        $gastos = PedidoPorGasto::validos($lugar, collect($items)->pluck('presupuesto_gasto_id')->filter()->unique()->values());
        $centros = CentrosAdicionales::validos($lugar, collect($items)->pluck('centro_adicional_id')->filter()->unique()->values());
        $corporativas = PedidoCorporativo::validos($lugar, collect($items)->pluck('corporativo_partida_id')->filter()->unique()->values());
        $partidas = $recursos = $tym = $numeros = [];
        foreach (collect($items)->flatMap(fn ($x) => [$x, ...($x['partes'] ?? [])])->pluck('presupuesto_partida_id')->filter()->unique() as $id) {
            $p = $usaPartidas ? PedidoPorPartida::partida($lugar, (int) $id) : null;
            $numeros[(int) $id] = $p?->item;
            $tym[(int) $id] = (bool) $p?->presupuesto->esTym(); // sin APU: se controla por monto
            $recursos[(int) $id] = $p ? PedidoPorPartida::recursos($p, $unidades->where('activo', true)) : null;
            $partidas[(int) $id] = $p ? ($tym[(int) $id] ? collect() : PedidoPorPartida::insumos($p, $empresaId)) : null;
        }

        // La partida y el insumo de un ítem o de una de sus partes, con la fila del APU (o de su complemento) con que se pide; o el mensaje de error.
        $cargar = function (array $x) use ($empresaId, $partidas, $recursos, $tym, $usaPartidas, $clase): array|string {
            $id = (int) $x['presupuesto_partida_id'];
            $insumos = $partidas[$id];
            $insumo = $insumos?->get($x['insumo_clave'] ?? '');
            $compra = collect($insumo['filas'] ?? [])->firstWhere('compra_clave', $x['compra_clave'] ?? null);
            $recurso = $recursos[$id]?->get($x['recurso_clave'] ?? '');

            return match (true) {
                $insumos === null => QuienPide::porQueNo($empresaId, QuienPide::PARTIDA, $id) ?? ($usaPartidas ? 'Esa partida no es de tu obra o ya no se valoriza (o no se compra): vuelve a elegirla.' : 'Desde este lugar no se pide por partida.'),
                ! empty($x['insumo_clave']) && $clase !== Requerimiento::CLASE_MATERIAL => 'Los insumos del APU se piden con un requerimiento de materiales.',
                ! empty($x['insumo_clave']) && ! empty($x['recurso_clave']) => 'Elige un insumo o un recurso del APU, no los dos.',
                (! empty($x['insumo_clave']) && ! $compra) || (! empty($x['recurso_clave']) && ! $recurso) => 'El APU de esa partida cambió: quita el ítem y vuelve a elegirlo.',
                $compra && $insumo['reemplazado'] => "«{$insumo['insumo']}» ahora se pide por su detalle: quita el ítem y elígelo en «Elegir por partida».",
                $recurso && $recurso['reemplazado'] => "«{$recurso['recurso']}» ahora se pide por su detalle: elige el detalle en «Elegir por partida».",
                // Lo de una partida que no sale de su APU se permite, pero queda marcado.
                default => [['presupuesto_partida_id' => $id, 'fuera_presupuesto' => ! $compra && ! $recurso && ! $tym[$id]]
                    + ($recurso ? ['recurso_clave' => $recurso['clave'], 'recurso' => $recurso['recurso']] : [])
                    + ($compra ? ['insumo_clave' => $insumo['clave'], 'insumo' => $insumo['insumo'], 'insumo_unidad' => $insumo['unidad'],
                        'compra_clave' => $compra['compra_clave'], 'equivale' => $compra['equivale']] : []), $compra],
            };
        };

        $errores = [];
        $limpios = [];
        $porCrear = [];
        foreach (array_values($items) as $i => $item) {
            $fila = [
                'material_id' => null,
                'cantidad' => round((float) $item['cantidad'], 3),
                'centro_costo' => $this->texto($item['centro_costo'] ?? null),
                'observaciones' => $this->texto($item['observaciones'] ?? null),
                'fase_proyecto_id' => null,
                'fuera_presupuesto' => false,
            ];
            $partes = $item['partes'] ?? [];
            $gasto = (int) ($item['presupuesto_gasto_id'] ?? 0);
            $centro = (int) ($item['centro_adicional_id'] ?? 0);
            $corporativa = (int) ($item['corporativo_partida_id'] ?? 0);
            if ($corporativa && ($centro || $gasto || $partes || ! empty($item['presupuesto_partida_id']))) {
                $errores["items.$i.cargo"] = ['Elige una partida del presupuesto corporativo u otra cosa, no las dos.'];
            } elseif ($corporativa && ! $corporativas->contains($corporativa)) {
                $errores["items.$i.cargo"] = ['Esa partida ya no se puede elegir: su presupuesto no está aprobado o no es para este pedido.'];
            } elseif ($corporativa) {
                $fila['corporativo_partida_id'] = $corporativa;
            } elseif ($lugar->gerente && $lugar->obraDelPedido() === null) {
                $errores["items.$i.cargo"] = ['Elige a qué partida del presupuesto corporativo va.'];
            } elseif ($centro && ($gasto || $partes || ! empty($item['presupuesto_partida_id']))) {
                $errores["items.$i.cargo"] = ['Elige un centro de costo adicional o algo del presupuesto, no los dos.'];
            } elseif ($centro && ! $centros->has($centro)) {
                $errores["items.$i.cargo"] = ['Ese centro de costo ya no se puede elegir desde este lugar: elige otro.'];
            } elseif ($centro) {
                $fila = ['sin_presupuesto_id' => $centros[$centro], 'centro_adicional_id' => $centro, 'fuera_presupuesto' => true] + $fila;
            } elseif (($gasto && ! empty($item['presupuesto_partida_id'])) || ($partes && ($gasto || ! empty($item['presupuesto_partida_id'])))) {
                $errores["items.$i.cargo"] = ['Elige una partida o un gasto general, no los dos.'];
            } elseif ($gasto && ! $gastos->contains($gasto)) {
                $errores["items.$i.cargo"] = [QuienPide::porQueNo($empresaId, QuienPide::GASTO, $gasto) ?? 'Ese gasto general ya no se puede elegir desde este lugar: elige otro.'];
            } elseif ($gasto) {
                $fila['presupuesto_gasto_id'] = $gasto;
            } elseif ($obligaCargo && ! $partes && empty($item['presupuesto_partida_id'])) {
                $errores["items.$i.cargo"] = ['Elige a qué se carga: '.(implode(' o ', array_filter([$usaPartidas ? 'una partida' : null, PedidoPorGasto::usa($lugar) ? 'un gasto general' : null])) ?: 'un centro de costo').'.'];
            }
            $compra = null; // la fila del APU o de su complemento con que se pide
            if (! empty($item['presupuesto_partida_id'])) {
                $carga = $cargar($item);
                if (is_string($carga)) {
                    $errores["items.$i.presupuesto_partida_id"] = [$carga];
                } else {
                    $fila = $carga[0] + $fila;
                    $compra = $carga[1];
                }
            } elseif ($partes) {
                [$fila['repartos'], $compra, $error, $campo] = $this->validarPartes($partes, $fila['cantidad'], $cargar, $tym, $numeros);
                if ($error) {
                    $errores["items.$i.$campo"] = [$error];
                }
            }
            if ($fila['cantidad'] <= 0) {
                $errores["items.$i.cantidad"] = ['La cantidad debe ser mayor que 0 (hasta 3 decimales).'];
            }

            if (! empty($item['material_id'])) {
                $material = $materiales->get((int) $item['material_id']);
                if ($clase !== Requerimiento::CLASE_MATERIAL) {
                    $errores["items.$i.material_id"] = ['En un requerimiento de servicios la descripción se escribe a mano.'];
                } elseif (! $material || ! $material->activo) {
                    $errores["items.$i.material_id"] = ['Ese material no existe en el catálogo o está inactivo.'];
                } elseif (($compra['unidad_medida_id'] ?? null) !== null && $material->unidad_medida_id !== $compra['unidad_medida_id']) {
                    $errores["items.$i.material_id"] = ["Ese material se mide en {$unidades->get($material->unidad_medida_id)?->nombre} y este insumo se pide en {$compra['unidad']}: elige otro o escríbelo a mano."];
                } else {
                    $fila['material_id'] = $material->id;
                    $fila['descripcion'] = self::descripcionDe($material);
                    $fila['unidad_medida_id'] = $material->unidad_medida_id;
                }
            } else {
                $fila['descripcion'] = $this->texto($item['descripcion'] ?? null);
                if ($fila['descripcion'] === null) {
                    $errores["items.$i.descripcion"] = [$clase === Requerimiento::CLASE_MATERIAL ? 'Elige un material del catálogo o escribe la descripción.' : 'Escribe la descripción del servicio.'];
                }
                // La del insumo; o la escrita y, si falta, la del recurso del APU.
                $delApu = $compra ?? (empty($item['unidad_medida_id']) && isset($fila['recurso_clave']) ? $recursos[$fila['presupuesto_partida_id']][$fila['recurso_clave']] : null);
                $unidad = $unidades->get((int) ($delApu ? $delApu['unidad_medida_id'] : $item['unidad_medida_id'] ?? 0));
                if (($delApu['unidad'] ?? null) !== null && ! $unidad) {
                    $porCrear[$i] = $delApu['unidad']; // la del APU; se busca o crea si todo lo demás está bien
                } elseif (! $unidad || ! $unidad->activo) {
                    $errores["items.$i.unidad_medida_id"] = ['Elige la unidad de medida.'];
                } else {
                    $fila['unidad_medida_id'] = $unidad->id;
                }
            }

            if (! empty($item['fase_proyecto_id'])) {
                $fase = $fases->get((int) $item['fase_proyecto_id']);
                if (! $fase || ! $fase->activo) {
                    $errores["items.$i.fase_proyecto_id"] = ['Esa fase no existe o está inactiva.'];
                } else {
                    $fila['fase_proyecto_id'] = $fase->id;
                }
            }
            $limpios[] = $fila;
        }
        if ($errores) {
            throw ValidationException::withMessages($errores);
        }
        foreach ($porCrear as $i => $escrita) {
            $limpios[$i]['unidad_medida_id'] = PedidoPorPartida::unidadDelApu($empresaId, $escrita)->id;
        }

        return $limpios;
    }

    /**
     * Las partidas de un ítem que se pide para varias, y cuánto le toca a cada una.
     *
     * @return array{0: list<array<string, mixed>>, 1: ?array<string, mixed>, 2: ?string, 3: string} repartos, compra, error y su campo
     */
    private function validarPartes(array $partes, float $total, callable $cargar, array $tym, array $numeros): array
    {
        $repartos = $compras = [];
        foreach (array_values($partes) as $p) {
            $carga = $cargar($p);
            $numero = $numeros[(int) $p['presupuesto_partida_id']] ?? null;
            if (is_string($carga)) {
                return [[], null, ($numero ? "Partida $numero: " : '').$carga, 'partes'];
            }
            if ($tym[(int) $p['presupuesto_partida_id']]) {
                return [[], null, "$numero se controla por monto: ponla en un ítem aparte.", 'partes'];
            }
            [$fila, $compra] = $carga;
            $clave = $fila['presupuesto_partida_id'].'|'.($fila['insumo_clave'] ?? '').'|'.($fila['compra_clave'] ?? '').'|'.($fila['recurso_clave'] ?? '');
            if (isset($repartos[$clave])) {
                return [[], null, "La partida $numero está dos veces en este ítem.", 'partes'];
            }
            $repartos[$clave] = $fila + ['centro_costo' => $this->texto($p['centro_costo'] ?? null), 'necesita' => (int) round((float) $p['cantidad'] * 1000)];
            if ($repartos[$clave]['necesita'] <= 0) {
                return [[], null, 'La cantidad de cada partida debe ser mayor que 0 (hasta 3 decimales).', 'partes'];
            }
            if ($compra) {
                $compras[$compra['unidad_medida_id'] ?? mb_strtoupper(trim($compra['unidad']))] = $compra;
            }
        }
        if (count($compras) > 1) {
            return [[], null, 'Estas partidas piden el material en unidades distintas ('.implode(', ', array_column($compras, 'unidad')).'): van en ítems separados.', 'partes'];
        }
        $repartos = array_values($repartos);
        $tocan = PedidoPorPartida::repartir(array_column($repartos, 'necesita'), (int) round($total * 1000));
        if ($tocan === null) {
            return [[], null, 'El total debe ser lo que suman las partidas o su redondeo a la unidad siguiente. Para pedir más o menos, cambia la cantidad de una partida.', 'cantidad'];
        }
        foreach ($repartos as $k => &$r) {
            $r = ['necesita' => $r['necesita'] / 1000, 'cantidad' => $tocan[$k] / 1000] + $r;
        }

        return [$repartos, $compras ? reset($compras) : null, null, ''];
    }

    public static function descripcionDe(Material $m): string
    {
        return BuscadorMateriales::descripcionDe($m);
    }

    /** MAYÚSCULAS sin espacios de más; vacío → null. */
    private function texto(?string $valor): ?string
    {
        $valor = $valor === null ? '' : mb_strtoupper(preg_replace('/\s+/u', ' ', trim($valor)));

        return $valor === '' ? null : $valor;
    }

    /** Sus lugares de trabajo activos, con área y proyecto. El del gerente es el área «Gerente general» (no se guarda como empleado). */
    private function lugares(CuentaEmpleado|User $cuenta)
    {
        if ($cuenta instanceof User) {
            $area = Area::where('empresa_id', $cuenta->empresa_id)->where('del_sistema', true)->where('nombre', Area::GERENTE_GENERAL)->firstOrFail();
            $lugar = (new Empleado)->forceFill(['id' => 0, 'empresa_id' => $cuenta->empresa_id, 'area_id' => $area->id, 'nombre_completo' => $cuenta->name])->setRelation('area', $area)->setRelation('proyecto', null);
            $lugar->gerente = true;

            return collect([$lugar]);
        }

        return $cuenta->empleadosActivos()->with(['area:id,nombre,codigo,tipo,modulos', 'proyecto:id,codigo,nombre'])
            ->orderBy('proyecto_id')->orderBy('id')->get();
    }

    private function verificarPropio(CuentaEmpleado|User $cuenta, Requerimiento $req): void
    {
        abort_unless($req->empresa_id === $cuenta->empresa_id && $cuenta instanceof User ? $req->user_id === $cuenta->id : $req->empresa_id === $cuenta->empresa_id
            && $cuenta->empleados()->whereKey($req->empleado_id)->exists(), 404);
    }

    private function cuenta(Request $request): CuentaEmpleado|User
    {
        $cuenta = $request->user();
        abort_unless($cuenta instanceof User ? $cuenta->esGerente() && $cuenta->empresa_id !== null : $cuenta instanceof CuentaEmpleado, 403);

        return $cuenta;
    }
}
