<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Módulo nuevo «Contabilidad» (registra el tipo de cambio y, más
 * adelante, las demás pantallas contables). Las áreas «Contabilidad» que
 * ya existen lo reciben marcado, sin tocar los otros módulos que tengan.
 * Se puede desmarcar en «Áreas».
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('areas')
            ->whereRaw('LOWER(nombre) = ?', [mb_strtolower('Contabilidad')])
            ->whereRaw("NOT (modulos @> '[\"contabilidad\"]'::jsonb)")
            ->update(['modulos' => DB::raw("modulos || '[\"contabilidad\"]'::jsonb")]);
    }

    public function down(): void
    {
        // Se quita el módulo de todas las áreas (ya no existiría).
        DB::table('areas')
            ->whereRaw("modulos @> '[\"contabilidad\"]'::jsonb")
            ->update(['modulos' => DB::raw("modulos - 'contabilidad'")]);
    }
};
