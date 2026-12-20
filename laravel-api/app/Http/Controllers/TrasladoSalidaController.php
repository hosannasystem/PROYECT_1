<?php

namespace App\Http\Controllers;

use App\Models\Area;
use App\Models\CuentaEmpleado;
use App\Models\Empleado;
use App\Models\MovimientoAlmacen;
use App\Models\TrasladoAlmacenItem;
use App\Models\TrasladoAlmacenSalida;
use App\Services\AlmacenesACargo;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * «Movimiento entre almacenes», parte del responsable del almacén de
 * ORIGEN (hojas «Parte de almacenero de sede principal / de obra» y
 * «Pantalla de envío»):
 * - «Ver solicitudes de logístico»: aprueba (OK) o rechaza (con motivo) y
 *   escribe el tiempo de uso según el chat;
 * - ya aprobado, digita la guía y envía: elige de qué filas del stock sale
 *   (ubicación, código de inventario) con su estado y condición; baja el
 *   stock y queda la fecha de salida;
 * - «Pantalla de envío»: lo enviado, con la fecha de recepción y si llegó
 *   conforme cuando el almacén de destino lo recibe.
 * Solo ve lo que sale de los almacenes a su cargo.
 */
class TrasladoSalidaController extends Controller
{
    /** Mis almacenes (para el filtro) y los textos de estado y condición. */
    public function opciones(Request $request)
    {
        return response()->json([
            'almacenes' => $this->misAlmacenes($request)->map(fn ($a) => EnvioAlmacenController::almacen($a))->values(),
            'estados_material' => collect(TrasladoAlmacenSalida::ESTADOS_MATERIAL)->map(fn ($t, $v) => ['valor' => $v, 'texto' => $t])->values(),
            'condiciones' => collect(TrasladoAlmacenSalida::CONDICIONES)->map(fn ($t, $v) => ['valor' => $v, 'texto' => $t])->values(),
        ]);
    }

    /** ?vista=solicitudes (solicitado/aprobado/rechazado) | envios (en ruta, conforme, observado) | todas. */
    public function index(Request $request)
    {
        $request->validate([
            'vista' => ['nullable', Rule::in(['solicitudes', 'envios', 'todas'])],
            'estado' => ['nullable', Rule::in(array_keys(TrasladoAlmacenItem::ESTADOS))],
            'almacen_id' => ['nullable', 'integer'],
            'buscar' => ['nullable', 'string', 'max:100'],
            'por_pagina' => ['nullable', 'integer', 'min:5', 'max:100'],
        ]);
        $ids = $this->misAlmacenes($request)->keys();
        $base = fn () => TrasladoAlmacenItem::whereHas('traslado', fn ($t) => $t->whereIn('almacen_origen_id', $ids));
        $estados = match ($request->query('vista', 'solicitudes')) {
            'solicitudes' => [TrasladoAlmacenItem::SOLICITADO, TrasladoAlmacenItem::APROBADO, TrasladoAlmacenItem::RECHAZADO],
            'envios' => [TrasladoAlmacenItem::EN_RUTA, TrasladoAlmacenItem::CONFORME, TrasladoAlmacenItem::OBSERVADO],
            default => array_keys(TrasladoAlmacenItem::ESTADOS),
        };
        $q = TrasladoAlmacenController::consulta()->whereHas('traslado', fn ($t) => $t->whereIn('almacen_origen_id', $ids))->whereIn('estado', $estados);
        TrasladoAlmacenController::filtrar($q, $request);
        $pagina = $q->paginate((int) ($request->query('por_pagina') ?: 20));

        return response()->json([
            'data' => collect($pagina->items())->map(fn ($i) => TrasladoAlmacenController::fila($i))->values(),
            'total' => $pagina->total(),
            'pagina' => $pagina->currentPage(),
            'por_pagina' => $pagina->perPage(),
            'por_estado' => $base()->selectRaw('estado, COUNT(*) AS n')->groupBy('estado')->pluck('n', 'estado'),
        ]);
    }

    public function aprobar(Request $request, TrasladoAlmacenItem $item)
    {
        $data = $request->validate(['tiempo_uso' => ['nullable', 'string', 'max:300']]);
        $item->aprobar($this->responsable($request, $item), $data['tiempo_uso'] ?? null);

        return $this->respuesta('Aprobado: ya puedes digitar la guía y enviarlo.', $item);
    }

    public function rechazar(Request $request, TrasladoAlmacenItem $item)
    {
        $data = $request->validate(['motivo' => ['nullable', 'string', 'max:300'], 'tiempo_uso' => ['nullable', 'string', 'max:300']]);
        $item->rechazar($this->responsable($request, $item), $data['motivo'] ?? null, $data['tiempo_uso'] ?? null);

        return $this->respuesta('Rechazado: el logístico verá el motivo.', $item);
    }

