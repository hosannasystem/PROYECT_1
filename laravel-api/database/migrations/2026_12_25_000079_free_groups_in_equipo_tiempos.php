<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Los tiempos no productivos los digita Control de proyecto, con ítems de
 * nombre libre: «grupo» deja de ser maquinaria | mano_obra y guarda el nombre
 * (MAQUINARIA, MANO DE OBRA, CLIMA…). Se conserva todo lo registrado.
 */
return new class extends Migration
{
    private const NOMBRES = ['maquinaria' => 'MAQUINARIA', 'mano_obra' => 'MANO DE OBRA'];

    public function up(): void
    {
        DB::statement('ALTER TABLE equipo_tiempos DROP CONSTRAINT equipo_tiempos_ok');
        foreach (['equipo_tiempos', 'equipo_parte_tiempos'] as $t) {
            Schema::table($t, fn (Blueprint $table) => $table->string('grupo', 60)->change());
            foreach (self::NOMBRES as $antes => $ahora) {
                DB::table($t)->where('grupo', $antes)->update(['grupo' => $ahora]);
            }
        }
        $this->regla("btrim(grupo) <> '' AND grupo = upper(grupo)");
    }

    /** Falla (sin perder nada) si ya hay ítems con otros nombres. */
    public function down(): void
    {
        DB::statement('ALTER TABLE equipo_tiempos DROP CONSTRAINT equipo_tiempos_ok');
        foreach (['equipo_tiempos', 'equipo_parte_tiempos'] as $t) {
            foreach (self::NOMBRES as $antes => $ahora) {
                DB::table($t)->where('grupo', $ahora)->update(['grupo' => $antes]);
            }
            Schema::table($t, fn (Blueprint $table) => $table->string('grupo', 12)->change());
        }
        $this->regla("grupo IN ('maquinaria', 'mano_obra')");
    }

    private function regla(string $grupo): void
    {
        DB::statement("ALTER TABLE equipo_tiempos ADD CONSTRAINT equipo_tiempos_ok CHECK ($grupo AND btrim(codigo) <> '' AND codigo = upper(codigo) AND codigo <> 'T' AND btrim(nombre) <> '' AND nombre = upper(nombre))");
    }
};
