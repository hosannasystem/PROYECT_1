<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Horas asignadas y tiempo muerto por horómetro.
 *
 * - equipo_asignacion_frentes.horas: horas por día que Producción asigna al
 *   operador en ese frente.
 * - equipo_partes.asignadas: las que tenía ese día, con su actividad, cuando
 *   se terminó el parte: [{codigo, nombre, horas}].
 * - equipo_parte_tiempos.tramos: horómetro inicial y final de cada tramo con
 *   el motor encendido: [[1011, 1011.5]]. «minutos» sigue siendo todo el
 *   tiempo de ese motivo; lo que no está en los tramos fue con el motor apagado.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('equipo_asignacion_frentes', fn (Blueprint $table) => $table->decimal('horas', 4, 2)->nullable());
        DB::statement('ALTER TABLE equipo_asignacion_frentes ADD CONSTRAINT equipo_asignacion_frentes_horas_ok CHECK (horas IS NULL OR (horas > 0 AND horas <= 24))');
        Schema::table('equipo_partes', fn (Blueprint $table) => $table->jsonb('asignadas')->nullable());
        Schema::table('equipo_parte_tiempos', fn (Blueprint $table) => $table->jsonb('tramos')->nullable());
    }

    public function down(): void
    {
        Schema::table('equipo_parte_tiempos', fn (Blueprint $table) => $table->dropColumn('tramos'));
        Schema::table('equipo_partes', fn (Blueprint $table) => $table->dropColumn('asignadas'));
        DB::statement('ALTER TABLE equipo_asignacion_frentes DROP CONSTRAINT equipo_asignacion_frentes_horas_ok');
        Schema::table('equipo_asignacion_frentes', fn (Blueprint $table) => $table->dropColumn('horas'));
    }
};
