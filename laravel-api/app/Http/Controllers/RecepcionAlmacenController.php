<?php

namespace App\Http\Controllers;

use App\Models\Almacen;
use App\Models\CuentaEmpleado;
use App\Models\Empleado;
use App\Models\EnvioAlmacen;
use App\Models\EnvioAlmacenItem;
use App\Models\Material;
use App\Models\MovimientoAlmacen;
use App\Models\ReingresoAlmacen;
use App\Models\Requerimiento;
use App\Models\UnidadMedida;
use App\Services\AlmacenesACargo;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * «2.1 Agregar requerimiento a almacén» del responsable del almacén
 * (Bloque F, hoja «Parte de módulo de almacén»).
 *
 * Ve lo que el logístico mandó a SUS almacenes (status «RUTA»). Al abrir
 * un envío, por cada producto registra: cantidad recibida, fecha de
 * ingreso, estado del material (nuevo / vencido / malogrado), ubicación,
 * comentario para el logístico y el proveedor, y OK / FALTANTE. Con
 * «Agregar almacén» + «Guardar», lo recibido se suma al stock y ya no se
 * cambia. También ve el stock de sus almacenes (solo para ver).
 */
class RecepcionAlmacenController extends Controller
{
    /** Productos que esperan al almacén: la primera llegada o un reingreso del proveedor. */
    private const POR_RECIBIR = [EnvioAlmacenItem::EN_RUTA, EnvioAlmacenItem::REINGRESO_EN_RUTA];

    /** Mis almacenes (de los que soy responsable), con lo que tienen por recibir. */
    public function almacenes(Request $request)
    {
        $almacenes = $this->misAlmacenes($request);
        $enRuta = EnvioAlmacenItem::query()
            ->join('envios_almacen as e', 'e.id', '=', 'envio_almacen_items.envio_almacen_id')
            ->whereIn('e.almacen_id', $almacenes->keys())->whereIn('envio_almacen_items.estado', self::POR_RECIBIR)
            ->selectRaw('e.almacen_id, count(*) as n')->groupBy('e.almacen_id')->pluck('n', 'almacen_id');

        return response()->json([
            'data' => $almacenes->map(fn (Almacen $a) => EnvioAlmacenController::almacen($a) + [
                'estado' => $a->estado,
                'por_recibir' => (int) ($enRuta[$a->id] ?? 0),
            ])->values(),
            'estados_material' => collect(EnvioAlmacenItem::ESTADOS_MATERIAL)->map(fn ($t, $v) => ['valor' => $v, 'texto' => $t])->values(),
            'resultados' => collect(EnvioAlmacenItem::RESULTADOS)->map(fn ($t, $v) => ['valor' => $v, 'texto' => $t])->values(),
            'hoy' => now()->setTimezone(Requerimiento::ZONA)->toDateString(),
        ]);
    }

