<?php

namespace App\Http\Controllers;

use App\Models\CuentaEmpleado;
use App\Models\PedidoAlimentacion;
use App\Models\User;
use App\Models\ValorizacionAlimentacion;
use App\Services\PreciosAlimentacion;
use App\Services\ValorizacionAlimentacionDocumento;
use App\Services\ValorizacionesAlimentacion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** «Valorización de alimentación» (empleados y gerente) y los precios de cada plato. */
class ValorizacionAlimentacionController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $u = $this->quien($request);
        $d = $request->validate(['proyecto_id' => ['nullable', 'integer'], 'estado' => ['nullable', 'in:'.implode(',', array_keys(ValorizacionAlimentacion::ESTADOS))], 'pagina' => ['nullable', 'integer', 'min:1']]);

        return response()->json(ValorizacionesAlimentacion::lista($u, ['proyecto_id' => isset($d['proyecto_id']) ? (int) $d['proyecto_id'] : null, 'estado' => $d['estado'] ?? null], (int) ($d['pagina'] ?? 1)));
    }

    public function pendientes(Request $request): JsonResponse
    {
        return response()->json(['total' => ValorizacionesAlimentacion::pendientes($this->quien($request))]);
    }

    public function show(Request $request, int $valorizacion): JsonResponse
    {
        return response()->json(array_diff_key(ValorizacionesAlimentacion::detalle($this->quien($request), $valorizacion), ['ids' => 1]));
    }

    public function calcular(Request $request): JsonResponse
    {
        return response()->json(ValorizacionesAlimentacion::previa($this->quien($request), $this->eleccion($request)));
    }

    public function enviar(Request $request): JsonResponse
    {
        $v = ValorizacionesAlimentacion::enviar($this->quien($request), $this->eleccion($request) + $this->total($request));

        return response()->json(['id' => $v->id, 'message' => "Valorización {$v->numero_texto} enviada para aprobación."], 201);
    }

    public function accion(Request $request, int $valorizacion, string $accion): JsonResponse
    {
        $u = $this->quien($request);
        $version = (int) $request->validate(['version' => ['required', 'integer']])['version'];
        $motivo = in_array($accion, ['devolver', 'anular'], true) ? mb_strtoupper(trim($request->validate(['motivo' => ['required', 'string', 'min:3', 'max:300']], ['motivo.*' => 'Escribe el motivo (de 3 a 300 letras).'])['motivo'])) : '';
        match ($accion) {
            'reenviar' => ValorizacionesAlimentacion::reenviar($u, $valorizacion, $version, $this->total($request)['total']),
            'aprobar' => ValorizacionesAlimentacion::aprobar($u, $valorizacion, $version),
            'devolver' => ValorizacionesAlimentacion::devolver($u, $valorizacion, $version, $motivo),
            'anular' => ValorizacionesAlimentacion::anular($u, $valorizacion, $version, $motivo),
        };

        return response()->json(['message' => ['reenviar' => 'Enviada otra vez para aprobación.', 'aprobar' => 'Aprobada: el proveedor ya la ve en su portal.', 'devolver' => 'Devuelta a quien la elabora.', 'anular' => 'La valorización quedó anulada.'][$accion]]);
    }

    public function documento(Request $request, int $valorizacion, string $formato): Response
    {
        $v = ValorizacionesAlimentacion::uno($this->quien($request), $valorizacion);

        return $formato === 'pdf' ? ValorizacionAlimentacionDocumento::pdf($v) : ValorizacionAlimentacionDocumento::excel($v);
    }

    // ── Precios ──

    public function precios(Request $request): JsonResponse
    {
        return response()->json(PreciosAlimentacion::lista($this->quien($request)));
    }

    public function guardarPrecio(Request $request, ?int $precio = null): JsonResponse
    {
        $u = $this->quien($request);
        $comidas = array_keys(PedidoAlimentacion::COMIDAS);
        $d = $request->validate(['proyecto_id' => [$precio ? 'nullable' : 'required', 'integer'], 'proveedor_id' => [$precio ? 'nullable' : 'required', 'integer'], 'desde' => ['required', 'date_format:Y-m-d'], 'incluye_igv' => ['required', 'boolean'], 'igv_pct' => ['required', 'numeric', 'min:0', 'max:100', 'decimal:0,2']]
            + array_fill_keys($comidas, ['present', 'nullable', 'numeric', 'gt:0', 'max:99999', 'decimal:0,2']), ['proyecto_id.*' => 'Elige la obra.', 'proveedor_id.*' => 'Elige el proveedor.', 'desde.*' => 'Elige desde qué día vale.', 'incluye_igv.*' => 'Elige si incluye IGV.', 'igv_pct.*' => 'El IGV va de 0 a 100.']
            + array_fill_keys(array_map(fn ($c) => "$c.*", $comidas), 'El precio debe ser mayor que cero, con 2 decimales como máximo.'));
        foreach ($comidas as $c) {
            $d[$c] = $d[$c] === null ? null : (string) $d[$c];
        }
        PreciosAlimentacion::guardar($u, $precio, ['incluye_igv' => (bool) $d['incluye_igv']] + $d);

        return response()->json(['message' => 'Precios guardados.']);
    }

    public function quitarPrecio(Request $request, int $precio): JsonResponse
    {
        PreciosAlimentacion::quitar($this->quien($request), $precio);

        return response()->json(['message' => 'Precios borrados.']);
    }

    private function eleccion(Request $request): array
    {
        return $request->validate(['proyecto_id' => ['required', 'integer'], 'proveedor_id' => ['required', 'integer'], 'mes' => ['required', 'date_format:Y-m']], ['mes.*' => 'Elige el mes.', '*.*' => 'Elige la obra y el proveedor.']);
    }

    private function total(Request $request): array
    {
        return ['total' => (string) $request->validate(['total' => ['required', 'numeric', 'decimal:0,2']])['total']];
    }

    private function quien(Request $request): User|CuentaEmpleado
    {
        $u = $request->user();
        abort_unless(($u instanceof User || $u instanceof CuentaEmpleado) && ValorizacionesAlimentacion::ve($u), 403);

        return $u;
    }
}
