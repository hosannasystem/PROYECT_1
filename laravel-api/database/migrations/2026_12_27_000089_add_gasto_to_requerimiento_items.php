<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cada ítem de un requerimiento se carga a una partida o a un gasto general.
 * Los gastos que no pasan por requerimientos (sueldos) se marcan con
 * se_compra = false: no se pueden elegir ni entran en el saldo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('presupuesto_gastos', fn (Blueprint $table) => $table->boolean('se_compra')->default(true));
        Schema::table('requerimiento_items', function (Blueprint $table) {
            $table->foreignId('presupuesto_gasto_id')->nullable()->constrained('presupuesto_gastos')->restrictOnDelete();
            $table->index('presupuesto_gasto_id');
        });
        DB::statement('ALTER TABLE requerimiento_items ADD CONSTRAINT requerimiento_items_partida_o_gasto
            CHECK (presupuesto_gasto_id IS NULL OR (presupuesto_partida_id IS NULL AND NOT fuera_presupuesto))');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE requerimiento_items DROP CONSTRAINT IF EXISTS requerimiento_items_partida_o_gasto');
        Schema::table('requerimiento_items', function (Blueprint $table) {
            $table->dropForeign(['presupuesto_gasto_id']);
            $table->dropIndex(['presupuesto_gasto_id']);
            $table->dropColumn('presupuesto_gasto_id');
        });
        Schema::table('presupuesto_gastos', fn (Blueprint $table) => $table->dropColumn('se_compra'));
    }
};
