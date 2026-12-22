<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Límites por minuto de las rutas públicas de proveedores. Cada una
        // lleva su propio contador por IP: con «throttle:10,1» todas
        // compartían uno solo, y abrir el formulario, enviarlo y entrar
        // sumaban juntos.
        RateLimiter::for('ver-registro-proveedor', fn (Request $request) => Limit::perMinute(60)->by('ver-registro|'.$request->ip()));
        RateLimiter::for('registro-proveedor', fn (Request $request) => Limit::perMinute(10)->by('registro|'.$request->ip()));
        RateLimiter::for('ver-registro-trabajador', fn (Request $request) => Limit::perMinute(60)->by('ver-registro-trab|'.$request->ip()));
        RateLimiter::for('registro-trabajador', fn (Request $request) => Limit::perMinute(10)->by('registro-trab|'.$request->ip()));
        RateLimiter::for('login-proveedor', fn (Request $request) => Limit::perMinute(10)->by('login|'.$request->ip()));
        // Trabajadores: muchos entran desde el mismo wifi de la obra; por eso
        // 10 intentos por DNI y 60 por IP.
        RateLimiter::for('login-trabajador', fn (Request $request) => [
            Limit::perMinute(10)->by('login-trab|'.$request->ip().'|'.preg_replace('/\D/', '', (string) $request->input('dni'))),
            Limit::perMinute(60)->by('login-trab-ip|'.$request->ip()),
        ]);
    }
}
