<?php

namespace App\Http\Controllers;

use App\Models\PedidoAlimentacion;
use App\Services\PedidoAlimentacionPdf;
use App\Services\PedidosAlimentacion;
use App\Services\RolComidas;
use App\Services\ValorizacionAlimentacionDocumento;
use App\Services\ValorizacionesAlimentacion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** «Pedidos de alimentación» en el portal del proveedor: escribe el rol de cada pedido y responde sus valorizaciones. */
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

    // ── Sus valorizaciones de alimentación ──

    public function valorizaciones(Request $request): JsonResponse
    {
        return response()->json(ValorizacionesAlimentacion::delProveedor($request->user()));
    }

    public function responder(Request $request, int $valorizacion): JsonResponse
    {
        $d = $request->validate(['version' => ['required', 'integer'], 'respuesta' => ['required', 'in:aprobar,observar'], 'motivo' => ['nullable', 'required_if:respuesta,observar', 'string', 'min:3', 'max:300']], ['motivo.*' => 'Escribe qué observas (de 3 a 300 letras).']);
        $observa = $d['respuesta'] === 'observar';
        ValorizacionesAlimentacion::responder($request->user(), $valorizacion, (int) $d['version'], $observa ? mb_strtoupper(trim($d['motivo'])) : null);

        return response()->json(['message' => $observa ? 'Observada: la corregirán y te la enviarán otra vez.' : 'Aprobaste la valorización.']);
    }

    public function valorizacionPdf(Request $request, int $valorizacion): Response
    {
        return ValorizacionAlimentacionDocumento::pdf(ValorizacionesAlimentacion::unaDelProveedor($request->user(), $valorizacion));
    }
}
