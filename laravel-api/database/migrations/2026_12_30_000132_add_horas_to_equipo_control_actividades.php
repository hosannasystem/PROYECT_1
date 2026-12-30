<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Horas por día que Control de proyecto asigna al equipo en cada actividad (las de Producción están en equipo_asignacion_frentes). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('equipo_control_actividades', fn (Blueprint $table) => $table->decimal('horas', 4, 2)->nullable());
        DB::statement('ALTER TABLE equipo_control_actividades ADD CONSTRAINT equipo_control_actividades_horas_ok CHECK (horas IS NULL OR (horas > 0 AND horas <= 24))');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE equipo_control_actividades DROP CONSTRAINT equipo_control_actividades_horas_ok');
        Schema::table('equipo_control_actividades', fn (Blueprint $table) => $table->dropColumn('horas'));
    }
};
