<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Módulo de Equipos, fase 6: lo propio del parte diario de equipo pesado.
 *
 * - equipo_parte_actividades: actividades de control en que trabajó, con sus
 *   horas (opcionales: la hoja no las pide).
 * - equipo_parte_tiempos: tiempos no productivos, con sus horas.
 *
 * Código, nombre y grupo se copian: el parte no cambia si luego los corrigen.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('equipo_parte_actividades', function (Blueprint $table) {
            $table->id();
            $table->foreignId('equipo_parte_id')->constrained('equipo_partes')->cascadeOnDelete();
            $table->foreignId('control_actividad_id')->constrained('control_actividades')->restrictOnDelete();
            $table->unsignedSmallInteger('orden');
            $table->string('grupo', 150);
            $table->string('codigo', 10);
            $table->string('nombre', 200);
            $table->unsignedSmallInteger('minutos')->nullable();
            $table->timestamps();
            $table->unique(['equipo_parte_id', 'control_actividad_id']);
            $table->index('control_actividad_id');
        });
        Schema::create('equipo_parte_tiempos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('equipo_parte_id')->constrained('equipo_partes')->cascadeOnDelete();
            $table->foreignId('equipo_tiempo_id')->constrained('equipo_tiempos')->restrictOnDelete();
            $table->unsignedSmallInteger('orden');
            $table->string('grupo', 12);
            $table->string('codigo', 5);
            $table->string('nombre', 120);
            $table->unsignedSmallInteger('minutos');
            $table->timestamps();
            $table->unique(['equipo_parte_id', 'equipo_tiempo_id']);
            $table->index('equipo_tiempo_id');
        });
        foreach (['equipo_parte_actividades', 'equipo_parte_tiempos'] as $t) {
            DB::statement("ALTER TABLE $t ADD CONSTRAINT {$t}_ok CHECK (minutos IS NULL OR minutos BETWEEN 1 AND 1440)");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('equipo_parte_tiempos');
        Schema::dropIfExists('equipo_parte_actividades');
    }
};
