<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Horas reales de un presupuesto TYM: a qué fila del costo directo van las
 * horas de cada cargo del tareo (hh) y de cada equipo de los partes diarios
 * (hm). Cada cargo o equipo va a una sola fila.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('presupuesto_enlaces', function (Blueprint $table) {
            $table->id();
            $table->foreignId('presupuesto_id')->constrained('presupuestos')->cascadeOnDelete();
            $table->foreignId('presupuesto_partida_id')->constrained('presupuesto_partidas')->cascadeOnDelete();
            $table->string('tipo', 2);
            $table->string('clave', 200); // el cargo o el nombre del equipo, sin tildes y en mayúsculas
            $table->string('actualizado_nombre', 200);
            $table->timestamps();
            $table->unique(['presupuesto_id', 'tipo', 'clave']);
            $table->index('presupuesto_partida_id');
        });
        DB::statement("ALTER TABLE presupuesto_enlaces ADD CONSTRAINT presupuesto_enlaces_ok CHECK (tipo IN ('hh', 'hm') AND clave = BTRIM(clave) AND clave <> '')");
    }

    public function down(): void
    {
        Schema::dropIfExists('presupuesto_enlaces');
    }
};
