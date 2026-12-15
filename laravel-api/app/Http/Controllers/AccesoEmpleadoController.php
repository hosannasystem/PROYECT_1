<?php

namespace App\Http\Controllers;

use App\Models\CuentaEmpleado;
use App\Models\Empleado;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Acceso de los empleados al sistema (permiso empleados.administrar):
 * dar acceso, restablecer la clave y quitar el acceso. Cada empresa solo
 * toca a sus empleados. Todo vale para la PERSONA (su cuenta): se da una
 * vez y alcanza a todos sus registros con el mismo correo; quitarlo lo
 * quita en todos.
 *
 * La clave temporal viaja una sola vez, en la respuesta: no se puede
 * volver a consultar (si se pierde, se restablece).
 */
class AccesoEmpleadoController extends Controller
{
    public function dar(Request $request, Empleado $empleado)
    {
        $this->verificarPropio($request, $empleado);

        $motivo = match (true) {
            $empleado->user_id !== null => 'El gerente entra con su propio usuario de la empresa.',
            ! $empleado->activo => 'Solo un empleado activo puede tener acceso al sistema.',
            empty($empleado->email) => 'Registra primero el correo del empleado (y guarda): con él entrará al sistema.',
            $empleado->cuenta_empleado_id !== null => 'Este empleado ya tiene acceso al sistema.',
            default => null,
        };
        if ($motivo) {
            throw ValidationException::withMessages(['acceso' => [$motivo]]);
        }

        try {
            [$cuenta, $clave] = CuentaEmpleado::darAccesoA($empleado);
        } catch (DomainException $e) {
            throw ValidationException::withMessages(['acceso' => [$e->getMessage()]]);
        }

        return response()->json([
            'data' => $this->conCuenta($empleado),
            // null = ya tenía cuenta (trabaja en otro lugar): usa su misma clave.
            'acceso' => $clave === null ? null : $this->datosDeAcceso($empleado, $cuenta, $clave),
            // Dónde puede entrar ahora (este lugar y sus otros registros).
            'lugares' => $cuenta->lugaresEnTexto(),
        ]);
    }

    public function restablecer(Request $request, Empleado $empleado)
    {
        $this->verificarPropio($request, $empleado);
        $cuenta = $this->cuentaDe($empleado);

        $clave = $cuenta->restablecerClave();

        return response()->json([
            'data' => $this->conCuenta($empleado),
            'acceso' => $this->datosDeAcceso($empleado, $cuenta, $clave),
        ]);
    }

    public function quitar(Request $request, Empleado $empleado)
    {
        $this->verificarPropio($request, $empleado);
        $lugares = $this->cuentaDe($empleado)->lugaresEnTexto();

        CuentaEmpleado::quitarAccesoA($empleado);

        return response()->json(['data' => $this->conCuenta($empleado), 'lugares' => $lugares]);
    }

    /** Un empleado de otra empresa se trata como inexistente. */
    private function verificarPropio(Request $request, Empleado $empleado): void
    {
        $empresaId = $request->user()->empresa_id;
        abort_unless($empresaId !== null && $empleado->empresa_id === $empresaId, 404);
    }

    private function cuentaDe(Empleado $empleado): CuentaEmpleado
    {
        $cuenta = $empleado->cuenta;
        if (! $cuenta) {
            throw ValidationException::withMessages(['acceso' => ['Este empleado no tiene acceso al sistema.']]);
        }

        return $cuenta;
    }

    private function conCuenta(Empleado $empleado): Empleado
    {
        return $empleado->fresh(['area:id,nombre,tipo,activo,del_sistema', 'cuenta:id,email,debe_cambiar_password']);
    }

    private function datosDeAcceso(Empleado $empleado, CuentaEmpleado $cuenta, string $clave): array
    {
        return [
            'nombre' => $empleado->nombre_completo,
            'correo' => $cuenta->email,
            'password_temporal' => $clave,
        ];
    }
}
