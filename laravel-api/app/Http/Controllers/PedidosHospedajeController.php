<?php

namespace App\Http\Controllers;

use App\Models\CuentaEmpleado;
use App\Models\PedidoHospedaje;
use App\Models\User;
use App\Services\ConformidadHospedaje;
use App\Services\PedidoHospedajePdf;
use App\Services\PedidosHospedaje;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** «Pedidos de hospedaje»: la misma pantalla para empleados y gerente; PedidosHospedaje dice quién pide y quién solo ve. */
class PedidosHospedajeController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $u = $this->quien($request);
        $d = $request->validate(['buscar' => ['nullable', 'string', 'max:100'], 'proyecto_id' => ['nullable', 'integer'], 'desde' => ['nullable', 'date_format:Y-m-d'], 'hasta' => ['nullable', 'date_format:Y-m-d'],
            'sin_conformidad' => ['nullable', 'boolean'], 'anulados' => ['nullable', 'boolean'], 'pagina' => ['nullable', 'integer', 'min:1']]);

        return response()->json(PedidosHospedaje::lista($u, ['buscar' => trim($d['buscar'] ?? '') ?: null, 'proyecto_id' => isset($d['proyecto_id']) ? (int) $d['proyecto_id'] : null,
            'desde' => $d['desde'] ?? null, 'hasta' => $d['hasta'] ?? null, 'sin_conformidad' => (bool) ($d['sin_conformidad'] ?? false), 'anulados' => (bool) ($d['anulados'] ?? false)], (int) ($d['pagina'] ?? 1)));
    }

    public function opciones(Request $request): JsonResponse
    {
        return response()->json(PedidosHospedaje::opciones($this->empleado($request)));
    }

    public function store(Request $request): JsonResponse
    {
        $p = PedidosHospedaje::guardar($this->empleado($request), null, $this->datos($request));

        return response()->json(['id' => $p->id, 'numero' => $p->numero, 'message' => "Listo: se hizo el pedido {$p->numero}."], 201);
    }

    public function update(Request $request, int $pedido): JsonResponse
    {
        $p = PedidosHospedaje::guardar($this->empleado($request), $pedido, $this->datos($request));

        return response()->json(['id' => $p->id, 'numero' => $p->numero, 'message' => "Se guardó el pedido {$p->numero}."]);
    }

    public function anular(Request $request, int $pedido): JsonResponse
    {
        $d = $request->validate(['motivo' => ['required', 'string', 'min:3', 'max:300']], ['motivo.*' => 'Escribe por qué se anula (de 3 a 300 letras).']);
        PedidosHospedaje::anular($this->empleado($request), $pedido, mb_strtoupper(trim($d['motivo'])));

        return response()->json(['message' => 'El pedido quedó anulado.']);
    }

    /** Cuántas habitaciones estuvieron conformes, noche por noche: el responsable de hospedaje de la obra. */
    public function conformidad(Request $request, int $pedido): JsonResponse
    {
        $d = $request->validate(['filas' => ['required', 'array', 'max:'.PedidosHospedaje::MAX_NOCHES * count(PedidoHospedaje::TIPOS)], 'filas.*.fecha' => ['required', 'date_format:Y-m-d'], 'filas.*.tipo' => ['required', 'in:'.implode(',', array_keys(PedidoHospedaje::TIPOS))],
            'filas.*.cantidad' => ['required', 'integer'], 'filas.*.conforme' => ['present', 'nullable', 'integer', 'min:0', 'max:999'], 'filas.*.comentario' => ['nullable', 'string', 'max:200'], 'filas.*.valorizar' => ['required', 'boolean'],
            'filas.*.no_conformes' => ['nullable', 'array', 'max:999'], 'filas.*.no_conformes.*' => ['string', 'max:10', 'distinct']],
            ['filas.*.conforme.*' => 'Las habitaciones conformes van en números enteros.', 'filas.*.comentario.max' => 'El comentario va hasta 200 letras.', 'filas.*' => 'Hay una noche mal escrita.']);
        // Una sola vez cada noche y tipo.
        $filas = collect($d['filas'])->keyBy(fn ($f) => "{$f['fecha']}|{$f['tipo']}")->map(fn ($f) => ['fecha' => $f['fecha'], 'tipo' => $f['tipo'], 'cantidad' => (int) $f['cantidad'], 'conforme' => $f['conforme'] === null ? null : (int) $f['conforme'],
            'comentario' => ($t = trim($f['comentario'] ?? '')) === '' ? null : mb_strtoupper($t), 'valorizar' => (bool) $f['valorizar'], 'no_conformes' => collect($f['no_conformes'] ?? [])->unique()->sort('strnatcmp')->values()->all()])->values()->all();
        ConformidadHospedaje::guardar($this->empleado($request), $pedido, $filas);

        return response()->json(['message' => 'Conformidad guardada.']);
    }

    public function pdf(Request $request, int $pedido): Response
    {
        $p = PedidosHospedaje::uno($this->quien($request), $pedido);

        return response(PedidoHospedajePdf::generar($p), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => "inline; filename=\"pedido-hospedaje-{$p->numero}.pdf\""]);
    }

    private function datos(Request $request): array
    {
        $d = $request->validate([
            'proyecto_id' => ['nullable', 'integer'], 'proveedor_id' => ['required', 'integer'], 'fase_proyecto_id' => ['required', 'integer'], 'requerimiento_id' => ['nullable', 'integer'],
            'desde' => ['required', 'date_format:Y-m-d'], 'hasta' => ['required', 'date_format:Y-m-d', 'after_or_equal:desde'],
            'hora_salida' => ['nullable', 'date_format:H:i'], 'hora_entrada' => ['nullable', 'date_format:H:i'], 'condiciones' => ['nullable', 'string', 'max:500'],
            'habitaciones' => ['required', 'array', 'max:'.count(PedidoHospedaje::TIPOS)], 'habitaciones.*.tipo' => ['required', 'distinct', 'in:'.implode(',', array_keys(PedidoHospedaje::TIPOS))],
            'habitaciones.*.cantidad' => ['required', 'integer', 'min:0', 'max:999'], 'habitaciones.*.personas' => ['present', 'array'], 'habitaciones.*.personas.*' => ['string', 'regex:/^[te]\d{1,15}$/'],
        ], [
            'proveedor_id.*' => 'Elige el proveedor.', 'fase_proyecto_id.*' => 'Elige la fase.', 'desde.*' => 'Elige desde qué noche.', 'hasta.after_or_equal' => 'La última noche no puede ser antes que la primera.', 'hasta.*' => 'Elige hasta qué noche.',
            'hora_salida.*' => 'Escribe bien la hora de salida.', 'hora_entrada.*' => 'Escribe bien la hora de entrada.', 'condiciones.*' => 'Las condiciones van hasta 500 letras.',
            'habitaciones.*.cantidad.*' => 'Las habitaciones van en números enteros, hasta 999.', 'habitaciones.*.personas.*' => 'Elige a personal de la obra.', 'habitaciones.*.tipo.*' => 'Hay un tipo de habitación repetido o que no existe.', 'habitaciones.*' => 'Escribe cuántas habitaciones pides.',
        ]);
        $d['requerimiento_id'] = isset($d['requerimiento_id']) ? (int) $d['requerimiento_id'] : null;
        $d['hora_salida'] ??= null;
        $d['hora_entrada'] ??= null;
        $d['condiciones'] = ($t = trim($d['condiciones'] ?? '')) === '' ? null : mb_strtoupper($t);
        $d['habitaciones'] = array_map(fn ($h) => ['tipo' => $h['tipo'], 'cantidad' => (int) $h['cantidad'], 'personas' => array_values($h['personas'])], $d['habitaciones']);

        return $d;
    }

    private function quien(Request $request): User|CuentaEmpleado
    {
        $u = $request->user();
        abort_unless($u instanceof User ? $u->empresa_id !== null : $u instanceof CuentaEmpleado && PedidosHospedaje::veAlgo($u), 403);

        return $u;
    }

    private function empleado(Request $request): CuentaEmpleado
    {
        $u = $request->user();
        abort_unless($u instanceof CuentaEmpleado && PedidosHospedaje::lugares($u)->isNotEmpty(), 403, 'Solo el responsable de hospedaje, que designa el gerente, hace pedidos.');

        return $u;
    }
}
