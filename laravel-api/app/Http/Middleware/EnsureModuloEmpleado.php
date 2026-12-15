<?php

namespace App\Http\Middleware;

use App\Models\Area;
use App\Models\CuentaEmpleado;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * `modulo:logistica` — deja pasar al empleado solo si alguno de sus
 * lugares de trabajo ACTIVOS tiene un área con ese módulo marcado (el
 * gerente los marca en «Áreas»). Va después de `actor:empleado`.
 */
class EnsureModuloEmpleado
{
    public function handle(Request $request, Closure $next, string $modulo): Response
    {
        $cuenta = $request->user();

        if (! $cuenta instanceof CuentaEmpleado || ! $cuenta->usaModulo($modulo)) {
            $nombre = Area::MODULOS[$modulo] ?? $modulo;
            abort(403, "Tu área no tiene el módulo {$nombre}.");
        }

        return $next($request);
    }
}
