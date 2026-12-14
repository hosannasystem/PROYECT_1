<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Proyectos de cada empresa y sus adicionales, en la misma tabla:
 * - `proyecto_padre_id` vacío = proyecto principal;
 * - con valor = adicional de ese proyecto (solo dos niveles: un
 *   adicional no tiene adicionales).
 * Así el adicional funciona igual que un proyecto (su propio personal,
 * presupuesto, almacén...) sin programar todo dos veces.
 * El código no se repite dentro de la empresa (proyectos y adicionales).
 * No se borran: guardan historia (personal, etc.).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('proyectos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->foreignId('proyecto_padre_id')->nullable()->constrained('proyectos')->restrictOnDelete();
            $table->string('nombre', 300);
            $table->string('codigo', 30);
            $table->string('numero_contrato', 100)->nullable();
            $table->string('modalidad', 30);
            $table->string('modalidad_otro', 100)->nullable();
            $table->string('direccion', 200)->nullable();
            $table->char('distrito_id', 6)->nullable();
            $table->string('tipo_establecimiento', 100)->nullable();
            $table->string('actividad_economica', 150)->nullable();
            $table->date('fecha_inicio')->nullable();
            $table->date('fecha_fin')->nullable();
            $table->timestamps();

            $table->foreign('distrito_id')->references('id')->on('distritos');
            $table->unique(['empresa_id', 'codigo']);
            $table->index(['empresa_id', 'proyecto_padre_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('proyectos');
    }
};
