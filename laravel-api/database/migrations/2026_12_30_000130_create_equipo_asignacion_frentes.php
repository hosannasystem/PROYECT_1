<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A qué actividad de control (frente de trabajo) va cada operador con su
 * equipo, desde y hasta cuándo (sin hasta = sigue). Guarda el código y el
 * nombre: el historial se entiende aunque Control de proyecto la borre.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('equipo_asignacion_frentes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('equipo_asignacion_id')->constrained('equipo_asignaciones')->cascadeOnDelete();
            $table->foreignId('control_actividad_id')->nullable()->constrained('control_actividades')->nullOnDelete();
            $table->string('codigo');
            $table->text('nombre');
            $table->date('desde');
            $table->date('hasta')->nullable();
            $table->string('designado_nombre', 200);
            $table->string('terminado_nombre', 200)->nullable();
            $table->timestamps();
            $table->index(['equipo_asignacion_id', 'desde']);
            $table->index('control_actividad_id');
        });
        DB::statement('ALTER TABLE equipo_asignacion_frentes ADD CONSTRAINT equipo_asignacion_frentes_ok CHECK ((hasta IS NULL OR hasta >= desde) AND (hasta IS NULL) = (terminado_nombre IS NULL))');
        DB::statement('CREATE UNIQUE INDEX equipo_asignacion_frentes_una_abierta ON equipo_asignacion_frentes (equipo_asignacion_id, control_actividad_id) WHERE hasta IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('equipo_asignacion_frentes');
    }
};
