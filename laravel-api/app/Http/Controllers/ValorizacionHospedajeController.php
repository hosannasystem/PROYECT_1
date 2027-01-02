<?php

namespace App\Http\Controllers;

use App\Models\CuentaEmpleado;
use App\Models\User;
use App\Models\ValorizacionHospedaje;
use App\Services\ValorizacionesHospedaje;
use App\Services\ValorizacionHospedajeDocumento;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** «Valorización de hospedaje» (empleados y gerente). */
class ValorizacionHospedajeController extends Controller
{
    private const PERIODO = ['desde' => ['required', 'date_format:Y-m-d'], 'hasta' => ['required', 'date_format:Y-m-d', 'after_or_equal:desde']];

    private const TEXTOS = ['desde.*' => 'Elige desde qué noche.', 'hasta.after_or_equal' => 'La última noche no puede ser antes que la primera.', 'hasta.*' => 'Elige hasta qué noche.', '*.*' => 'Elige la obra y el hotel.'];

    public function index(Request $request): JsonResponse
    {
        $u = $this->quien($request);
        $d = $request->validate(['proyecto_id' => ['nullable', 'integer'], 'estado' => ['nullable', 'in:'.implode(',', array_keys(ValorizacionHospedaje::ESTADOS))], 'pagina' => ['nullable', 'integer', 'min:1']]);

        return response()->json(ValorizacionesHospedaje::lista($u, ['proyecto_id' => isset($d['proyecto_id']) ? (int) $d['proyecto_id'] : null, 'estado' => $d['estado'] ?? null], (int) ($d['pagina'] ?? 1)));
    }

    public function pendientes(Request $request): JsonResponse
    {
        return response()->json(['total' => ValorizacionesHospedaje::pendientes($this->quien($request))]);
    }

    public function show(Request $request, int $valorizacion): JsonResponse
    {
        return response()->json(ValorizacionesHospedaje::detalle($this->quien($request), $valorizacion));
    }

    public function calcular(Request $request): JsonResponse
    {
        return response()->json(ValorizacionesHospedaje::previa($this->quien($request), $this->eleccion($request)));
    }

    public function enviar(Request $request): JsonResponse
    {
        $v = ValorizacionesHospedaje::enviar($this->quien($request), $this->eleccion($request) + $this->total($request));

        return response()->json(['id' => $v->id, 'message' => "Valorización {$v->numero_texto} enviada para aprobación."], 201);
    }

    public function accion(Request $request, int $valorizacion, string $accion): JsonResponse
    {
        $u = $this->quien($request);
        $version = (int) $request->validate(['version' => ['required', 'integer']])['version'];
        $motivo = in_array($accion, ['devolver', 'anular'], true) ? mb_strtoupper(trim($request->validate(['motivo' => ['required', 'string', 'min:3', 'max:300']], ['motivo.*' => 'Escribe el motivo (de 3 a 300 letras).'])['motivo'])) : '';
        match ($accion) {
            'reenviar' => ValorizacionesHospedaje::reenviar($u, $valorizacion, $version, $request->validate(self::PERIODO, self::TEXTOS) + $this->total($request)),
            'aprobar' => ValorizacionesHospedaje::aprobar($u, $valorizacion, $version),
            'devolver' => ValorizacionesHospedaje::devolver($u, $valorizacion, $version, $motivo),
            'anular' => ValorizacionesHospedaje::anular($u, $valorizacion, $version, $motivo),
        };

        return response()->json(['message' => ['reenviar' => 'Enviada otra vez para aprobación.', 'aprobar' => 'Aprobada: el hotel ya la ve en su portal.', 'devolver' => 'Devuelta a quien la elabora.', 'anular' => 'La valorización quedó anulada.'][$accion]]);
    }

    public function documento(Request $request, int $valorizacion, string $formato): Response
    {
        return ValorizacionHospedajeDocumento::en($formato, ValorizacionesHospedaje::uno($this->quien($request), $valorizacion));
    }

    private function eleccion(Request $request): array
    {
        return $request->validate(['proyecto_id' => ['required', 'integer'], 'proveedor_id' => ['required', 'integer']] + self::PERIODO, self::TEXTOS);
    }

    private function total(Request $request): array
    {
        return ['total' => (string) $request->validate(['total' => ['required', 'numeric', 'decimal:0,2']])['total']];
    }

    private function quien(Request $request): User|CuentaEmpleado
    {
        $u = $request->user();
        abort_unless(($u instanceof User || $u instanceof CuentaEmpleado) && ValorizacionesHospedaje::ve($u), 403);

        return $u;
    }
}
