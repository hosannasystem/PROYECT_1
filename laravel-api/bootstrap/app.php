<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'actor' => \App\Http\Middleware\EnsureActorType::class,
            'modulo' => \App\Http\Middleware\EnsureModuloEmpleado::class,
            'permission' => \Spatie\Permission\Middleware\PermissionMiddleware::class,
            'role' => \Spatie\Permission\Middleware\RoleMiddleware::class,
        ]);

        // API-only: no existe una ruta 'login' con nombre (los endpoints
        // de login son POST anónimos). Sin esto, un token inválido/ausente
        // no da 401 limpio — el framework intenta route('login') y explota
        // con 500 "Route [login] not defined." antes de llegar al 401.
        $middleware->redirectGuestsTo(fn () => null);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*'),
        );

        // El mensaje por defecto de Laravel para 401 ("Unauthenticated.")
        // viene hardcodeado en el constructor de la excepción, no pasa por
        // los archivos de idioma — se traduce acá para que todo lo que
        // ve el usuario quede en español, sin tocar el vendor.
        $exceptions->render(function (\Illuminate\Auth\AuthenticationException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json(['message' => 'No autenticado.'], 401);
            }
        });

        // Igual con el 403 de spatie/laravel-permission ("User does not
        // have the right permissions."), que tampoco pasa por traducciones.
        $exceptions->render(function (\Spatie\Permission\Exceptions\UnauthorizedException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json(['message' => 'No tienes permiso para realizar esta acción.'], 403);
            }
        });
    })->create();
