<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Reporte diario: el panel fotográfico (Producción) y el comentario de cada
 * área. Los comentarios son del día, no del reporte: un área puede escribir
 * antes de que Producción empiece, y no se pierden si borra su borrador.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reporte_diario_fotos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reporte_diario_id')->constrained('reportes_diarios')->cascadeOnDelete();
            $table->string('titulo', 200)->nullable(); // se exige al enviar
            $table->string('ruta', 200)->unique(); // en el disco privado
            $table->timestamps();
        });
        Schema::create('reporte_diario_comentarios', function (Blueprint $table) {
            $table->id();
            $table->foreignId('proyecto_id')->constrained('proyectos')->restrictOnDelete();
            $table->date('fecha');
            $table->string('area', 12);
            $table->text('texto');
            $table->foreignId('autor_id')->nullable()->constrained('empleados')->nullOnDelete();
            $table->string('autor_nombre', 200);
            $table->timestamps();
            $table->unique(['proyecto_id', 'fecha', 'area']);
        });
        DB::statement("ALTER TABLE reporte_diario_comentarios ADD CONSTRAINT reporte_diario_comentarios_area CHECK (area IN ('residente', 'calidad', 'ssoma', 'control') AND btrim(texto) <> '')");
    }

    public function down(): void
    {
        if (DB::table('reporte_diario_fotos')->exists() || DB::table('reporte_diario_comentarios')->exists()) {
            throw new RuntimeException('Ya hay fotos o comentarios en los reportes diarios: al quitar las tablas se perderían.');
        }
        Schema::dropIfExists('reporte_diario_comentarios');
        Schema::dropIfExists('reporte_diario_fotos');
    }
};
