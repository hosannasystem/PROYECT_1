<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Control de proyecto, fase 3.
 *
 * - equipo_control_actividades: qué actividades de control le tocan a cada
 *   equipo (las asigna Control de proyecto).
 * - control_actividades.marca: Producción reporta si la partida ya está
 *   realizada o falta (null = todavía no lo dice).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('equipo_control_actividades', function (Blueprint $table) {
            $table->id();
            $table->foreignId('equipo_id')->constrained('equipos')->cascadeOnDelete();
            $table->foreignId('control_actividad_id')->constrained('control_actividades')->cascadeOnDelete();
            $table->string('asignado_nombre', 200)->nullable();
            $table->timestamps();
            $table->unique(['equipo_id', 'control_actividad_id']);
            $table->index('control_actividad_id');
        });

        Schema::table('control_actividades', function (Blueprint $table) {
            $table->string('marca', 10)->nullable(); // realizado | falta
            $table->date('marca_fecha')->nullable();
            $table->string('marca_nombre', 200)->nullable();
        });
        DB::statement("ALTER TABLE control_actividades ADD CONSTRAINT control_actividades_marca_ok CHECK ((marca IS NULL AND marca_fecha IS NULL) OR (marca IN ('realizado', 'falta') AND marca_fecha IS NOT NULL))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE control_actividades DROP CONSTRAINT control_actividades_marca_ok');
        Schema::table('control_actividades', fn (Blueprint $table) => $table->dropColumn(['marca', 'marca_fecha', 'marca_nombre']));
        Schema::dropIfExists('equipo_control_actividades');
    }
};
