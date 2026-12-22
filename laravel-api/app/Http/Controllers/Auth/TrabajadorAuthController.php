<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\CuentaTrabajador;
use App\Models\RrhhConfiguracion;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Ingreso de los trabajadores (actor «trabajador»): DNI + clave.
 * Hay una cuenta por empresa: si el mismo DNI está en varias empresas y la
 * clave sirve en más de una, se le pide elegir la empresa (`empresa_id`).
 * Solo entra con la cuenta APROBADA (pendiente, rechazada o inactiva: se le
 * dice por qué). Antes de seguir:
 * 1. si RRHH le dio una clave temporal, crea la suya;
 * 2. acepta los mensajes de condiciones de RRHH (y otra vez si cambian).
 * Si se olvida la clave, Recursos Humanos le da una temporal.
 */
class TrabajadorAuthController extends Controller
{
    public function login(Request $request)
    {
        $data = $request->validate([
            'dni' => ['required', 'string', 'max:20'],
            'password' => ['required', 'string', 'max:100'],
            'empresa_id' => ['nullable', 'integer'],
        ], [], ['dni' => 'DNI', 'password' => 'clave']);

        $dni = preg_replace('/\D/', '', $data['dni']);
        $cuentas = CuentaTrabajador::with('empresa:id,razon_social,activo')
            ->where('numero_documento', $dni)
            ->when($data['empresa_id'] ?? null, fn ($q, $id) => $q->where('empresa_id', $id))
            ->orderBy('id')
            ->get()
            ->filter(fn (CuentaTrabajador $c) => Hash::check($data['password'], $c->password))
            ->values();

        if ($cuentas->isEmpty()) {
            throw ValidationException::withMessages(['dni' => ['El DNI o la clave no son correctos. Si olvidaste tu clave, pide una nueva a Recursos Humanos.']]);
        }

        // Mismo DNI y misma clave en varias empresas: que elija con cuál entra.
        if ($cuentas->count() > 1) {
            return response()->json(['data' => [
                'elegir_empresa' => $cuentas->map(fn (CuentaTrabajador $c) => [
                    'id' => $c->empresa_id,
                    'razon_social' => $c->empresa?->razon_social,
                ])->values(),
            ]]);
        }

        $cuenta = $cuentas->first();
        if ($motivo = $cuenta->motivoBloqueo()) {
            throw ValidationException::withMessages(['dni' => [$motivo]]);
        }
        $cuenta->ultimo_ingreso_en = now();
        $cuenta->save();

        return response()->json(['data' => [
            'token' => $cuenta->createToken('trabajador')->plainTextToken,
            'trabajador' => $cuenta->perfil(),
        ]]);
    }

    public function trabajador(Request $request)
    {
        return response()->json(['data' => $request->user()->perfil()]);
    }

    public function cambiarPassword(Request $request)
    {
        $cuenta = $request->user();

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

        if (! Hash::check($data['password_actual'], $cuenta->password)) {
            throw ValidationException::withMessages(['password_actual' => ['La clave actual no es correcta.']]);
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

    /** Los mensajes de condiciones de Recursos Humanos (para leer y aceptar). */
    public function mensajes(Request $request)
    {
        $cuenta = $request->user();

        return response()->json(['data' => [
            'mensajes' => collect(RrhhConfiguracion::mensajes($cuenta->empresa_id))->map(fn ($m) => ['numero' => $m['numero'], 'texto' => $m['texto']])->values(),
            'version' => RrhhConfiguracion::versionMensajes($cuenta->empresa_id),
            'debe_aceptar' => $cuenta->debeAceptarMensajes(),
            'aceptados_en' => $cuenta->mensajes_aceptados_en?->toIso8601String(),
        ]]);
    }

    /** «Acepto haber leído los mensajes»: `version` = la que se le mostró. */
    public function aceptarMensajes(Request $request)
    {
        $data = $request->validate(['version' => ['required', 'integer', 'min:1']]);
        $cuenta = $request->user();
        $cuenta->aceptarMensajes((int) $data['version']);

        return response()->json(['message' => 'Gracias: aceptaste los mensajes de Recursos Humanos.', 'data' => $cuenta->perfil()]);
    }
}
