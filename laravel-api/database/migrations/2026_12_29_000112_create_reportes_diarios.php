<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Reporte diario de obra: uno por obra y día, con el metrado hecho de cada
 * partida. Lo llena Producción y lo revisa Control de proyecto.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reportes_diarios', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->foreignId('proyecto_id')->constrained('proyectos')->restrictOnDelete();
            $table->date('fecha');
            $table->string('estado', 12)->default('borrador');
            $table->unsignedInteger('cambios')->default(1); // sube en cada guardado: avisa si otro lo cambió
            $table->foreignId('llenado_por')->nullable()->constrained('empleados')->nullOnDelete();
            $table->string('llenado_nombre', 200);
            $table->foreignId('enviado_por')->nullable()->constrained('empleados')->nullOnDelete();
            $table->string('enviado_nombre', 200)->nullable();
            $table->timestamp('enviado_en')->nullable();
            $table->foreignId('revisado_por')->nullable()->constrained('empleados')->nullOnDelete();
            $table->string('revisado_nombre', 200)->nullable();
            $table->timestamp('revisado_en')->nullable();
            $table->string('observacion', 1000)->nullable();
            $table->timestamps();
            $table->unique(['proyecto_id', 'fecha']);
            $table->index(['empresa_id', 'estado']);
        });
        DB::statement("ALTER TABLE reportes_diarios ADD CONSTRAINT reportes_diarios_estado CHECK (
            estado = 'borrador' AND enviado_en IS NULL AND revisado_en IS NULL AND observacion IS NULL
            OR estado = 'enviado' AND enviado_en IS NOT NULL AND revisado_en IS NULL AND observacion IS NULL
            OR estado = 'observado' AND enviado_en IS NOT NULL AND revisado_en IS NOT NULL AND observacion IS NOT NULL
            OR estado = 'aprobado' AND enviado_en IS NOT NULL AND revisado_en IS NOT NULL AND observacion IS NULL)");

        Schema::create('reporte_diario_partidas', function (Blueprint $table) {
            $table->foreignId('reporte_diario_id')->constrained('reportes_diarios')->cascadeOnDelete();
            $table->foreignId('presupuesto_partida_id')->constrained('presupuesto_partidas')->restrictOnDelete();
            $table->decimal('metrado', 16, 4);
            $table->string('motivo', 500)->nullable(); // por qué pasó del metrado del presupuesto
            $table->primary(['reporte_diario_id', 'presupuesto_partida_id']);
            $table->index('presupuesto_partida_id');
        });
        DB::statement('ALTER TABLE reporte_diario_partidas ADD CONSTRAINT reporte_diario_partidas_metrado CHECK (metrado > 0)');
    }

    public function down(): void
    {
        if (DB::table('reportes_diarios')->exists()) {
            throw new RuntimeException('Ya hay reportes diarios: al quitar las tablas se perderían.');
        }
        Schema::dropIfExists('reporte_diario_partidas');
        Schema::dropIfExists('reportes_diarios');
    }
};
