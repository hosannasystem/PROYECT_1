<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\CuentaEmpleado;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Ingreso de los empleados (actor «empleado»): correo + clave de su
 * CuentaEmpleado. Entra si la cuenta sigue unida a algún registro ACTIVO
 * y su empresa está activa. La primera vez debe cambiar la clave temporal
 * (el middleware EnsureActorType no le deja hacer otra cosa).
 */
class EmpleadoAuthController extends Controller
{
    public function login(Request $request)
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ], [], ['email' => 'correo', 'password' => 'contraseña']);

        $cuenta = CuentaEmpleado::where('email', mb_strtolower(trim($data['email'])))->first();

        if (! $cuenta || ! Hash::check($data['password'], $cuenta->password)) {
            throw ValidationException::withMessages([
                'email' => ['El correo o la contraseña no son correctos.'],
            ]);
        }

        if ($motivo = $cuenta->motivoBloqueo()) {
            throw ValidationException::withMessages(['email' => [$motivo]]);
        }

        $token = $cuenta->createToken('empleado')->plainTextToken;

        return response()->json([
            'data' => [
                'token' => $token,
                'empleado' => $cuenta->perfil(),
            ],
        ]);
    }

    public function empleado(Request $request)
    {
        return response()->json(['data' => $request->user()->perfil()]);
    }

    /** Cambiar la clave (obligatorio la primera vez: reemplaza la temporal). */
    public function cambiarPassword(Request $request)
    {
        $cuenta = $request->user();

        $data = $request->validate([
            'password_actual' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'confirmed', 'different:password_actual'],
        ], [
            'password.different' => 'La nueva contraseña debe ser distinta de la actual.',
        ], [
            'password_actual' => 'contraseña actual',
            'password' => 'nueva contraseña',
        ]);

        if (! Hash::check($data['password_actual'], $cuenta->password)) {
            throw ValidationException::withMessages([
                'password_actual' => ['La contraseña actual no es correcta.'],
            ]);
        }

        $cuenta->password = $data['password'];
        $cuenta->debe_cambiar_password = false;
        $cuenta->save();

        // Se cierran sus otras sesiones; la actual sigue.
        $cuenta->tokens()->where('id', '!=', $cuenta->currentAccessToken()->id)->delete();

        return response()->json(['data' => $cuenta->perfil()]);
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['data' => null]);
    }
}
