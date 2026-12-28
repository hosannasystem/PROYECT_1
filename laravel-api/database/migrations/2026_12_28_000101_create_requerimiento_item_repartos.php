<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Un mismo material pedido para varias partidas va en un solo ítem: aquí queda
 * cuánto le toca a cada una. El ítem repartido no tiene partida propia; los de
 * una sola partida siguen guardándola en `requerimiento_items`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('requerimiento_item_repartos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('requerimiento_item_id')->constrained('requerimiento_items')->cascadeOnDelete();
            $table->foreignId('presupuesto_partida_id')->constrained('presupuesto_partidas')->restrictOnDelete();
            $table->string('insumo_clave', 330)->nullable();
            $table->string('insumo', 300)->nullable();
            $table->string('insumo_unidad', 20)->nullable();
            $table->string('compra_clave', 330)->nullable();
            $table->decimal('equivale', 16, 6)->nullable();
            $table->decimal('excede', 16, 4)->nullable();
            $table->boolean('fuera_presupuesto')->default(false);
            $table->string('centro_costo', 50)->nullable();
            $table->decimal('necesita', 14, 3); // lo que pidió la partida: se compara con lo previsto
            $table->decimal('cantidad', 14, 3); // con lo que le toca del redondeo: así se reparte el costo
            $table->index(['presupuesto_partida_id', 'insumo_clave']);
        });
        DB::statement("CREATE UNIQUE INDEX requerimiento_item_repartos_unico ON requerimiento_item_repartos
            (requerimiento_item_id, presupuesto_partida_id, COALESCE(insumo_clave, ''), COALESCE(compra_clave, ''))");
        DB::statement('ALTER TABLE requerimiento_item_repartos ADD CONSTRAINT requerimiento_item_repartos_cantidades CHECK (necesita > 0 AND cantidad >= necesita)');
        DB::statement('ALTER TABLE requerimiento_item_repartos ADD CONSTRAINT requerimiento_item_repartos_insumo_completo
            CHECK ((fuera_presupuesto AND insumo_clave IS NULL AND insumo IS NULL AND insumo_unidad IS NULL AND equivale IS NULL AND compra_clave IS NULL AND excede IS NULL)
                OR (NOT fuera_presupuesto AND insumo_clave IS NOT NULL AND insumo IS NOT NULL AND insumo_unidad IS NOT NULL AND equivale IS NOT NULL AND equivale > 0
                    AND (excede IS NULL OR excede > 0)))');
    }

    public function down(): void
    {
        if (DB::table('requerimiento_item_repartos')->exists()) {
            throw new RuntimeException('Ya hay ítems repartidos entre partidas: al quitar la tabla se perdería a qué partida va cada uno.');
        }
        Schema::drop('requerimiento_item_repartos');
    }
};
