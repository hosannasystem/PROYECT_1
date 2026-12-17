<?php

namespace App\Http\Controllers;

use App\Models\Empresa;
use App\Models\User;
use App\Services\CorreoEmpresa;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * «Correo de envío» del gerente (permiso correo_envio.administrar): la
 * cuenta Gmail de la empresa con la que el sistema les envía los
 * requerimientos a los proveedores. La contraseña de aplicación se guarda
 * cifrada y nunca se devuelve; para cambiarla se escribe otra.
 */
class CorreoEnvioController extends Controller
{
    public function show(Request $request)
    {
        return response()->json(['data' => $this->datos($this->empresa($request))]);
    }

    public function guardar(Request $request)
    {
        $empresa = $this->empresa($request);
        $request->merge([
            'correo' => mb_strtolower(trim((string) $request->input('correo'))),
            'nombre' => trim((string) $request->input('nombre')) ?: null,
            // Gmail la muestra en 4 grupos: «abcd efgh ijkl mnop».
            'clave' => preg_replace('/\s+/', '', (string) $request->input('clave')) ?: null,
        ]);
        $cambiaCorreo = $request->input('correo') !== $empresa->correo_envio;
        $data = $request->validate([
            'correo' => ['required', 'email', 'max:150'],
            'nombre' => ['nullable', 'string', 'max:100'],
            'clave' => [($cambiaCorreo || ! $empresa->tieneCorreoEnvio()) ? 'required' : 'nullable', 'regex:/^[A-Za-z]{16}$/'],
        ], [
            'correo.required' => 'Escribe el correo Gmail de la empresa.',
            'correo.email' => 'El correo no es válido.',
            'clave.required' => 'Escribe la contraseña de aplicación de esa cuenta.',
            'clave.regex' => 'La contraseña de aplicación de Gmail tiene 16 letras (sin contar espacios). No es la clave normal del correo.',
        ]);

        $empresa->forceFill([
            'correo_envio' => $data['correo'],
            'correo_envio_nombre' => $data['nombre'] ? mb_strtoupper($data['nombre']) : null,
        ]);
        if (! empty($data['clave'])) {
            $empresa->forceFill(['correo_envio_clave' => mb_strtolower($data['clave'])]);
        }
        if ($empresa->isDirty(['correo_envio', 'correo_envio_clave'])) {
            $empresa->forceFill(['correo_envio_probado_en' => null]); // hay que volver a probar
        }
        $empresa->save();

        return response()->json(['message' => 'Correo de envío guardado. Presiona «Probar envío» para confirmar que funciona.', 'data' => $this->datos($empresa)]);
    }

    /** Dejar de enviar correos (se borra la cuenta y la clave). */
    public function quitar(Request $request)
    {
        $empresa = $this->empresa($request);
        $empresa->forceFill(['correo_envio' => null, 'correo_envio_nombre' => null, 'correo_envio_clave' => null, 'correo_envio_probado_en' => null])->save();

        return response()->json(['message' => 'Se quitó el correo de envío: los requerimientos ya no saldrán por correo.', 'data' => $this->datos($empresa)]);
    }

    /** Envía un correo de prueba (a la misma cuenta o al que indique). */
    public function probar(Request $request, CorreoEmpresa $correo)
    {
        $empresa = $this->empresa($request);
        abort_unless($empresa->tieneCorreoEnvio(), 409, 'Primero guarda el correo y la contraseña de aplicación.');
        $data = $request->validate(['destino' => ['nullable', 'email', 'max:150']], ['destino.email' => 'El correo de destino no es válido.']);
        $destino = $data['destino'] ?? $empresa->correo_envio;

        $error = $correo->probar($empresa, $destino);
        if ($error !== null) {
            throw ValidationException::withMessages(['correo' => [$error]]);
        }
        $empresa->forceFill(['correo_envio_probado_en' => now()])->save();

        return response()->json(['message' => "Correo de prueba enviado a $destino. Revisa esa bandeja (y la de spam).", 'data' => $this->datos($empresa)]);
    }

    private function datos(Empresa $empresa): array
    {
        return [
            'correo' => $empresa->correo_envio,
            'nombre' => $empresa->correo_envio_nombre,
            'configurado' => $empresa->tieneCorreoEnvio(),
            'probado_en' => $empresa->correo_envio_probado_en,
            'razon_social' => $empresa->razon_social,
        ];
    }

    private function empresa(Request $request): Empresa
    {
        $u = $request->user();
        abort_unless($u instanceof User && $u->empresa_id, 403);

        return Empresa::findOrFail($u->empresa_id);
    }
}
