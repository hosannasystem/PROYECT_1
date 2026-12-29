<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Vale de salida: si el material se usa en otra partida que la de su requerimiento, para cuál se pidió y por qué cambió. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vale_salida_items', function (Blueprint $table) {
            $table->string('partida_pedida', 300)->nullable(); // como estaba al guardar; null = no cambió
            $table->string('motivo_partida', 300)->nullable(); // obligatorio al solicitar
        });
        DB::statement("ALTER TABLE vale_salida_items ADD CONSTRAINT vale_salida_items_cambio_partida CHECK (
            (partida_pedida IS NULL OR (presupuesto_partida_id IS NOT NULL AND partida_pedida = btrim(partida_pedida) AND partida_pedida <> ''))
            AND (motivo_partida IS NULL OR (partida_pedida IS NOT NULL AND motivo_partida = upper(btrim(motivo_partida)) AND motivo_partida <> ''))
        )");
    }

    public function down(): void
    {
        if (DB::table('vale_salida_items')->whereNotNull('partida_pedida')->exists()) {
            throw new RuntimeException('Ya hay materiales usados en otra partida: al quitar las columnas se perdería.');
        }
        DB::statement('ALTER TABLE vale_salida_items DROP CONSTRAINT vale_salida_items_cambio_partida');
        Schema::table('vale_salida_items', fn (Blueprint $table) => $table->dropColumn(['partida_pedida', 'motivo_partida']));
    }
};