    /**
     * Para enviar: las filas del stock del origen con ese material (área,
     * ubicación, código de inventario, cantidad, guías) y el estado y la
     * condición sugeridos (los del último ingreso / del inventario inicial).
     */
    public function filas(Request $request, TrasladoAlmacenItem $item)
    {
        $this->responsable($request, $item);
        $origen = $item->traslado->almacen_origen_id;
        $filas = MovimientoAlmacen::stockPorUbicacion([$origen])
            ->filter(fn ($f) => (int) $f->unidad_medida_id === $item->unidad_medida_id
                && ($item->material_id ? (int) $f->material_id === $item->material_id : ($f->material_id === null && $f->descripcion === $item->descripcion)))
            ->values();
        $areas = Area::whereIn('id', $filas->pluck('area_id')->filter()->unique())->pluck('nombre', 'id');
        $condiciones = DB::table('inventario_almacen_items')->where('almacen_id', $origen)->where('vigente', true)
            ->whereIn('codigo_inventario', $filas->pluck('codigo_inventario')->filter()->unique())->pluck('condicion', 'codigo_inventario');

        return response()->json(['data' => $filas->map(function ($f) use ($origen, $areas, $condiciones, $item) {
            $clave = ['material_id' => $f->material_id, 'descripcion' => $f->descripcion, 'unidad_medida_id' => $f->unidad_medida_id,
                'area_id' => $f->area_id, 'ubicacion' => $f->ubicacion, 'codigo_inventario' => $f->codigo_inventario];
            $estado = MovimientoAlmacen::deFila(DB::table('movimientos_almacen'), $origen, $clave)
                ->where('tipo', 'entrada')->whereNotNull('estado_material')->orderByDesc('id')->value('estado_material');

            return [
                'area_id' => $f->area_id,
                'area' => $f->area_id ? ($areas[$f->area_id] ?? null) : ($f->codigo_inventario ? 'INVENTARIO INICIAL' : null),
                'ubicacion' => $f->ubicacion,
                'codigo_inventario' => $f->codigo_inventario,
                'stock' => (float) $f->stock,
                'guias' => $f->guias ? implode(', ', array_unique(explode(', ', $f->guias))) : null,
                'estado_material' => array_key_exists((string) $estado, TrasladoAlmacenSalida::ESTADOS_MATERIAL) ? $estado : 'nuevo',
                'condicion' => $condiciones[$f->codigo_inventario] ?? 'operativo',
            ];
        })->values(), 'item' => TrasladoAlmacenController::fila(TrasladoAlmacenController::consulta()->findOrFail($item->id))]);
    }

    public function enviar(Request $request, TrasladoAlmacenItem $item)
    {
        $data = $request->validate([
            'guia' => ['nullable', 'string', 'max:30'],
            'salidas' => ['nullable', 'array', 'max:200'],
            'salidas.*.area_id' => ['nullable', 'integer'],
            'salidas.*.ubicacion' => ['nullable', 'string', 'max:50'],
            'salidas.*.codigo_inventario' => ['nullable', 'string', 'max:50'],
            'salidas.*.cantidad' => ['nullable'],
            'salidas.*.estado_material' => ['nullable', 'string'],
            'salidas.*.condicion' => ['nullable', 'string'],
        ]);
        $item->enviar($this->responsable($request, $item), $data['guia'] ?? null, $data['salidas'] ?? []);

        return $this->respuesta('Enviado con la guía '.$item->guia.': el stock bajó y el almacén de destino ya lo ve para recibirlo.', $item);
    }

    // ───────────────────────── Ayudas ─────────────────────────

    private function respuesta(string $mensaje, TrasladoAlmacenItem $item)
    {
        return response()->json(['message' => $mensaje, 'data' => TrasladoAlmacenController::fila(TrasladoAlmacenController::consulta()->findOrFail($item->id))]);
    }

    /** El registro mío que es responsable del almacén de origen del ítem; si no, 404. */
    private function responsable(Request $request, TrasladoAlmacenItem $item): Empleado
    {
        $empleados = AlmacenesACargo::empleados($this->cuenta($request));
        $almacen = AlmacenesACargo::almacenes($this->cuenta($request), $empleados)->get($item->traslado->almacen_origen_id);
        abort_unless($almacen, 404, 'Esa solicitud no es de un almacén a tu cargo.');

        return $empleados[$almacen->responsable_id];
    }

    private function misAlmacenes(Request $request): Collection
    {
        return AlmacenesACargo::almacenes($this->cuenta($request));
    }

    private function cuenta(Request $request): CuentaEmpleado
    {
        $cuenta = $request->user();
        abort_unless($cuenta instanceof CuentaEmpleado, 403);

        return $cuenta;
    }
}
