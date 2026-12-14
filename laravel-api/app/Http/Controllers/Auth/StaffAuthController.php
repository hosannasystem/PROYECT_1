<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class StaffAuthController extends Controller
{
    public function login(Request $request)
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::where('email', $data['email'])->first();

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages([
                'email' => ['Las credenciales no coinciden con nuestros registros.'],
            ]);
        }

        if (! $user->activo) {
            throw ValidationException::withMessages([
                'email' => ['Esta cuenta está desactivada. Contacta a un administrador.'],
            ]);
        }

        if ($user->empresa_id !== null && ! $user->empresa?->activo) {
            throw ValidationException::withMessages([
                'email' => ["La empresa {$user->empresa?->razon_social} está desactivada. Comunícate con el administrador del sistema."],
            ]);
        }

        $token = $user->createToken('staff')->plainTextToken;

        return response()->json([
            'data' => [
                'token' => $token,
                'user' => $this->conRelaciones($user),
            ],
        ]);
    }

    public function user(Request $request)
    {
        return response()->json(['data' => $this->conRelaciones($request->user())]);
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['data' => null]);
    }

    public function actualizarPerfil(Request $request)
    {
        $user = $request->user();

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:100'],
            'password_actual' => ['required_with:password', 'string'],
            'password' => ['sometimes', 'string', 'min:8', 'confirmed', 'different:password_actual'],
        ], [
            'password.different' => 'La nueva contraseña debe ser distinta de la actual.',
        ], [
            'password_actual' => 'contraseña actual',
            'password' => 'nueva contraseña',
        ]);

        if (isset($data['password']) && ! Hash::check($data['password_actual'], $user->password)) {
            throw ValidationException::withMessages([
                'password_actual' => ['La contraseña actual no es correcta.'],
            ]);
        }

        if (isset($data['name'])) {
            $user->name = $data['name'];
        }

        if (isset($data['password'])) {
            $user->password = $data['password'];
            // Ya eligió su propia contraseña: deja de ser temporal.
            $user->debe_cambiar_password = false;
        }

        $user->save();

        return response()->json(['data' => $this->conRelaciones($user)]);
    }

    /** Datos del usuario que necesita la pantalla: roles, permisos y su empresa. */
    private function conRelaciones(User $user): User
    {
        return $user->load(['roles.permissions', 'empresa:id,razon_social,ruc,logo_path']);
    }
}
