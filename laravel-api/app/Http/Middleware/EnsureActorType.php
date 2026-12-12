<?php

namespace App\Http\Middleware;

use App\Models\Empleado;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Evita que un token de un actor se use en rutas del otro actor — un
 * empleado autenticado no puede pegarle a rutas de staff ni viceversa,
 * aunque ambos pasen por `auth:sanctum` igual.
 */
class EnsureActorType
{
    private const MAPA = [
        'staff' => User::class,
        'empleado' => Empleado::class,
    ];

    public function handle(Request $request, Closure $next, string $tipo): Response
    {
        $esperado = self::MAPA[$tipo] ?? User::class;

        if (! $request->user() instanceof $esperado) {
            abort(403, 'No autorizado para este recurso.');
        }

        return $next($request);
    }
}