    /**
     * Envíos (guías) a mis almacenes. `ver`: por_recibir (con algún producto
     * en ruta) | todos (sin anulados).
     */
    public function index(Request $request)
    {
        $request->validate([
            'almacen_id' => ['nullable', 'integer'],
            'ver' => ['nullable', Rule::in(['por_recibir', 'todos'])],
            'buscar' => ['nullable', 'string', 'max:100'],
            'por_pagina' => ['nullable', 'integer', 'min:5', 'max:100'],
        ]);
        $ids = $this->misAlmacenes($request)->keys();
        if ($request->filled('almacen_id')) {
            abort_unless($ids->contains((int) $request->query('almacen_id')), 404, 'Ese almacén no está a tu cargo.');
            $ids = collect([(int) $request->query('almacen_id')]);
        }
        $buscar = trim((string) $request->query('buscar'));
        $enRuta = fn ($q) => $q->whereHas('items', fn ($i) => $i->whereIn('estado', self::POR_RECIBIR));
        $base = EnvioAlmacen::whereIn('almacen_id', $ids)->where('estado', EnvioAlmacen::EN_RUTA)
            ->when($buscar !== '', function ($q) use ($buscar) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], mb_strtoupper($buscar)).'%';
                $q->where(fn ($w) => $w->whereRaw("guia_serie || '-' || guia_numero LIKE ?", [$like])
                    ->orWhereHas('proveedor', fn ($p) => $p->where('razon_social', 'like', $like)->orWhere('ruc', 'like', $like))
                    ->orWhereHas('requerimiento', fn ($r) => $r->whereRaw("LPAD(correlativo::text, 4, '0') || '-' || LPAD(codigo_area::text, 4, '0') || '-' || anio LIKE ?", [$like])
                        ->orWhere('area_nombre', 'like', $like)));
            });

        $pagina = (clone $base)
            ->when($request->query('ver', 'por_recibir') === 'por_recibir', $enRuta)
            ->with(['almacen:id,nombre,codigo,tipo', 'proveedor:id,ruc,razon_social', 'requerimiento:id,correlativo,codigo_area,anio,fecha,area_nombre,proyecto_id',
                'requerimiento.proyecto:id,codigo', 'orden:id,correlativo,anio,tipo_orden_id', 'orden.tipoOrden:id,abreviatura', 'ordenesGeneradas.tipoOrden:id,abreviatura', 'items:id,envio_almacen_id,estado'])
            ->orderByDesc('enviado_en')->orderByDesc('id')
            ->paginate((int) ($request->query('por_pagina') ?: 20));

        return response()->json([
            'data' => collect($pagina->items())->map(fn (EnvioAlmacen $e) => $this->fila($e))->values(),
            'total' => $pagina->total(),
            'pagina' => $pagina->currentPage(),
            'por_pagina' => $pagina->perPage(),
            'por_recibir' => (clone $base)->where($enRuta)->count(),
        ]);
    }

    public function show(Request $request, EnvioAlmacen $envio)
    {
        $this->verificar($request, $envio);

        return response()->json(['data' => $this->detalle($envio)]);
    }

    /**
     * «Agregar almacén» + «Guardar»: registra la recepción de los productos
     * indicados (los demás siguen en ruta). Lo recibido entra al stock.
     */
    public function recibir(Request $request, EnvioAlmacen $envio)
    {
        $empleado = $this->verificar($request, $envio);
        $hoy = now()->setTimezone(Requerimiento::ZONA)->toDateString();
        $data = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.id' => ['required', 'integer', 'distinct'],
            'items.*.cantidad_recibida' => ['required', 'numeric', 'min:0', 'max:99999999999', 'decimal:0,3'],
            'items.*.fecha_ingreso' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$hoy],
            'items.*.estado_material' => ['required', Rule::in(array_keys(EnvioAlmacenItem::ESTADOS_MATERIAL))],
            'items.*.ubicacion' => ['nullable', 'string', 'max:50'],
            'items.*.comentario' => ['nullable', 'string', 'max:300'],
            'items.*.resultado' => ['required', Rule::in(array_keys(EnvioAlmacenItem::RESULTADOS))],
        ], [
            'items.required' => 'Marca «Agregar almacén» en al menos un producto.',
            'items.min' => 'Marca «Agregar almacén» en al menos un producto.',
            'items.*.cantidad_recibida.required' => 'Escribe la cantidad que llegó.',
            'items.*.cantidad_recibida.decimal' => 'La cantidad puede tener hasta 3 decimales.',
            'items.*.fecha_ingreso.required' => 'Elige la fecha de ingreso.',
            'items.*.fecha_ingreso.before_or_equal' => 'La fecha de ingreso no puede ser futura.',
            'items.*.estado_material.required' => 'Elige el estado del material.',
            'items.*.resultado.required' => 'Elige OK o FALTANTE.',
        ], [
            'items.*.cantidad_recibida' => 'cantidad recibida', 'items.*.fecha_ingreso' => 'fecha de ingreso',
            'items.*.estado_material' => 'estado del material', 'items.*.ubicacion' => 'ubicación',
            'items.*.comentario' => 'comentario', 'items.*.resultado' => 'OK / faltante',
        ]);

        $n = DB::transaction(function () use ($envio, $data, $empleado) {
            $e = EnvioAlmacen::whereKey($envio->id)->lockForUpdate()->first();
            abort_unless($e->estado === EnvioAlmacen::EN_RUTA, 409, 'Este envío ya no está en ruta.');
            $items = $e->items()->get()->keyBy('id');
            $errores = [];
            $filas = [];
            foreach ($data['items'] as $k => $dato) {
                $it = $items[$dato['id']] ?? null;
                if (! $it) {
                    $errores["items.$k.id"] = ['Ese producto no es de este envío.'];

                    continue;
                }
                if ($it->estado !== EnvioAlmacenItem::EN_RUTA) {
                    $errores["items.$k.id"] = ["{$it->descripcion}: ya se registró su ingreso."];

                    continue;
                }
                $recibida = round((float) $dato['cantidad_recibida'], 3);
                if ($recibida > (float) $it->cantidad + 0.0005) {
                    $errores["items.$k.cantidad_recibida"] = ['No puede ser más de lo enviado ('.self::numero((float) $it->cantidad).').'];
                }
                if ($dato['resultado'] === EnvioAlmacenItem::OK && $recibida + 0.0005 < (float) $it->cantidad) {
                    $errores["items.$k.resultado"] = ['Llegó menos de lo enviado: marca FALTANTE.'];
                }
                $comentario = self::mayusculas($dato['comentario'] ?? null);
                if ($dato['resultado'] === EnvioAlmacenItem::FALTANTE && $comentario === null) {
                    $errores["items.$k.comentario"] = ['Escribe un comentario para el logístico y el proveedor (qué falta o qué pasó).'];
                }
                $filas[] = [$it, [
                    'cantidad_recibida' => $recibida,
                    'fecha_ingreso' => $dato['fecha_ingreso'],
                    'estado_material' => $dato['estado_material'],
                    'ubicacion' => self::mayusculas($dato['ubicacion'] ?? null),
                    'comentario' => $comentario,
                    'resultado' => $dato['resultado'],
                ]];
            }
            if ($errores) {
                throw ValidationException::withMessages($errores);
            }
            foreach ($filas as [$it, $datos]) {
                $it->setRelation('envio', $e);
                $it->registrarRecepcion($datos, $empleado);
            }

            return count($filas);
        });

        return response()->json([
            'message' => $n === 1 ? 'Ingreso registrado: 1 producto agregado al almacén.' : "Ingreso registrado: $n productos agregados al almacén.",
            'data' => $this->detalle($envio->fresh()),
        ]);
    }

    /**
     * Recibe el reingreso de un producto observado: lo que llegó se suma al
     * stock y el producto queda conforme (OK) u observado otra vez (FALTANTE).
     */
    public function recibirReingreso(Request $request, EnvioAlmacen $envio, ReingresoAlmacen $reingreso)
    {
        $empleado = $this->verificar($request, $envio);
        abort_unless($reingreso->item && $reingreso->item->envio_almacen_id === $envio->id, 404);
        $hoy = now()->setTimezone(Requerimiento::ZONA)->toDateString();
        $data = $request->validate([
            'cantidad_recibida' => ['required', 'numeric', 'min:0', 'max:99999999999', 'decimal:0,3'],
            'fecha_reingreso' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$hoy],
            'estado_material' => ['required', Rule::in(array_keys(EnvioAlmacenItem::ESTADOS_MATERIAL))],
            'ubicacion' => ['nullable', 'string', 'max:50'],
            'comentario' => ['nullable', 'string', 'max:300'],
            'resultado' => ['required', Rule::in(array_keys(EnvioAlmacenItem::RESULTADOS))],
        ], [
            'cantidad_recibida.required' => 'Escribe la cantidad que llegó.',
            'fecha_reingreso.required' => 'Elige la fecha de reingreso.',
            'fecha_reingreso.before_or_equal' => 'La fecha de reingreso no puede ser futura.',
            'estado_material.required' => 'Elige el estado del material.',
            'resultado.required' => 'Elige OK o FALTANTE.',
        ], ['cantidad_recibida' => 'cantidad recibida', 'fecha_reingreso' => 'fecha de reingreso', 'estado_material' => 'estado del material']);

        DB::transaction(function () use ($reingreso, $data, $empleado) {
            $r = ReingresoAlmacen::whereKey($reingreso->id)->lockForUpdate()->first();
            abort_unless($r->estado === ReingresoAlmacen::EN_RUTA, 409, 'Este reingreso ya se registró.');
            $item = $r->item;
            $recibida = round((float) $data['cantidad_recibida'], 3);
            $errores = [];
            if ($recibida > (float) $r->cantidad + 0.0005) {
                $errores['cantidad_recibida'] = ['No puede ser más de lo que reenvió el proveedor ('.self::numero((float) $r->cantidad).').'];
            }
            if ($data['resultado'] === EnvioAlmacenItem::OK && $item->cantidadTotalRecibida() + $recibida + 0.0005 < (float) $item->cantidad) {
                $errores['resultado'] = ['Todavía falta material para completar lo enviado: marca FALTANTE.'];
            }
            $comentario = self::mayusculas($data['comentario'] ?? null);
            if ($data['resultado'] === EnvioAlmacenItem::FALTANTE && $comentario === null) {
                $errores['comentario'] = ['Escribe un comentario para el logístico y el proveedor (qué falta o qué pasó).'];
            }
            if ($errores) {
                throw ValidationException::withMessages($errores);
            }
            $r->registrarRecepcion([
                'cantidad_recibida' => $recibida,
                'fecha_reingreso' => $data['fecha_reingreso'],
                'estado_material' => $data['estado_material'],
                'ubicacion' => self::mayusculas($data['ubicacion'] ?? null),
                'comentario' => $comentario,
                'resultado' => $data['resultado'],
            ], $empleado);
            // Si el almacén comenta este reingreso, ese pasa a ser el comentario del producto (lo ven logístico y proveedor).
            if ($comentario !== null) {
                $item->refresh();
                $item->forceFill(['comentario' => $comentario])->save();
            }
        });

        return response()->json([
            'message' => $data['resultado'] === EnvioAlmacenItem::OK ? 'Reingreso registrado: el producto quedó conforme.' : 'Reingreso registrado con FALTANTE: el proveedor deberá volver a enviar.',
            'data' => $this->detalle($envio->fresh()),
        ]);
    }

    /** Stock de uno de mis almacenes (solo para ver). */
    public function stock(Request $request)
    {
        $request->validate(['almacen_id' => ['required', 'integer'], 'buscar' => ['nullable', 'string', 'max:100']]);
        $almacenes = $this->misAlmacenes($request);
        $a = $almacenes->get((int) $request->query('almacen_id'));
        abort_unless($a, 404, 'Ese almacén no está a tu cargo.');
        $filas = MovimientoAlmacen::stock($a->id);
        $unidades = UnidadMedida::whereIn('id', $filas->pluck('unidad_medida_id')->unique())->pluck('abreviatura', 'id');
        $codigos = Material::whereIn('id', $filas->pluck('material_id')->filter()->unique())->pluck('codigo', 'id');
        $buscar = mb_strtoupper(trim((string) $request->query('buscar')));

        return response()->json(['data' => $filas
            ->map(fn ($f) => [
                'material_id' => $f->material_id,
                'codigo' => $f->material_id ? ($codigos[$f->material_id] ?? null) : null,
                'descripcion' => $f->descripcion,
                'unidad' => $unidades[$f->unidad_medida_id] ?? null,
                'stock' => round((float) $f->stock, 3),
            ])
            ->filter(fn ($f) => $buscar === '' || str_contains($f['descripcion'], $buscar) || str_contains((string) $f['codigo'], $buscar))
            ->values()]);
    }

    // ---------- Formatos ----------

    private function fila(EnvioAlmacen $e): array
    {
        $req = $e->requerimiento;

        return [
            'id' => $e->id,
            'requerimiento_numero' => $req?->numero,
            'area' => $req?->area_nombre,
            'ambito' => $req?->proyecto_id ? 'proyecto' : 'corporativo',
            'proyecto' => $req?->proyecto?->codigo,
            'orden_numero' => $e->numeroOrden(),
            'proveedor' => $e->proveedor?->razon_social,
            'guia' => $e->guia,
            'guia_fecha' => $e->guia_fecha?->format('Y-m-d'),
            'enviado_en' => $e->enviado_en?->toIso8601String(),
            'almacen' => $e->almacen ? ['id' => $e->almacen->id, 'nombre' => $e->almacen->nombre, 'codigo' => $e->almacen->codigo] : null,
            'productos' => $e->items->count(),
            'estado_almacen' => EnvioAlmacenController::resumenEstados($e->items),
            'en_ruta' => $e->items->where('estado', EnvioAlmacenItem::EN_RUTA)->count(),
            'reingresos_en_ruta' => $e->items->where('estado', EnvioAlmacenItem::REINGRESO_EN_RUTA)->count(),
        ];
    }

    private function detalle(EnvioAlmacen $e): array
    {
        $e->loadMissing(['almacen.proyecto:id,codigo,nombre', 'almacen.responsable:id,nombre_completo', 'proveedor:id,ruc,razon_social',
            'requerimiento.proyecto:id,codigo', 'orden.tipoOrden:id,abreviatura', 'logistico:id,nombre_completo',
            'items.unidadMedida:id,abreviatura', 'items.recibidoPor:id,nombre_completo', 'items.requerimientoItem:id,descripcion,centro_costo,observaciones,presupuesto_partida_id,presupuesto_gasto_id,centro_adicional_id,insumo',
            'items.requerimientoItem.partida.presupuesto.proyecto', 'items.requerimientoItem.repartos.partida.presupuesto.proyecto', 'items.requerimientoItem.gasto.presupuesto.proyecto', 'items.requerimientoItem.centroAdicional.presupuesto.proyecto', 'items.requerimientoItem.partidaCorporativa.grupo', 'items.requerimientoItem.partidaCorporativa.presupuesto', 'items.reingresos']);

        return $this->fila($e) + [
            'almacen' => EnvioAlmacenController::almacen($e->almacen),
            'proveedor_ruc' => $e->proveedor?->ruc,
            'logistico' => $e->logistico?->nombre_completo,
            'items' => $e->items->map(fn (EnvioAlmacenItem $i) => [
                'id' => $i->id,
                'item' => $i->item,
                'descripcion' => $i->descripcion,
                'unidad' => $i->unidadMedida?->abreviatura,
                'cantidad' => (float) $i->cantidad,
                'centro_costo' => implode("\n", $i->requerimientoItem?->lineasCentroCosto((bool) $e->requerimiento?->proyecto_id) ?? []),
                'observaciones' => $i->requerimientoItem?->observaciones,
                'estado' => $i->estado,
                'estado_texto' => EnvioAlmacenItem::ESTADOS[$i->estado] ?? $i->estado,
                'cantidad_recibida' => $i->cantidad_recibida === null ? null : (float) $i->cantidad_recibida,
                'fecha_ingreso' => $i->fecha_ingreso?->format('Y-m-d'),
                'estado_material' => $i->estado_material,
                'ubicacion' => $i->ubicacion,
                'comentario' => $i->comentario,
                'resultado' => $i->resultado,
                'recibido_por' => $i->recibidoPor?->nombre_completo,
                'recibido_en' => $i->recibido_en?->toIso8601String(),
                'total_recibido' => $i->recibido_en ? $i->cantidadTotalRecibida() : null,
                // Reingreso del proveedor que llegó (en ruta) y los ya recibidos.
                'reingreso' => ($r = $i->reingresos->firstWhere('estado', ReingresoAlmacen::EN_RUTA)) ? ConformidadProveedorController::reingreso($r) : null,
                'reingresos' => $i->reingresos->where('estado', ReingresoAlmacen::RECIBIDO)->map(fn ($r) => ConformidadProveedorController::reingreso($r))->values()->all(),
            ])->values()->all(),
        ];
    }

    private static function mayusculas(?string $t): ?string
    {
        $t = mb_strtoupper(preg_replace('/\s+/u', ' ', trim((string) $t)));

        return $t === '' ? null : $t;
    }

    private static function numero(float $n): string
    {
        return rtrim(rtrim(number_format($n, 3, '.', ''), '0'), '.');
    }

    // ---------- Acceso ----------

    /** Mis registros activos cuya área usa el módulo Almacén. */
    private function misEmpleados(Request $request): Collection
    {
        $cuenta = $request->user();
        abort_unless($cuenta instanceof CuentaEmpleado, 403);
        $empleados = AlmacenesACargo::empleados($cuenta);
        abort_if($empleados->isEmpty(), 403, 'Tu área no tiene el módulo Almacén.');

        return $empleados;
    }

    /** Almacenes (no cerrados) de los que soy responsable, por id. */
    private function misAlmacenes(Request $request): Collection
    {
        $empleados = $this->misEmpleados($request);

        return AlmacenesACargo::almacenes($request->user(), $empleados);
    }

    /** El envío va a un almacén a mi cargo; devuelve mi registro de empleado responsable de ese almacén. */
    private function verificar(Request $request, EnvioAlmacen $envio): Empleado
    {
        $empleados = $this->misEmpleados($request);
        $almacen = $envio->almacen;
        abort_unless($envio->empresa_id === $request->user()->empresa_id && $almacen && $almacen->estado !== 'cerrado'
            && $empleados->has($almacen->responsable_id), 404);
        abort_if($envio->estado === EnvioAlmacen::BORRADOR, 404);

        return $empleados->get($almacen->responsable_id);
    }
}
