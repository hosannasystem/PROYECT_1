<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Reporte diario: horas de cada cargo y equipo por partida, las del APU para el metrado del día y las reales. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reporte_diario_horas', function (Blueprint $table) {
            $table->unsignedBigInteger('reporte_diario_id');
            $table->unsignedBigInteger('presupuesto_partida_id');
            $table->string('clave', 350); // la del recurso del APU
            $table->unsignedSmallInteger('orden');
            $table->string('tipo', 20);
            $table->string('descripcion', 300);
            $table->string('unidad', 20);
            $table->decimal('horas_apu', 16, 2); // las que tocaban al guardar
            $table->decimal('horas', 8, 2);
            $table->primary(['reporte_diario_id', 'presupuesto_partida_id', 'clave']);
            $table->foreign(['reporte_diario_id', 'presupuesto_partida_id'], 'reporte_diario_horas_partida')
                ->references(['reporte_diario_id', 'presupuesto_partida_id'])->on('reporte_diario_partidas')->cascadeOnDelete();
        });
        DB::statement("ALTER TABLE reporte_diario_horas ADD CONSTRAINT reporte_diario_horas_valores CHECK (tipo IN ('mano_obra', 'equipo') AND horas >= 0 AND horas_apu >= 0)");
    }

    public function down(): void
    {
        if (DB::table('reporte_diario_horas')->exists()) {
            throw new RuntimeException('Ya hay horas en los reportes diarios: al quitar la tabla se perderían.');
        }
        Schema::dropIfExists('reporte_diario_horas');
    }
};
