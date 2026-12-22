<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * RRHH «Ficha e ingreso del trabajador», fase 9: inducción con fechas.
 *
 * `ficha_induccion`: la fecha en que el trabajador recibió la inducción de
 * cada área del formato «Registro de inducción de ingreso» (una fecha por
 * área; las áreas y temas son fijos). La pone Recursos Humanos; las firmas
 * van a mano en el PDF impreso. Sin fila = esa área aún sin fecha.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ficha_induccion', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ficha_trabajador_id')->constrained('fichas_trabajador')->cascadeOnDelete();
            $table->string('area', 20);
            $table->date('fecha');
            $table->foreignId('registrado_por')->nullable()->constrained('empleados')->nullOnDelete();
            $table->string('registrado_nombre', 200)->nullable();
            $table->timestamps();
            $table->unique(['ficha_trabajador_id', 'area']);
        });
        DB::statement("ALTER TABLE ficha_induccion ADD CONSTRAINT ficha_induccion_area_ok CHECK (area IN ('rrhh', 'ssomac', 'logistica', 'contabilidad', 'jefe_area'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('ficha_induccion');
    }
};
