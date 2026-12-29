<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cronograma valorizado de una obra: sus periodos (semanas o meses) y cuánto
 * de cada partida toca en cada uno. Lo sube Control de proyecto y el residente
 * le da su conformidad.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cronogramas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->foreignId('proyecto_id')->constrained('proyectos')->restrictOnDelete();
            $table->unsignedSmallInteger('version')->default(1);
            $table->jsonb('dias_laborables'); // 1 = lunes … 7 = domingo
            $table->string('archivo', 200)->nullable();
            $table->decimal('total', 16, 2);
            $table->foreignId('subido_por')->nullable()->constrained('empleados')->nullOnDelete();
            $table->string('subido_nombre', 200);
            $table->foreignId('conforme_por')->nullable()->constrained('empleados')->nullOnDelete();
            $table->string('conforme_nombre', 200)->nullable();
            $table->timestamp('conforme_en')->nullable();
            $table->timestamps();
            $table->unique(['proyecto_id', 'version']);
        });
        DB::statement('ALTER TABLE cronogramas ADD CONSTRAINT cronogramas_conforme CHECK ((conforme_en IS NULL) = (conforme_nombre IS NULL))');
        DB::statement("ALTER TABLE cronogramas ADD CONSTRAINT cronogramas_dias CHECK (jsonb_typeof(dias_laborables) = 'array' AND jsonb_array_length(dias_laborables) BETWEEN 1 AND 7)");

        Schema::create('cronograma_periodos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cronograma_id')->constrained('cronogramas')->cascadeOnDelete();
            $table->unsignedSmallInteger('numero');
            $table->date('desde');
            $table->date('hasta');
            $table->unique(['cronograma_id', 'numero']);
        });
        DB::statement('ALTER TABLE cronograma_periodos ADD CONSTRAINT cronograma_periodos_fechas CHECK (desde <= hasta)');

        Schema::create('cronograma_partidas', function (Blueprint $table) {
            $table->foreignId('cronograma_periodo_id')->constrained('cronograma_periodos')->cascadeOnDelete();
            $table->foreignId('presupuesto_partida_id')->constrained('presupuesto_partidas')->restrictOnDelete();
            $table->decimal('metrado', 16, 4);
            $table->decimal('monto', 16, 2);
            $table->primary(['cronograma_periodo_id', 'presupuesto_partida_id']);
            $table->index('presupuesto_partida_id');
        });
        DB::statement('ALTER TABLE cronograma_partidas ADD CONSTRAINT cronograma_partidas_valores CHECK (metrado >= 0 AND monto >= 0)');
    }

    public function down(): void
    {
        if (DB::table('cronogramas')->exists()) {
            throw new RuntimeException('Ya hay cronogramas: al quitar las tablas se perderían.');
        }
        Schema::dropIfExists('cronograma_partidas');
        Schema::dropIfExists('cronograma_periodos');
        Schema::dropIfExists('cronogramas');
    }
};
