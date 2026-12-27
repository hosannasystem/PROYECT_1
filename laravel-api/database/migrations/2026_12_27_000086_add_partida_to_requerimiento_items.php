<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Producción y Residente piden por partida: cada ítem del requerimiento
 * recuerda la partida del presupuesto y el insumo de su APU. El insumo se
 * guarda por su `clave` (nombre|unidad) y se copia, porque los recursos del
 * APU se vuelven a escribir cada vez que se guarda.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('requerimiento_items', function (Blueprint $table) {
            $table->foreignId('presupuesto_partida_id')->nullable()->constrained('presupuesto_partidas')->restrictOnDelete();
            $table->string('insumo_clave', 330)->nullable();
            $table->string('insumo', 300)->nullable();
            $table->string('insumo_unidad', 20)->nullable(); // la del APU
            $table->string('compra_clave', 330)->nullable(); // fila del complemento con que se pide; null = tal como está en el APU
            $table->decimal('equivale', 16, 6)->nullable();  // 1 unidad pedida = tantas del APU
            $table->decimal('excede', 16, 4)->nullable();    // cuánto pasó lo previsto al enviarlo, en la unidad del APU
            $table->boolean('fuera_presupuesto')->default(false);
            $table->index(['presupuesto_partida_id', 'insumo_clave']);
        });
        DB::statement('ALTER TABLE requerimiento_items ADD CONSTRAINT requerimiento_items_insumo_completo
            CHECK ((insumo_clave IS NULL AND insumo IS NULL AND insumo_unidad IS NULL AND equivale IS NULL AND compra_clave IS NULL AND excede IS NULL)
                OR (insumo_clave IS NOT NULL AND insumo IS NOT NULL AND insumo_unidad IS NOT NULL AND equivale > 0 AND presupuesto_partida_id IS NOT NULL
                    AND NOT fuera_presupuesto AND (excede IS NULL OR excede > 0)))');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE requerimiento_items DROP CONSTRAINT IF EXISTS requerimiento_items_insumo_completo');
        Schema::table('requerimiento_items', function (Blueprint $table) {
            $table->dropForeign(['presupuesto_partida_id']);
            $table->dropIndex(['presupuesto_partida_id', 'insumo_clave']);
            $table->dropColumn(['presupuesto_partida_id', 'insumo_clave', 'insumo', 'insumo_unidad', 'compra_clave', 'equivale', 'excede', 'fuera_presupuesto']);
        });
    }
};
