<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Reporte diario: insumos consumidos y herramientas usadas en cada partida. No mueve el stock del almacén. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reporte_diario_insumos', function (Blueprint $table) {
            $table->unsignedBigInteger('reporte_diario_id');
            $table->unsignedBigInteger('presupuesto_partida_id');
            $table->string('tipo', 20);
            $table->string('clave', 350); // material: la del insumo del APU; herramienta: su nombre
            $table->unsignedSmallInteger('orden');
            $table->string('descripcion', 300);
            $table->string('unidad', 50);
            $table->decimal('cantidad_apu', 16, 4)->nullable(); // la que tocaba al guardar; null si el APU no la dice
            $table->decimal('cantidad', 14, 3);
            $table->primary(['reporte_diario_id', 'presupuesto_partida_id', 'tipo', 'clave']);
            $table->index(['presupuesto_partida_id', 'tipo', 'clave'], 'reporte_diario_insumos_partida_clave');
            $table->foreign(['reporte_diario_id', 'presupuesto_partida_id'], 'reporte_diario_insumos_partida')
                ->references(['reporte_diario_id', 'presupuesto_partida_id'])->on('reporte_diario_partidas')->cascadeOnDelete();
        });
        DB::statement("ALTER TABLE reporte_diario_insumos ADD CONSTRAINT reporte_diario_insumos_valores CHECK ((tipo = 'material' AND cantidad >= 0 OR tipo = 'herramienta' AND cantidad > 0 AND cantidad_apu IS NULL) AND (cantidad_apu IS NULL OR cantidad_apu >= 0))");
    }

    public function down(): void
    {
        if (DB::table('reporte_diario_insumos')->exists()) {
            throw new RuntimeException('Ya hay insumos en los reportes diarios: al quitar la tabla se perderían.');
        }
        Schema::dropIfExists('reporte_diario_insumos');
    }
};
