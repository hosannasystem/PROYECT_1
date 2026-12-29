<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Reporte diario: quiénes trabajaron en cada partida, por cargo, y sus horas. Es opcional: sin nombres quedan solo las horas del cargo. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reporte_diario_personal', function (Blueprint $table) {
            $table->unsignedBigInteger('reporte_diario_id');
            $table->unsignedBigInteger('presupuesto_partida_id');
            $table->string('clave', 350); // la del cargo en reporte_diario_horas
            $table->foreignId('trabajador_id')->constrained('trabajadores')->restrictOnDelete();
            $table->unsignedSmallInteger('orden');
            $table->string('nombre', 200); // como estaba al guardar
            $table->decimal('horas', 4, 2);
            $table->primary(['reporte_diario_id', 'presupuesto_partida_id', 'clave', 'trabajador_id'], 'reporte_diario_personal_primary');
            $table->index('trabajador_id');
            $table->foreign(['reporte_diario_id', 'presupuesto_partida_id', 'clave'], 'reporte_diario_personal_horas')
                ->references(['reporte_diario_id', 'presupuesto_partida_id', 'clave'])->on('reporte_diario_horas')->cascadeOnDelete();
        });
        DB::statement('ALTER TABLE reporte_diario_personal ADD CONSTRAINT reporte_diario_personal_valores CHECK (horas > 0 AND horas <= 24)');
    }

    public function down(): void
    {
        if (DB::table('reporte_diario_personal')->exists()) {
            throw new RuntimeException('Ya hay personal en los reportes diarios: al quitar la tabla se perdería.');
        }
        Schema::dropIfExists('reporte_diario_personal');
    }
};
