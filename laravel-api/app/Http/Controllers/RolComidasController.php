<?php

namespace App\Http\Controllers;

use App\Models\PedidoAlimentacion;
use App\Services\PedidoAlimentacionPdf;
use App\Services\PedidosAlimentacion;
use App\Services\RolComidas;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** «Pedidos de alimentación» en el portal del proveedor: escribe el rol de comidas de cada pedido y lo envía. */
class RolComidasController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $d = $request->validate(['vista' => ['nullable', 'in:por_llenar,todos'], 'pagina' => ['nullable', 'integer', 'min:1']]);

        return response()->json(RolComidas::delProveedor($request->user(), ($d['vista'] ?? null) === 'por_llenar', (int) ($d['pagina'] ?? 1)));
    }

    public function guardar(Request $request, int $pedido): JsonResponse
    {
        $comidas = array_keys(PedidoAlimentacion::COMIDAS);
        $d = $request->validate(['enviar' => ['required', 'boolean'], 'platos' => ['required', 'array', 'max:'.PedidosAlimentacion::MAX_DIAS], 'platos.*.fecha' => ['required', 'date_format:Y-m-d', 'distinct']]
            + array_fill_keys(array_map(fn ($c) => "platos.*.$c", $comidas), ['nullable', 'string', 'max:150']), ['platos.*.*.max' => 'Cada comida va hasta 150 letras.', 'platos.*' => 'Escribe qué darás cada día.']);
        $platos = [];
        foreach ($d['platos'] as $x) {
            foreach ($comidas as $c) {
                $platos["{$x['fecha']}|$c"] = $x[$c] ?? null;
            }
        }
        RolComidas::escribir($request->user(), $pedido, $platos, (bool) $d['enviar']);

        return response()->json(['message' => $d['enviar'] ? 'Rol enviado. Aquí verás si lo aprueban o lo observan.' : 'Se guardó. Todavía no se envía.']);
    }

    public function pdf(Request $request, int $pedido): Response
    {
        $p = RolComidas::unoDelProveedor($request->user(), $pedido);

        return response(PedidoAlimentacionPdf::generar($p), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => "inline; filename=\"pedido-alimentacion-{$p->numero}.pdf\""]);
    }
}
