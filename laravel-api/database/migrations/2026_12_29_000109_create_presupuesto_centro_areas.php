<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Áreas que pueden usar cada centro de costo adicional. Un centro sin filas
 * aquí es de todas las áreas de su obra (así quedan los que ya existen).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('presupuesto_centro_areas', function (Blueprint $table) {
            $table->foreignId('presupuesto_centro_id')->constrained('presupuesto_centros')->cascadeOnDelete();
            $table->foreignId('area_id')->constrained('areas')->cascadeOnDelete();
            $table->primary(['presupuesto_centro_id', 'area_id']);
            $table->index('area_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('presupuesto_centro_areas');
    }
};
