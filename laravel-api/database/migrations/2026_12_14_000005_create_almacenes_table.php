<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Almacenes de cada empresa, en una sola tabla con `tipo`:
 * - proyecto: almacén de obra, siempre ligado a un proyecto (`proyecto_id`);
 * - sede_central: almacenes de la oficina principal;
 * - transito: almacenes de paso.
 * Un proyecto puede tener varios almacenes, y la sede central también.
 * El código (ALM001, PRI001, TRA01) se escribe a mano y no se repite
 * dentro de la empresa, sea del tipo que sea.
 * No se borran: se cierran (estado «cerrado») para guardar la historia.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('almacenes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->string('tipo', 20);
            $table->foreignId('proyecto_id')->nullable()->constrained('proyectos')->restrictOnDelete();
            $table->string('nombre', 200);
            $table->string('codigo', 30);
            // Dirección según SUNAT
            $table->string('direccion', 200)->nullable();
            $table->char('distrito_id', 6)->nullable();
            $table->string('referencia', 200)->nullable();
            $table->string('codigo_establecimiento', 30)->nullable();
            $table->string('tipo_establecimiento', 100)->nullable();
            $table->string('actividad_economica', 150)->nullable();
            $table->string('estado', 20)->default('activo');
            $table->timestamps();

            $table->foreign('distrito_id')->references('id')->on('distritos');
            $table->unique(['empresa_id', 'codigo']);
            $table->index(['empresa_id', 'tipo']);
        });

        // Reglas que la base de datos hace cumplir aunque falle el programa.
        DB::statement("ALTER TABLE almacenes ADD CONSTRAINT almacenes_tipo_valido
            CHECK (tipo IN ('proyecto', 'sede_central', 'transito'))");
        DB::statement("ALTER TABLE almacenes ADD CONSTRAINT almacenes_estado_valido
            CHECK (estado IN ('activo', 'suspendido', 'cerrado'))");
        // Almacén de obra: proyecto obligatorio. Los demás: sin proyecto.
        DB::statement("ALTER TABLE almacenes ADD CONSTRAINT almacenes_proyecto_segun_tipo
            CHECK ((tipo = 'proyecto') = (proyecto_id IS NOT NULL))");
    }

    public function down(): void
    {
        Schema::dropIfExists('almacenes');
    }
};
