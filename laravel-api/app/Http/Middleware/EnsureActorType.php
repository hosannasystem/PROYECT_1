<?php

namespace App\Http\Middleware;

use App\Models\CuentaEmpleado;
use App\Models\CuentaTrabajador;
use App\Models\Proveedor;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Evita que un token de un actor se use en rutas del otro actor — un
 * empleado autenticado no puede pegarle a rutas de staff ni viceversa,
 * aunque ambos pasen por `auth:sanctum` igual.
 *
 * Para proveedores revisa que sigan activos (y su empresa).
 * Para trabajadores: cuenta aprobada, clave temporal y mensajes de RRHH.
 * Para staff y empleados además revisa, en cada pedido:
 * - que su cuenta y su empresa sigan activas (si no, cierra la sesión);
 * - que no tenga una contraseña temporal pendiente de cambio (si la
 *   tiene, solo puede ver sus datos, cambiar la contraseña o salir).
 */
class EnsureActorType
{
    private const MAPA = [
        'staff' => User::class,
        'empleado' => CuentaEmpleado::class,
        'proveedor' => Proveedor::class,
        'trabajador' => CuentaTrabajador::class,
    ];

    /** Lo único que puede hacer alguien con contraseña temporal. */
    private const PERMITIDO_CON_PASSWORD_TEMPORAL = [
        'api/auth/staff/user',
        'api/auth/staff/logout',
        'api/auth/staff/perfil',
        'api/auth/empleado/empleado',
        'api/auth/empleado/logout',
        'api/auth/empleado/password',
    ];

    public function handle(Request $request, Closure $next, string $tipo): Response
    {
        $esperado = self::MAPA[$tipo] ?? User::class;
        $usuario = $request->user();

        if (! $usuario instanceof $esperado) {
            abort(403, 'No autorizado para este recurso.');
        }

        if ($usuario instanceof User) {
            if ($respuesta = $this->revisarStaff($request, $usuario)) {
                return $respuesta;
            }
        }

        if ($usuario instanceof CuentaEmpleado) {
            if ($respuesta = $this->revisarEmpleado($request, $usuario)) {
                return $respuesta;
            }
        }

        if ($usuario instanceof CuentaTrabajador) {
            if ($respuesta = $this->revisarTrabajador($request, $usuario)) {
                return $respuesta;
            }
        }

        if ($usuario instanceof Proveedor && ($motivo = $usuario->motivoBloqueo())) {
            // Pasado a inactivo o empresa desactivada: se cierra su sesión.
            $usuario->currentAccessToken()?->delete();

            return response()->json(['message' => $motivo, 'codigo' => 'cuenta_bloqueada'], 401);
        }

        return $next($request);
    }

    /**
     * Trabajador: cuenta no aprobada (RRHH la desactivó) o empresa
     * desactivada = se cierra su sesión. Con clave temporal solo puede
     * cambiarla; después, sin aceptar los mensajes de condiciones, solo
     * puede leerlos y aceptarlos.
     */
    private function revisarTrabajador(Request $request, CuentaTrabajador $cuenta): ?Response
    {
        if ($motivo = $cuenta->motivoBloqueo()) {
            $cuenta->currentAccessToken()?->delete();

            return response()->json(['message' => $motivo, 'codigo' => 'cuenta_bloqueada'], 401);
        }

        $basico = ['api/auth/trabajador/trabajador', 'api/auth/trabajador/logout', 'api/auth/trabajador/password'];

        if ($cuenta->debe_cambiar_password && ! $request->is($basico)) {
            return response()->json([
                'message' => 'Debes cambiar tu clave temporal antes de continuar.',
                'codigo' => 'debe_cambiar_password',
            ], 403);
        }

        if (! $request->is([...$basico, 'api/trabajador/mensajes', 'api/trabajador/mensajes/aceptar']) && $cuenta->debeAceptarMensajes()) {
            return response()->json([
                'message' => 'Primero lee y acepta los mensajes de Recursos Humanos.',
                'codigo' => 'debe_aceptar_mensajes',
            ], 403);
        }

        return null;
    }

    /** Empleado: sin lugares activos o empresa desactivada, se cierra su sesión. */
    private function revisarEmpleado(Request $request, CuentaEmpleado $cuenta): ?Response
    {
        if ($motivo = $cuenta->motivoBloqueo()) {
            $cuenta->currentAccessToken()?->delete();

            return response()->json(['message' => $motivo, 'codigo' => 'cuenta_bloqueada'], 401);
        }

        if ($cuenta->debe_cambiar_password && ! $request->is(self::PERMITIDO_CON_PASSWORD_TEMPORAL)) {
            return response()->json([
                'message' => 'Debes cambiar tu contraseña temporal antes de continuar.',
                'codigo' => 'debe_cambiar_password',
            ], 403);
        }

        return null;
    }

    private function revisarStaff(Request $request, User $usuario): ?Response
    {
        $motivo = match (true) {
            ! $usuario->activo => 'Tu cuenta está desactivada. Comunícate con el administrador.',
            $usuario->empresa_id !== null && ! $usuario->empresa?->activo => 'Tu empresa está desactivada. Comunícate con el administrador del sistema.',
            default => null,
        };

        if ($motivo) {
            $usuario->currentAccessToken()?->delete();

            return response()->json(['message' => $motivo, 'codigo' => 'cuenta_bloqueada'], 401);
        }

        if ($usuario->debe_cambiar_password && ! $request->is(self::PERMITIDO_CON_PASSWORD_TEMPORAL)) {
            return response()->json([
                'message' => 'Debes cambiar tu contraseña temporal antes de continuar.',
                'codigo' => 'debe_cambiar_password',
            ], 403);
        }

        return null;
    }
}
