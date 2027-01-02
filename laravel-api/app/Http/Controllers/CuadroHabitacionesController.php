<?php

namespace App\Http\Controllers;

use App\Models\PedidoHospedaje;
use App\Services\CuadroHabitaciones;
use App\Services\PedidoHospedajePdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** «Pedidos de hospedaje» en el portal del proveedor: escribe el número de cada habitación y quién duerme en ella. */
class CuadroHabitacionesController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $d = $request->validate(['vista' => ['nullable', 'in:por_llenar,todos'], 'pagina' => ['nullable', 'integer', 'min:1']]);

        return response()->json(CuadroHabitaciones::delProveedor($request->user(), ($d['vista'] ?? null) === 'por_llenar', (int) ($d['pagina'] ?? 1)));
    }

    public function periodo(Request $request): JsonResponse
    {
        $d = $request->validate(['desde' => ['required', 'date_format:Y-m-d'], 'hasta' => ['required', 'date_format:Y-m-d', 'after_or_equal:desde']]);
        abort_if(strtotime($d['hasta']) - strtotime($d['desde']) > 31 * 86400, 422, 'Elige hasta un mes.');

        return response()->json(['data' => CuadroHabitaciones::periodo($request->user(), $d['desde'], $d['hasta'])]);
    }

    public function guardar(Request $request, int $pedido): JsonResponse
    {
        $d = $request->validate(['huella' => ['required', 'string', 'size:32'], 'cuartos' => ['present', 'array', 'max:3000'], 'cuartos.*.tipo' => ['required', 'in:'.implode(',', array_keys(PedidoHospedaje::TIPOS))],
            'cuartos.*.numero' => ['required', 'string', 'max:10', 'regex:/^[\pL\pN][\pL\pN .\-]*$/u'], 'cuartos.*.personas' => ['present', 'array'], 'cuartos.*.personas.*' => ['string', 'max:20']],
            ['cuartos.*.numero.*' => 'El número de habitación va hasta 10 letras o números. Ejemplo: 101.', 'cuartos.*' => 'Hay una habitación mal escrita.']);
        $p = CuadroHabitaciones::guardar($request->user(), $pedido, $d['huella'], array_map(fn ($c) => ['tipo' => $c['tipo'], 'numero' => mb_strtoupper(trim(preg_replace('/\s+/u', ' ', $c['numero']))), 'personas' => array_values($c['personas'])], $d['cuartos']));

        return response()->json(['message' => match (CuadroHabitaciones::datos($p)['estado']) {
            'completo' => 'Cuadro guardado: está completo.',
            default => 'Se guardó. Todavía faltan habitaciones o personas por ubicar.',
        }]);
    }

    public function pdf(Request $request, int $pedido): Response
    {
        $p = CuadroHabitaciones::unoDelProveedor($request->user(), $pedido);

        return response(PedidoHospedajePdf::generar($p), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => "inline; filename=\"pedido-hospedaje-{$p->numero}.pdf\""]);
    }
}
