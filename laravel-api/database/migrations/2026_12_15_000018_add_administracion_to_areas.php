<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Módulo nuevo «Administración» (tipos de requerimiento y, más adelante,
 * las demás pantallas administrativas). Las áreas «Administrador
 * corporativo» y «Administrador de obra» que ya existen lo reciben
 * marcado, sin tocar los otros módulos que tengan. Se puede desmarcar
 * en «Áreas».
 */
return new class extends Migration
{
    public function up(): void
    {
        $nombres = array_map('mb_strtolower', ['Administrador corporativo', 'Administrador de obra']);

        DB::table('areas')
            ->whereIn(DB::raw('LOWER(nombre)'), $nombres)
            ->whereRaw("NOT (modulos @> '[\"administracion\"]'::jsonb)")
            ->update(['modulos' => DB::raw("modulos || '[\"administracion\"]'::jsonb")]);
    }

    public function down(): void
    {
        // Se quita el módulo de todas las áreas (ya no existiría).
        DB::table('areas')
            ->whereRaw("modulos @> '[\"administracion\"]'::jsonb")
            ->update(['modulos' => DB::raw("modulos - 'administracion'")]);
    }
};
