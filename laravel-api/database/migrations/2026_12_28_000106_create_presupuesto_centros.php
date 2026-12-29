<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cuadro de centros de costo adicionales de una obra: lo que se compra y no
 * está en su presupuesto. Lo escribe el administrador corporativo, sin
 * precios, y las áreas lo eligen al pedir (en vez de escribir un motivo).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('requerimiento_items')->whereNotNull('sin_presupuesto_id')->exists()) {
            throw new RuntimeException('Hay ítems pedidos fuera del presupuesto con su motivo: primero hay que darles un centro de costo.');
        }
        Schema::create('presupuesto_centros', function (Blueprint $table) {
            $table->id();
            $table->foreignId('presupuesto_id')->constrained('presupuestos')->cascadeOnDelete();
            $table->string('item', 20);
            $table->boolean('es_titulo')->default(false);
            $table->string('descripcion', 300);
            $table->string('unidad', 20)->nullable();
            $table->string('centro_costo', 50)->nullable();
            $table->boolean('activo')->default(true);
            $table->string('actualizado_nombre', 200);
            $table->timestamps();
            $table->unique(['presupuesto_id', 'item']);
        });
        DB::statement("ALTER TABLE presupuesto_centros ADD CONSTRAINT presupuesto_centros_ok
            CHECK (BTRIM(item) <> '' AND BTRIM(descripcion) <> '' AND NOT (es_titulo AND (unidad IS NOT NULL OR centro_costo IS NOT NULL)))");
        DB::statement('ALTER TABLE requerimiento_items DROP CONSTRAINT requerimiento_items_sin_presupuesto_completo');
        Schema::table('requerimiento_items', function (Blueprint $table) {
            $table->dropColumn('sin_presupuesto_motivo');
            $table->foreignId('centro_adicional_id')->nullable()->constrained('presupuesto_centros')->restrictOnDelete();
            $table->index('centro_adicional_id');
        });
        DB::statement('ALTER TABLE requerimiento_items ADD CONSTRAINT requerimiento_items_sin_presupuesto_completo
            CHECK ((sin_presupuesto_id IS NULL AND centro_adicional_id IS NULL)
                OR (sin_presupuesto_id IS NOT NULL AND centro_adicional_id IS NOT NULL AND fuera_presupuesto AND presupuesto_partida_id IS NULL AND presupuesto_gasto_id IS NULL))');
    }

    public function down(): void
    {
        if (DB::table('presupuesto_centros')->exists()) {
            throw new RuntimeException('Ya hay centros de costo adicionales: al quitar la tabla se perderían.');
        }
        DB::statement('ALTER TABLE requerimiento_items DROP CONSTRAINT requerimiento_items_sin_presupuesto_completo');
        Schema::table('requerimiento_items', function (Blueprint $table) {
            $table->dropForeign(['centro_adicional_id']);
            $table->dropIndex(['centro_adicional_id']);
            $table->dropColumn('centro_adicional_id');
            $table->string('sin_presupuesto_motivo', 300)->nullable();
        });
        DB::statement("ALTER TABLE requerimiento_items ADD CONSTRAINT requerimiento_items_sin_presupuesto_completo
            CHECK ((sin_presupuesto_id IS NULL AND sin_presupuesto_motivo IS NULL)
                OR (sin_presupuesto_id IS NOT NULL AND sin_presupuesto_motivo IS NOT NULL AND BTRIM(sin_presupuesto_motivo) <> ''
                    AND fuera_presupuesto AND presupuesto_partida_id IS NULL AND presupuesto_gasto_id IS NULL))");
        Schema::dropIfExists('presupuesto_centros');
    }
};
