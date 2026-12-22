<?php

namespace App\Http\Controllers;

use App\Models\CuentaTrabajador;
use App\Models\EnlaceTrabajador;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Página pública del link del trabajador (sin usuario): con el token, el
 * trabajador ve a qué empresa y proyecto se registra, escribe su DNI, sus
 * nombres, su celular y crea su clave. Queda «pendiente» hasta que Recursos
 * Humanos lo apruebe. Link inexistente o desactivado: 404.
 */
class RegistroTrabajadorController extends Controller
{
    public function ver(string $token)
    {
        $e = $this->enlace($token);

        return response()->json(['data' => [
            'empresa' => ['razon_social' => $e->empresa->razon_social, 'logo_url' => $e->empresa->logo_url],
            'proyecto' => $e->proyecto?->nombre,
        ]]);
    }

    public function registrar(Request $request, string $token)
    {
        $e = $this->enlace($token);
        try {
            $cuenta = CuentaTrabajador::registrar($e, $request->only(['numero_documento', 'apellido_paterno', 'apellido_materno', 'nombres', 'celular', 'correo', 'password', 'password_confirmation']));
        } catch (QueryException $ex) {
            // Dos registros del mismo DNI al mismo tiempo.
            if (str_contains($ex->getMessage(), 'cuentas_trabajador_empresa_id_numero_documento_unique')) {
                throw ValidationException::withMessages(['numero_documento' => ['Ya te registraste con este DNI: espera que Recursos Humanos revise tu registro.']]);
            }
            throw $ex;
        }

        return response()->json([
            'message' => 'Registro enviado. Recursos Humanos revisará tus datos.',
            'data' => [
                'numero_documento' => $cuenta->numero_documento,
                'nombre' => $cuenta->nombreCompleto(),
                'empresa' => $e->empresa->razon_social,
                'proyecto' => $e->proyecto?->nombre,
            ],
        ], 201);
    }

    private function enlace(string $token): EnlaceTrabajador
    {
        $e = EnlaceTrabajador::usable($token);
        abort_if($e === null, 404, 'Este link no existe o ya no está activo. Pide uno nuevo a Recursos Humanos.');

        return $e;
    }
}
