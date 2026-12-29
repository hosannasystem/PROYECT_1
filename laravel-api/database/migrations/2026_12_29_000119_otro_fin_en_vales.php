<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Vale de salida: lo que se pidió para una partida puede usarse para otro fin (sin partida), con su motivo. */
return new class extends Migration
{
    public function up(): void
    {
        $this->regla('');
    }

    public function down(): void
    {
        if (DB::table('vale_salida_items')->whereNotNull('partida_pedida')->whereNull('presupuesto_partida_id')->exists()) {
            throw new RuntimeException('Ya hay materiales usados para otro fin: la regla anterior no los permite.');
        }
        $this->regla('presupuesto_partida_id IS NOT NULL AND');
    }

    private function regla(string $partida): void
    {
        DB::statement('ALTER TABLE vale_salida_items DROP CONSTRAINT vale_salida_items_cambio_partida');
        DB::statement("ALTER TABLE vale_salida_items ADD CONSTRAINT vale_salida_items_cambio_partida CHECK (
            (partida_pedida IS NULL OR ($partida partida_pedida = btrim(partida_pedida) AND partida_pedida <> ''))
            AND (motivo_partida IS NULL OR (partida_pedida IS NOT NULL AND motivo_partida = upper(btrim(motivo_partida)) AND motivo_partida <> ''))
        )");
    }
};
