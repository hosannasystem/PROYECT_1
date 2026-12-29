<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Lo que no está en ninguna parte del presupuesto: quien pide lo dice y
 * escribe por qué hace falta. Se recuerda de qué presupuesto (obra o adicional)
 * es, porque el administrador corporativo pide para todas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('requerimiento_items', function (Blueprint $table) {
            $table->foreignId('sin_presupuesto_id')->nullable()->constrained('presupuestos')->restrictOnDelete();
            $table->string('sin_presupuesto_motivo', 300)->nullable();
            $table->index('sin_presupuesto_id');
        });
        DB::statement("ALTER TABLE requerimiento_items ADD CONSTRAINT requerimiento_items_sin_presupuesto_completo
            CHECK ((sin_presupuesto_id IS NULL AND sin_presupuesto_motivo IS NULL)
                OR (sin_presupuesto_id IS NOT NULL AND sin_presupuesto_motivo IS NOT NULL AND BTRIM(sin_presupuesto_motivo) <> ''
                    AND fuera_presupuesto AND presupuesto_partida_id IS NULL AND presupuesto_gasto_id IS NULL))");
    }

    public function down(): void
    {
        if (DB::table('requerimiento_items')->whereNotNull('sin_presupuesto_id')->exists()) {
            throw new RuntimeException('Ya hay ítems pedidos fuera del presupuesto: al quitar la columna se perdería su motivo.');
        }
        DB::statement('ALTER TABLE requerimiento_items DROP CONSTRAINT requerimiento_items_sin_presupuesto_completo');
        Schema::table('requerimiento_items', function (Blueprint $table) {
            $table->dropForeign(['sin_presupuesto_id']);
            $table->dropIndex(['sin_presupuesto_id']);
            $table->dropColumn(['sin_presupuesto_id', 'sin_presupuesto_motivo']);
        });
    }
};
