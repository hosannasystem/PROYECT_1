<?php

namespace App\Http\Controllers;

use App\Models\CuentaEmpleado;
use App\Models\PedidoAlimentacion;
use App\Models\User;
use App\Services\ConformidadComidas;
use App\Services\PedidoAlimentacionPdf;
use App\Services\PedidosAlimentacion;
use App\Services\RolComidas;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** «Pedidos de alimentación»: la misma pantalla para empleados y gerente; PedidosAlimentacion dice quién pide y quién solo ve. */
class PedidosAlimentacionController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $u = $this->quien($request);
        $d = $request->validate(['buscar' => ['nullable', 'string', 'max:100'], 'proyecto_id' => ['nullable', 'integer'], 'desde' => ['nullable', 'date_format:Y-m-d'], 'hasta' => ['nullable', 'date_format:Y-m-d'],
            'rol' => ['nullable', 'in:por_llenar,enviado,aprobado,observado'], 'sin_conformidad' => ['nullable', 'boolean'], 'anulados' => ['nullable', 'boolean'], 'pagina' => ['nullable', 'integer', 'min:1']]);

        return response()->json(PedidosAlimentacion::lista($u, ['buscar' => trim($d['buscar'] ?? '') ?: null, 'proyecto_id' => isset($d['proyecto_id']) ? (int) $d['proyecto_id'] : null,
            'desde' => $d['desde'] ?? null, 'hasta' => $d['hasta'] ?? null, 'rol' => $d['rol'] ?? null, 'sin_conformidad' => (bool) ($d['sin_conformidad'] ?? false), 'anulados' => (bool) ($d['anulados'] ?? false)], (int) ($d['pagina'] ?? 1)));
    }

    /** Los roles de alimentación que esperan al gerente (el número de su menú). */
    public function pendientes(Request $request): JsonResponse
    {
        return response()->json(['total' => RolComidas::pendientes($this->quien($request))]);
    }

    public function opciones(Request $request): JsonResponse
    {
        return response()->json(PedidosAlimentacion::opciones($this->empleado($request)));
    }

    public function store(Request $request): JsonResponse
    {
        $p = PedidosAlimentacion::guardar($this->empleado($request), null, $this->datos($request));

        return response()->json(['id' => $p->id, 'numero' => $p->numero, 'message' => "Listo: se hizo el pedido {$p->numero}."], 201);
    }

    public function update(Request $request, int $pedido): JsonResponse
    {
        $p = PedidosAlimentacion::guardar($this->empleado($request), $pedido, $this->datos($request));

        return response()->json(['id' => $p->id, 'numero' => $p->numero, 'message' => "Se guardó el pedido {$p->numero}."]);
    }

    public function anular(Request $request, int $pedido): JsonResponse
    {
        $d = $request->validate(['motivo' => ['required', 'string', 'min:3', 'max:300']], ['motivo.*' => 'Escribe por qué se anula (de 3 a 300 letras).']);
        PedidosAlimentacion::anular($this->empleado($request), $pedido, mb_strtoupper(trim($d['motivo'])));

        return response()->json(['message' => 'El pedido quedó anulado.']);
    }

    /** Cuántos platos llegaron conformes, comida por comida: el responsable de alimentación de la obra. */
    public function conformidad(Request $request, int $pedido): JsonResponse
    {
        $d = $request->validate(['filas' => ['required', 'array', 'max:'.PedidosAlimentacion::MAX_DIAS * count(PedidoAlimentacion::COMIDAS)], 'filas.*.fecha' => ['required', 'date_format:Y-m-d'], 'filas.*.comida' => ['required', 'in:'.implode(',', array_keys(PedidoAlimentacion::COMIDAS))],
            'filas.*.cantidad' => ['required', 'integer'], 'filas.*.conforme' => ['present', 'nullable', 'integer', 'min:0', 'max:999'], 'filas.*.comentario' => ['nullable', 'string', 'max:200'], 'filas.*.valorizar' => ['required', 'boolean']],
            ['filas.*.conforme.*' => 'Los platos conformes van en números enteros.', 'filas.*.comentario.max' => 'El comentario va hasta 200 letras.', 'filas.*' => 'Hay una comida mal escrita.']);
        ConformidadComidas::guardar($this->empleado($request), $pedido, array_map(fn ($f) => ['fecha' => $f['fecha'], 'comida' => $f['comida'], 'cantidad' => (int) $f['cantidad'], 'conforme' => $f['conforme'] === null ? null : (int) $f['conforme'],
            'comentario' => ($t = trim($f['comentario'] ?? '')) === '' ? null : mb_strtoupper($t), 'valorizar' => (bool) $f['valorizar']], $d['filas']));

        return response()->json(['message' => 'Conformidad guardada.']);
    }

    /** El rol de comidas que envió el proveedor: lo aprueba o lo observa quien eligió el gerente para esa obra. */
    public function aprobarRol(Request $request, int $pedido): JsonResponse
    {
        return $this->decidirRol($request, $pedido, null);
    }

    public function observarRol(Request $request, int $pedido): JsonResponse
    {
        $d = $request->validate(['motivo' => ['required', 'string', 'min:3', 'max:300']], ['motivo.*' => 'Escribe qué debe corregir (de 3 a 300 letras).']);

        return $this->decidirRol($request, $pedido, mb_strtoupper(trim($d['motivo'])));
    }

    private function decidirRol(Request $request, int $pedido, ?string $motivo): JsonResponse
    {
        RolComidas::decidir($this->quien($request), $pedido, $request->validate(['enviado_en' => ['required', 'date']])['enviado_en'], $motivo);

        return response()->json(['message' => $motivo === null ? 'Rol aprobado.' : 'Rol observado: el proveedor lo corregirá.']);
    }

    public function pdf(Request $request, int $pedido): Response
    {
        $p = PedidosAlimentacion::uno($this->quien($request), $pedido);

        return response(PedidoAlimentacionPdf::generar($p), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => "inline; filename=\"pedido-alimentacion-{$p->numero}.pdf\""]);
    }

    private function datos(Request $request): array
    {
        $comidas = array_keys(PedidoAlimentacion::COMIDAS);
        $d = $request->validate([
            'proyecto_id' => ['nullable', 'integer'], 'proveedor_id' => ['required', 'integer'], 'fase_proyecto_id' => ['required', 'integer'], 'requerimiento_id' => ['nullable', 'integer'],
            'desde' => ['required', 'date_format:Y-m-d'], 'hasta' => ['required', 'date_format:Y-m-d', 'after_or_equal:desde'],
            'dias' => ['required', 'array', 'max:'.PedidosAlimentacion::MAX_DIAS], 'dias.*.fecha' => ['required', 'date_format:Y-m-d', 'distinct'],
        ] + array_fill_keys(array_map(fn ($c) => "dias.*.$c", $comidas), ['nullable', 'integer', 'min:0', 'max:999'])
          + array_fill_keys(array_map(fn ($c) => "obs_$c", $comidas), ['nullable', 'string', 'max:300']), [
              'proveedor_id.*' => 'Elige el proveedor.', 'fase_proyecto_id.*' => 'Elige la fase.', 'desde.*' => 'Elige desde qué día.', 'hasta.after_or_equal' => 'El último día no puede ser antes que el primero.', 'hasta.*' => 'Elige hasta qué día.',
              'dias.required' => 'Escribe cuántos platos pides.', 'dias.max' => 'Un pedido va hasta '.PedidosAlimentacion::MAX_DIAS.' días.', 'dias.*.fecha.*' => 'Hay un día repetido o mal escrito.',
              'dias.*.*.*' => 'Los platos van en números enteros, hasta 999.', 'obs_*.max' => 'La observación va hasta 300 letras.',
          ]);
        $d['requerimiento_id'] = isset($d['requerimiento_id']) ? (int) $d['requerimiento_id'] : null;
        foreach ($comidas as $c) {
            $d["obs_$c"] = ($t = trim($d["obs_$c"] ?? '')) === '' ? null : mb_strtoupper($t);
        }

        return $d;
    }

    private function quien(Request $request): User|CuentaEmpleado
    {
        $u = $request->user();
        abort_unless($u instanceof User ? $u->empresa_id !== null : $u instanceof CuentaEmpleado && PedidosAlimentacion::veAlgo($u), 403);

        return $u;
    }

    private function empleado(Request $request): CuentaEmpleado
    {
        $u = $request->user();
        abort_unless($u instanceof CuentaEmpleado && PedidosAlimentacion::lugares($u)->isNotEmpty(), 403, 'Solo el responsable de alimentación, que designa el gerente, hace pedidos.');

        return $u;
    }
}
