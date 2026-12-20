<?php

namespace App\Http\Controllers;

use App\Models\TrasladoAlmacenItem;
use App\Services\AlcanceStock;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * «Movimiento entre almacenes» de solo ver (decisión del usuario: lo ven
 * el gerente, los administradores, el residente y el logístico). Mismo
 * alcance que el stock de solo ver: gerente y administrador corporativo →
 * todos los almacenes; residente y administrador de obra → los almacenes
 * de su proyecto (un movimiento se ve si sale de uno de ellos o llega a
 * uno de ellos). Con descarga en Excel.
 */
class TrasladoConsultaController extends Controller
{
    public function opciones(Request $request)
    {
        return response()->json([
            'almacenes' => $this->alcance($request)->almacenes->map(fn ($a) => EnvioAlmacenController::almacen($a))->values(),
            'estados' => collect(TrasladoAlmacenItem::ESTADOS)->map(fn ($t, $v) => ['valor' => $v, 'texto' => $t])->values(),
        ]);
    }

    public function index(Request $request)
    {
        $this->validar($request);
        $porEstado = $this->consulta($request, TrasladoAlmacenItem::query())->selectRaw('estado, COUNT(*) AS n')->groupBy('estado')->pluck('n', 'estado');
        $q = $this->consulta($request);
        TrasladoAlmacenController::filtrar($q, $request);
        $pagina = $q->paginate((int) ($request->query('por_pagina') ?: 20));

        return response()->json([
            'data' => collect($pagina->items())->map(fn ($i) => TrasladoAlmacenController::fila($i))->values(),
            'total' => $pagina->total(),
            'pagina' => $pagina->currentPage(),
            'por_pagina' => $pagina->perPage(),
            'por_estado' => $porEstado,
        ]);
    }

    public function excel(Request $request)
    {
        $this->validar($request);
        $q = $this->consulta($request);
        TrasladoAlmacenController::filtrar($q, $request);

        return TrasladoAlmacenController::descargarExcel($q);
    }

    // ───────────────────────── Ayudas ─────────────────────────

    private function validar(Request $request): void
    {
        $request->validate([
            'estado' => ['nullable', Rule::in(array_keys(TrasladoAlmacenItem::ESTADOS))],
            'almacen_id' => ['nullable', 'integer'],
            'buscar' => ['nullable', 'string', 'max:100'],
            'por_pagina' => ['nullable', 'integer', 'min:5', 'max:100'],
        ]);
    }

    /** Movimientos que salen de, o llegan a, los almacenes que ve. */
    private function consulta(Request $request, ?Builder $q = null): Builder
    {
        $ids = $this->alcance($request)->almacenes->keys();

        return ($q ?? TrasladoAlmacenController::consulta())->whereHas('traslado', fn ($t) => $t->where(fn ($o) => $o->whereIn('almacen_origen_id', $ids)->orWhereIn('almacen_destino_id', $ids)));
    }

    private function alcance(Request $request): AlcanceStock
    {
        $alcance = AlcanceStock::de($request->user(), 'consulta');
        abort_unless($alcance, 403, 'No tienes acceso a esta consulta.');

        return $alcance;
    }
}
