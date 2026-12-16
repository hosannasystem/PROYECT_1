<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Proveedor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Ingreso de los proveedores (actor «proveedor»): RUC + clave.
 * Hay una cuenta por empresa: si el mismo RUC está en varias empresas y la
 * clave sirve en más de una, se le pide elegir la empresa (`empresa_id`).
 * Pendiente sí entra (ve y corrige sus datos); inactivo o empresa
 * desactivada, no.
 */
class ProveedorAuthController extends Controller
{
    public function login(Request $request)
    {
        $data = $request->validate([
            'ruc' => ['required', 'string', 'max:20'],
            'password' => ['required', 'string', 'max:100'],
            'empresa_id' => ['nullable', 'integer'],
        ], [], ['ruc' => 'RUC', 'password' => 'clave']);

        $ruc = preg_replace('/\s+/', '', $data['ruc']);
        $cuentas = Proveedor::with('empresa:id,razon_social,activo')
            ->where('ruc', $ruc)
            ->when($data['empresa_id'] ?? null, fn ($q, $id) => $q->where('empresa_id', $id))
            ->orderBy('id')
            ->get()
            ->filter(fn (Proveedor $p) => Hash::check($data['password'], $p->password))
            ->values();

        if ($cuentas->isEmpty()) {
            throw ValidationException::withMessages(['ruc' => ['El RUC o la clave no son correctos.']]);
        }

        // Mismo RUC y misma clave en varias empresas: que elija con cuál entra.
        if ($cuentas->count() > 1) {
            return response()->json(['data' => [
                'elegir_empresa' => $cuentas->map(fn (Proveedor $p) => [
                    'id' => $p->empresa_id,
                    'razon_social' => $p->empresa?->razon_social,
                ])->values(),
            ]]);
        }

        $proveedor = $cuentas->first();
        if ($motivo = $proveedor->motivoBloqueo()) {
            throw ValidationException::withMessages(['ruc' => [$motivo]]);
        }

        return response()->json(['data' => [
            'token' => $proveedor->createToken('proveedor')->plainTextToken,
            'proveedor' => $this->perfil($proveedor),
        ]]);
    }

    public function proveedor(Request $request)
    {
        return response()->json(['data' => $this->perfil($request->user())]);
    }

    public function cambiarPassword(Request $request)
    {
        $proveedor = $request->user();

        $data = $request->validate([
            'password_actual' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'max:100', 'confirmed', 'different:password_actual'],
        ], [
            'password.different' => 'La nueva clave debe ser distinta de la actual.',
            'password.confirmed' => 'Las dos claves nuevas no son iguales.',
        ], [
            'password_actual' => 'clave actual',
            'password' => 'nueva clave',
        ]);

        if (! Hash::check($data['password_actual'], $proveedor->password)) {
            throw ValidationException::withMessages(['password_actual' => ['La clave actual no es correcta.']]);
        }

        $proveedor->password = $data['password'];
        $proveedor->save();
        // Se cierran sus otras sesiones; la actual sigue.
        $proveedor->tokens()->where('id', '!=', $proveedor->currentAccessToken()->id)->delete();

        return response()->json(['data' => $this->perfil($proveedor)]);
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['data' => null]);
    }

    /** Lo que la pantalla necesita saber del proveedor que entró. */
    public static function perfil(Proveedor $p): array
    {
        $empresa = $p->empresa;

        return [
            'id' => $p->id,
            'ruc' => $p->ruc,
            'razon_social' => $p->razon_social,
            'estado' => $p->estado,
            'estado_texto' => Proveedor::ESTADOS[$p->estado] ?? $p->estado,
            'empresa' => $empresa ? [
                'razon_social' => $empresa->razon_social,
                'logo_url' => $empresa->logo_url,
            ] : null,
        ];
    }
}
