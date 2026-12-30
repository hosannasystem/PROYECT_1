<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Los permisos de Control de proyecto para llenar o corregir reportes diarios de días anteriores, y las conformidades de valorizaciones que se retiraron por eso. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('regularizaciones_reportes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->foreignId('proyecto_id')->constrained('proyectos')->restrictOnDelete();
            $table->date('desde');
            $table->date('hasta');
            $table->string('motivo', 500);
            $table->foreignId('abierto_por')->nullable()->constrained('empleados')->nullOnDelete();
            $table->string('abierto_nombre', 200);
            $table->foreignId('cerrado_por')->nullable()->constrained('empleados')->nullOnDelete();
            $table->string('cerrado_nombre', 200)->nullable();
            $table->timestampTz('cerrado_en')->nullable();
            $table->timestamps();
            $table->index('proyecto_id');
        });
        DB::statement('ALTER TABLE regularizaciones_reportes ADD CONSTRAINT regularizaciones_reportes_fechas CHECK (desde <= hasta)');
        DB::statement('CREATE UNIQUE INDEX regularizaciones_reportes_una_abierta ON regularizaciones_reportes (proyecto_id) WHERE cerrado_en IS NULL');

        Schema::create('valorizacion_retiros', function (Blueprint $table) {
            $table->id();
            $table->foreignId('valorizacion_id')->constrained('valorizaciones')->cascadeOnDelete();
            $table->string('motivo', 500);
            $table->foreignId('retirado_por')->nullable()->constrained('empleados')->nullOnDelete();
            $table->string('retirado_nombre', 200);
            $table->string('conforme_nombre', 200)->nullable();
            $table->timestampTz('conforme_en')->nullable();
            $table->timestamps();
            $table->index('valorizacion_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('valorizacion_retiros');
        Schema::dropIfExists('regularizaciones_reportes');
    }
};
