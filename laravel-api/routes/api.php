<?php

use App\Http\Controllers\Auth\EmpleadoAuthController;
use App\Http\Controllers\Auth\StaffAuthController;
use App\Http\Controllers\EmpleadoController;
use App\Http\Controllers\ImportController;
use App\Http\Controllers\PermissionController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

Route::get('/ping', fn () => response()->json(['data' => 'pong']));

Route::prefix('auth/staff')->group(function () {
    Route::post('/login', [StaffAuthController::class, 'login']);

    Route::middleware(['auth:sanctum', 'actor:staff'])->group(function () {
        Route::get('/user', [StaffAuthController::class, 'user']);
        Route::post('/logout', [StaffAuthController::class, 'logout']);
        Route::put('/perfil', [StaffAuthController::class, 'actualizarPerfil']);
    });
});

Route::prefix('auth/empleado')->group(function () {
    Route::post('/login', [EmpleadoAuthController::class, 'login']);

    Route::middleware(['auth:sanctum', 'actor:empleado'])->group(function () {
        Route::get('/empleado', [EmpleadoAuthController::class, 'empleado']);
        Route::post('/logout', [EmpleadoAuthController::class, 'logout']);
    });
});

// A partir de acá: el dominio real del sistema va bajo /empleado (actor
// "empleado", self-service) y /staff (actor "staff", gestión/aprobación),
// con permisos puntuales via Spatie, igual al patrón usado en usuarios/roles.

Route::middleware(['auth:sanctum', 'actor:staff', 'permission:usuarios.administrar'])->group(function () {
    Route::post('/staff/usuarios', [UserController::class, 'store']);
    Route::put('/staff/usuarios/{user}', [UserController::class, 'update']);
    Route::delete('/staff/usuarios/{user}', [UserController::class, 'destroy']);
    Route::get('/staff/usuarios', [UserController::class, 'index']);
    Route::get('/staff/empleados', [EmpleadoController::class, 'index']);
});

Route::middleware(['auth:sanctum', 'actor:staff', 'permission:usuarios.administrar|roles.administrar'])->group(function () {
    Route::get('/staff/roles', [RoleController::class, 'index']);
});

Route::middleware(['auth:sanctum', 'actor:staff', 'permission:roles.administrar'])->group(function () {
    Route::post('/staff/roles', [RoleController::class, 'store']);
    Route::put('/staff/roles/{role}', [RoleController::class, 'update']);
    Route::delete('/staff/roles/{role}', [RoleController::class, 'destroy']);
    Route::get('/staff/permisos', [PermissionController::class, 'index']);
});

// Ejemplo del patrón de import CSV — ajustar el permiso y mover a donde
// corresponda una vez que exista el dominio real.
Route::middleware(['auth:sanctum', 'actor:staff', 'permission:usuarios.administrar'])->group(function () {
    Route::post('/staff/empleados/importar', [ImportController::class, 'empleados']);
});
