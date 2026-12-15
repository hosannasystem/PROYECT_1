<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Módulo nuevo «Logística» (administra los tipos de orden y, más adelante,
 * las órdenes). Las áreas «Logístico» que ya existen lo reciben marcado,
 * sin tocar los otros módulos que tengan. Se puede desmarcar en «Áreas».
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('areas')
            ->whereRaw('LOWER(nombre) = ?', [mb_strtolower('Logístico')])
            ->whereRaw("NOT (modulos @> '[\"logistica\"]'::jsonb)")
            ->update(['modulos' => DB::raw("modulos || '[\"logistica\"]'::jsonb")]);
    }

    public function down(): void
    {
        // Se quita el módulo de todas las áreas (ya no existiría).
        DB::table('areas')
            ->whereRaw("modulos @> '[\"logistica\"]'::jsonb")
            ->update(['modulos' => DB::raw("modulos - 'logistica'")]);
    }
};
