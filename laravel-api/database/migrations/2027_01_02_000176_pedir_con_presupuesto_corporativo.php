<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Lo que se pide para la oficina central puede ir a una partida de un presupuesto corporativo. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('requerimiento_items', function (Blueprint $table) {
            $table->foreignId('corporativo_partida_id')->nullable()->index()->constrained('presupuesto_corporativo_partidas')->restrictOnDelete();
            $table->decimal('corporativo_excede', 14, 3)->nullable(); // en cuánto pasa la cantidad presupuestada
        });
        DB::statement('ALTER TABLE requerimiento_items ADD CONSTRAINT requerimiento_items_corporativo_ok CHECK (
            (corporativo_partida_id IS NULL AND corporativo_excede IS NULL) OR (corporativo_partida_id IS NOT NULL AND (corporativo_excede IS NULL OR corporativo_excede > 0)
                AND presupuesto_partida_id IS NULL AND presupuesto_gasto_id IS NULL AND centro_adicional_id IS NULL AND NOT fuera_presupuesto))');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE requerimiento_items DROP CONSTRAINT requerimiento_items_corporativo_ok');
        Schema::table('requerimiento_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('corporativo_partida_id');
            $table->dropColumn('corporativo_excede');
        });
    }
};
