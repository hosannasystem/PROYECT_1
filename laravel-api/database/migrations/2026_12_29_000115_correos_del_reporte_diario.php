<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Reporte diario por correo: al aprobarlo se manda el PDF con las fotos a los
 * correos de la obra y las fotos se borran del servidor; queda su título
 * (ruta NULL = la foto ya se envió).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reporte_diario_correos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->cascadeOnDelete();
            $table->foreignId('proyecto_id')->constrained('proyectos')->cascadeOnDelete();
            $table->string('correo', 150);
            $table->string('actualizado_nombre', 200);
            $table->timestamps();
            $table->unique(['proyecto_id', 'correo']);
        });
        Schema::table('reporte_diario_fotos', fn (Blueprint $table) => $table->string('ruta', 200)->nullable()->change());
        Schema::table('reportes_diarios', function (Blueprint $table) {
            $table->string('correos', 800)->nullable(); // a cuáles se envió, separados por coma
            $table->timestamp('correo_en')->nullable();
        });
    }

    public function down(): void
    {
        if (DB::table('reporte_diario_fotos')->whereNull('ruta')->exists()) {
            throw new RuntimeException('Hay fotos que ya se enviaron por correo y solo dejaron su título: no se puede volver atrás.');
        }
        Schema::table('reportes_diarios', fn (Blueprint $table) => $table->dropColumn(['correos', 'correo_en']));
        Schema::table('reporte_diario_fotos', fn (Blueprint $table) => $table->string('ruta', 200)->nullable(false)->change());
        Schema::dropIfExists('reporte_diario_correos');
    }
};
