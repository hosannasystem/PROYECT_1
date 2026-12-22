<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * RRHH «Ficha e ingreso del trabajador», fase 6: el trabajador entra con su
 * DNI y su clave.
 *
 * - `mensajes_aceptados_version` / `_en`: qué versión de los mensajes de
 *   condiciones (Configuración de RRHH) aceptó y cuándo. Si RRHH cambia los
 *   mensajes, la versión sube y el trabajador debe volver a aceptarlos.
 * - `debe_cambiar_password`: Recursos Humanos le dio una clave temporal
 *   (se olvidó la suya): al entrar debe crear una nueva.
 * - `clave_temporal_nombre` / `_en`: quién de RRHH le dio la última clave
 *   temporal y cuándo.
 * - `ultimo_ingreso_en`: la última vez que entró.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cuentas_trabajador', function (Blueprint $table) {
            $table->unsignedInteger('mensajes_aceptados_version')->nullable();
            $table->timestamp('mensajes_aceptados_en')->nullable();
            $table->boolean('debe_cambiar_password')->default(false);
            $table->string('clave_temporal_nombre', 200)->nullable();
            $table->timestamp('clave_temporal_en')->nullable();
            $table->timestamp('ultimo_ingreso_en')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('cuentas_trabajador', function (Blueprint $table) {
            $table->dropColumn(['mensajes_aceptados_version', 'mensajes_aceptados_en', 'debe_cambiar_password', 'clave_temporal_nombre', 'clave_temporal_en', 'ultimo_ingreso_en']);
        });
    }
};
