<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Puntos de engrase de los equipos.
 *
 * - equipo_engrases: la hoja (equipo y fecha). La digita el asistente del jefe
 *   de equipos y la aprueba el jefe; aprobada ya no cambia. Un equipo tiene
 *   como máximo una hoja sin aprobar por día.
 * - equipo_engrase_items: material del catálogo (se copian código, nombre y
 *   unidad), cantidad, trabajo, horas y horómetro o km.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('equipo_engrases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->foreignId('proyecto_id')->constrained('proyectos')->restrictOnDelete();
            $table->foreignId('equipo_id')->constrained('equipos')->restrictOnDelete();
            $table->string('tipo', 10); // pesado | liviano
            $table->string('equipo_nombre', 200);
            $table->string('equipo_codigo', 60);
            $table->date('fecha');
            $table->string('digitado_nombre', 200);
            $table->string('modificado_nombre', 200)->nullable();
            $table->string('aprobado_nombre', 200)->nullable();
            $table->timestamp('aprobado_en')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
            $table->index(['proyecto_id', 'fecha']);
            $table->index(['equipo_id', 'fecha']);
        });
        DB::statement("ALTER TABLE equipo_engrases ADD CONSTRAINT equipo_engrases_ok CHECK (tipo IN ('pesado', 'liviano') AND (aprobado_en IS NULL) = (aprobado_nombre IS NULL))");
        DB::statement('CREATE UNIQUE INDEX equipo_engrases_una_sin_aprobar ON equipo_engrases (equipo_id, fecha) WHERE aprobado_en IS NULL');

        Schema::create('equipo_engrase_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('equipo_engrase_id')->constrained('equipo_engrases')->cascadeOnDelete();
            $table->unsignedSmallInteger('orden');
            $table->foreignId('material_id')->constrained('materiales')->restrictOnDelete();
            $table->string('material_codigo', 45);
            $table->string('material', 405);
            $table->string('unidad', 100);
            $table->decimal('cantidad', 10, 2);
            $table->string('descripcion', 200);
            $table->time('hora_inicio');
            $table->time('hora_final');
            $table->decimal('lectura', 12, 2); // horómetro o km
            $table->timestamps();
            $table->index(['equipo_engrase_id', 'orden']);
            $table->index('material_id');
        });
        DB::statement('ALTER TABLE equipo_engrase_items ADD CONSTRAINT equipo_engrase_items_ok CHECK (cantidad > 0 AND lectura >= 0 AND hora_inicio <> hora_final)');
    }

    public function down(): void
    {
        Schema::dropIfExists('equipo_engrase_items');
        Schema::dropIfExists('equipo_engrases');
    }
};
