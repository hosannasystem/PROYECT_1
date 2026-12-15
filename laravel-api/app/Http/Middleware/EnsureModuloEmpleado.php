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
 * gerente los marca en «Áreas»). Con varios, basta uno:
 * `modulo:logistica,contabilidad` = Logística O Contabilidad.
 * Va después de `actor:empleado`.
 */
class EnsureModuloEmpleado
{
    public function handle(Request $request, Closure $next, string ...$modulos): Response
    {
        $cuenta = $request->user();
        $puede = $cuenta instanceof CuentaEmpleado
            && collect($modulos)->contains(fn ($m) => $cuenta->usaModulo($m));

        if (! $puede) {
            $nombres = collect($modulos)->map(fn ($m) => Area::MODULOS[$m] ?? $m)->all();
            $lista = count($nombres) > 1
                ? implode(', ', array_slice($nombres, 0, -1)).' ni '.end($nombres)
                : $nombres[0];
            abort(403, "Tu área no tiene el módulo {$lista}.");
        }

        return $next($request);
    }
}
