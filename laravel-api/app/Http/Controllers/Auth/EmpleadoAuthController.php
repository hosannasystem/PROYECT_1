<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Empleado;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class EmpleadoAuthController extends Controller
{
    public function login(Request $request)
    {
        // El ingreso de empleados se activa cuando se definan los módulos
        // de cada área (decisión del negocio, dic 2026). Hasta entonces
        // ningún empleado puede entrar: tampoco tienen contraseña aún.
        // Además el DNI ya no es único en todo el sistema (una persona
        // puede estar en varios proyectos): el ingreso se rediseñará.
        throw ValidationException::withMessages([
            'usuario' => ['El ingreso de empleados estará disponible próximamente.'],
        ]);

        $data = $request->validate([
            'usuario' => ['required', 'string'],
            'password' => ['required', 'string'],
        ]);

        // El empleado entra con su correo o con su DNI — muchos no tienen
        // correo cargado todavía (ver importación desde el sistema legado).
        $empleado = Empleado::where('email', $data['usuario'])
            ->orWhere('dni', $data['usuario'])
            ->first();

        if (! $empleado || ! Hash::check($data['password'], $empleado->password)) {
            throw ValidationException::withMessages([
                'usuario' => ['Las credenciales no coinciden con nuestros registros.'],
            ]);
        }

        if (! $empleado->activo) {
            throw ValidationException::withMessages([
                'usuario' => ['Esta cuenta está desactivada. Contacta a Recursos Humanos.'],
            ]);
        }

        $token = $empleado->createToken('empleado')->plainTextToken;

        return response()->json([
            'data' => [
                'token' => $token,
                'empleado' => $empleado,
            ],
        ]);
    }

    public function empleado(Request $request)
    {
        return response()->json(['data' => $request->user()]);
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['data' => null]);
    }
}
