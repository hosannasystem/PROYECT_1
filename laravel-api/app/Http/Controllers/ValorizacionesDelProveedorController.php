<?php

namespace App\Http\Controllers;

use App\Models\Proveedor;
use App\Models\ValorizacionProveedor;
use App\Services\RespuestaValorizacionProveedor as Servicio;
use App\Services\ValorizacionProveedorDocumento;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** «Mis valorizaciones» del proveedor: las que le envió el logístico; las aprueba o las observa. */
class ValorizacionesDelProveedorController extends Controller
{
    public function index(Request $request)
    {
        $filtros = $request->validate([
            'vista' => ['nullable', Rule::in(['por_responder', 'todas'])],
            'por_pagina' => ['nullable', 'integer', 'min:5', 'max:100'],
        ]);
        $base = Servicio::suyas($this->proveedor($request));
        $resumen = ['por_responder' => Servicio::porResponder(clone $base)->count(), 'todas' => (clone $base)->count()];
        $pagina = $base->when(($filtros['vista'] ?? null) === 'por_responder', fn ($q) => Servicio::porResponder($q))
            ->with(['proyecto', 'contrato', 'ordenes.tipoOrden'])->orderByDesc('correo_enviado_en')->orderByDesc('id')->paginate((int) ($filtros['por_pagina'] ?? 20));

        return response()->json([
            'data' => collect($pagina->items())->map(fn (ValorizacionProveedor $v) => Servicio::fila($v))->values(),
            'total' => $pagina->total(),
            'resumen' => $resumen,
        ]);
    }

    public function show(Request $request, int $valorizacion)
    {
        return response()->json(Servicio::detalle(Servicio::buscar($this->proveedor($request), $valorizacion)));
    }

    public function pdf(Request $request, int $valorizacion, ValorizacionProveedorDocumento $documento)
    {
        return $documento->pdf(Servicio::buscar($this->proveedor($request), $valorizacion));
    }

    public function responder(Request $request, int $valorizacion)
    {
        return response()->json(Servicio::fila(Servicio::responder($this->proveedor($request), $valorizacion, $request->input('respuesta'), $request->input('comentario'))));
    }

    private function proveedor(Request $request): Proveedor
    {
        $p = $request->user();
        abort_unless($p instanceof Proveedor, 403);

        return $p;
    }
}
