<?php

namespace App\Http\Controllers;

use App\Models\CuentaEmpleado;
use App\Models\TrasladoAlmacenItem;
use App\Services\AlmacenesACargo;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * «Otros ingresos de material» (hoja «Parte de almacenero de obra -
 * Pantalla de recepción»): solo cuando ingresa material del almacén
 * principal o de otro almacén. El responsable del almacén de DESTINO ve lo
 * que le enviaron (lo que llenó el almacén de origen, bloqueado) y llena lo
 * suyo: cuánto llegó, ubicación (va al stock), ubicación del material
 * ingresante, CONFORME (OK / OBSERVADO), AGREGAR ALMACÉN y comentario; con
 * «RECEPCIONAR» se guardan todas las filas marcadas a la vez (todo o nada).
 */
class TrasladoIngresoController extends Controller
{
    public function opciones(Request $request)
    {
        return response()->json([
            'almacenes' => $this->misAlmacenes($request)->map(fn ($a) => EnvioAlmacenController::almacen($a))->values(),
        ]);
    }

    /** ?vista=por_recibir (en ruta) | recibidos (conforme / observado). */
    public function index(Request $request)
    {
        $request->validate([
            'vista' => ['nullable', Rule::in(['por_recibir', 'recibidos'])],
            'almacen_id' => ['nullable', 'integer'],
            'buscar' => ['nullable', 'string', 'max:100'],
            'por_pagina' => ['nullable', 'integer', 'min:5', 'max:100'],
        ]);
        $ids = $this->misAlmacenes($request)->keys();
        $estados = $request->query('vista', 'por_recibir') === 'recibidos'
            ? [TrasladoAlmacenItem::CONFORME, TrasladoAlmacenItem::OBSERVADO] : [TrasladoAlmacenItem::EN_RUTA];
        $deMis = fn ($q) => $q->whereHas('traslado', fn ($t) => $t->whereIn('almacen_destino_id', $ids));
        $q = $deMis(TrasladoAlmacenController::consulta())->whereIn('estado', $estados);
        TrasladoAlmacenController::filtrar($q, $request);
        $pagina = $q->paginate((int) ($request->query('por_pagina') ?: 50));

        return response()->json([
            'data' => collect($pagina->items())->map(fn ($i) => TrasladoAlmacenController::fila($i))->values(),
            'total' => $pagina->total(),
            'pagina' => $pagina->currentPage(),
            'por_pagina' => $pagina->perPage(),
            'por_recibir' => $deMis(TrasladoAlmacenItem::query())->where('estado', TrasladoAlmacenItem::EN_RUTA)->count(),
        ]);
    }

    /**
     * «RECEPCIONAR»: items[] con id, cantidad_recibida, ubicacion,
     * ubicacion_ingresante, conforme (ok|observado), agregar_almacen,
     * comentario. Todo o nada; errores con claves «items.N.campo».
     */
    public function recibir(Request $request)
    {
        $data = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.id' => ['required', 'integer', 'distinct'],
            'items.*.cantidad_recibida' => ['nullable'],
            'items.*.ubicacion' => ['nullable', 'string', 'max:50'],
            'items.*.ubicacion_ingresante' => ['nullable', 'string', 'max:50'],
            'items.*.conforme' => ['nullable', 'string'],
            'items.*.agregar_almacen' => ['nullable', 'boolean'],
            'items.*.comentario' => ['nullable', 'string', 'max:300'],
        ], ['items.required' => 'Marca OK u OBSERVADO en al menos una fila.']);
        $cuenta = $this->cuenta($request);
        $empleados = AlmacenesACargo::empleados($cuenta);
        $almacenes = AlmacenesACargo::almacenes($cuenta, $empleados);

        $items = collect($data['items'])->values()->map(function ($d) use ($almacenes, $empleados) {
            $item = TrasladoAlmacenItem::with('traslado:id,almacen_destino_id')->find($d['id']);
            $almacen = $item ? $almacenes->get($item->traslado->almacen_destino_id) : null;
            abort_unless($almacen, 404, 'Ese material no viene a un almacén a tu cargo.');

            return [$item, $empleados[$almacen->responsable_id], $d];
        });

        DB::transaction(function () use ($items) {
            foreach ($items as $n => [$item, $quien, $d]) {
                try {
                    $item->recibir($quien, $d);
                } catch (ValidationException $e) {
                    // Cada error con el número de fila, para mostrarlo en su lugar.
                    throw ValidationException::withMessages(collect($e->errors())
                        ->mapWithKeys(fn ($m, $k) => ["items.$n.$k" => 'Ítem '.$item->item.' ('.$item->descripcion.'): '.$m[0]])->all());
                }
            }
        });

        $ok = $items->filter(fn ($x) => $x[0]->estado === TrasladoAlmacenItem::CONFORME)->count();
        $obs = $items->count() - $ok;

        return response()->json([
            'message' => 'Recepcionado: '.$ok.' conforme'.($ok === 1 ? '' : 's').($obs ? ' y '.$obs.' observado'.($obs === 1 ? '' : 's') : '').'.',
            'data' => $items->map(fn ($x) => TrasladoAlmacenController::fila(TrasladoAlmacenController::consulta()->findOrFail($x[0]->id)))->values(),
        ]);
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
