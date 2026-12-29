<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Reporte diario: con cuántas personas se trabajó de verdad cada cargo, al lado de la cuadrilla del APU, y por qué se reforzó. Es opcional. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reporte_diario_horas', function (Blueprint $table) {
            $table->decimal('cuadrilla_apu', 12, 4)->nullable(); // como estaba al guardar; 0 = el cargo no está en el APU
            $table->unsignedSmallInteger('cuadrilla_real')->nullable();
            $table->string('motivo_refuerzo', 200)->nullable();
        });
        DB::statement("ALTER TABLE reporte_diario_horas ADD CONSTRAINT reporte_diario_horas_cuadrilla CHECK (
            (cuadrilla_real IS NULL OR (tipo = 'mano_obra' AND cuadrilla_real BETWEEN 1 AND 999 AND horas > 0))
            AND (motivo_refuerzo IS NULL OR (cuadrilla_real IS NOT NULL AND motivo_refuerzo = btrim(motivo_refuerzo) AND motivo_refuerzo <> ''))
        )");
    }

    public function down(): void
    {
        if (DB::table('reporte_diario_horas')->whereNotNull('cuadrilla_real')->exists()) {
            throw new RuntimeException('Ya hay cuadrillas reales en los reportes diarios: al quitar las columnas se perderían.');
        }
        DB::statement('ALTER TABLE reporte_diario_horas DROP CONSTRAINT reporte_diario_horas_cuadrilla');
        Schema::table('reporte_diario_horas', fn (Blueprint $table) => $table->dropColumn(['cuadrilla_apu', 'cuadrilla_real', 'motivo_refuerzo']));
    }
};
