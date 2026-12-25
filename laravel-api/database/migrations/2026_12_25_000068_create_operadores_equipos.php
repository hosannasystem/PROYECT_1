<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Módulo de Equipos, fase 4.
 *
 * - equipo_asignaciones: qué operador maneja cada equipo, por turno y desde
 *   cuándo. Cambiar de operador cierra la anterior: queda el historial.
 * - equipo_recepciones: cada vez que un operador recibe el equipo y cuando lo
 *   entrega (cambio de guardia, renuncia…). Un equipo está en manos de una
 *   sola persona a la vez. La entrega la confirma quien lo recibe después, o
 *   el jefe de equipos o su asistente.
 * - equipo_recepcion_items: los accesorios revisados al recibir y al entregar
 *   (copia: si luego cambian los del máster, esto no cambia).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('equipo_asignaciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->foreignId('proyecto_id')->constrained('proyectos')->restrictOnDelete();
            $table->foreignId('equipo_id')->constrained('equipos')->restrictOnDelete();
            $table->foreignId('trabajador_id')->constrained('trabajadores')->restrictOnDelete();
            $table->string('nombre_completo', 200);
            $table->string('turno', 5); // dia | noche
            $table->date('desde');
            $table->date('hasta')->nullable();
            $table->string('asignado_nombre', 200);
            $table->string('terminado_nombre', 200)->nullable();
            $table->timestamps();
            $table->index(['equipo_id', 'turno', 'desde']);
            $table->index(['trabajador_id', 'desde']);
        });
        DB::statement("ALTER TABLE equipo_asignaciones ADD CONSTRAINT equipo_asignaciones_ok CHECK (turno IN ('dia', 'noche') AND (hasta IS NULL OR hasta >= desde) AND (hasta IS NULL) = (terminado_nombre IS NULL))");
        DB::statement('CREATE UNIQUE INDEX equipo_asignaciones_una_por_turno ON equipo_asignaciones (equipo_id, turno) WHERE hasta IS NULL');

        Schema::create('equipo_recepciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('equipo_id')->constrained('equipos')->restrictOnDelete();
            $table->foreignId('equipo_asignacion_id')->constrained('equipo_asignaciones')->restrictOnDelete();
            $table->date('recibido_el');
            $table->timestamp('recibido_en');
            $table->date('entregado_el')->nullable();
            $table->timestamp('entregado_en')->nullable();
            $table->string('entregado_nombre', 200)->nullable(); // quién la anotó: el operador o el jefe por él
            $table->string('motivo', 20)->nullable();
            $table->string('confirmado_nombre', 200)->nullable();
            $table->timestamp('confirmado_en')->nullable();
            $table->timestamps();
            $table->index(['equipo_id', 'recibido_el']);
        });
        DB::statement("ALTER TABLE equipo_recepciones ADD CONSTRAINT equipo_recepciones_ok CHECK (
            (entregado_el IS NULL) = (entregado_en IS NULL) AND (entregado_el IS NULL) = (entregado_nombre IS NULL) AND (entregado_el IS NULL) = (motivo IS NULL)
            AND (entregado_el IS NULL OR entregado_el >= recibido_el)
            AND (motivo IS NULL OR motivo IN ('cambio_guardia', 'renuncia', 'otro'))
            AND (confirmado_en IS NULL) = (confirmado_nombre IS NULL) AND (confirmado_en IS NULL OR entregado_el IS NOT NULL))");
        DB::statement('CREATE UNIQUE INDEX equipo_recepciones_uno_lo_tiene ON equipo_recepciones (equipo_id) WHERE entregado_el IS NULL');

        Schema::create('equipo_recepcion_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('equipo_recepcion_id')->constrained('equipo_recepciones')->cascadeOnDelete();
            $table->unsignedSmallInteger('orden');
            $table->string('descripcion', 120);
            $table->unsignedSmallInteger('cantidad');
            $table->boolean('recibe');
            $table->string('recibe_condicion', 40)->nullable();
            $table->string('recibe_comentario', 200)->nullable();
            $table->boolean('entrega')->nullable();
            $table->string('entrega_condicion', 40)->nullable();
            $table->string('entrega_comentario', 200)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['equipo_recepcion_items', 'equipo_recepciones', 'equipo_asignaciones'] as $tabla) {
            Schema::dropIfExists($tabla);
        }
    }
};
