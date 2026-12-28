<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Horas reales de un presupuesto con APUs: a qué recurso va cada cargo del
 * tareo (hh) o equipo de los partes diarios (hm), y cuánto cuesta su hora. Solo
 * se guarda lo que una persona cambió: sin fila, va al recurso del mismo
 * nombre y cuesta lo del APU.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('presupuesto_horas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('presupuesto_id')->constrained('presupuestos')->cascadeOnDelete();
            $table->string('tipo', 2);
            $table->string('clave', 220); // el cargo o el nombre del equipo, sin tildes y en mayúsculas
            $table->string('recurso_clave', 345)->nullable();
            $table->boolean('no_cuenta')->default(false); // va a gastos generales, no al costo directo
            $table->decimal('costo', 12, 4)->nullable();  // por hora, en la moneda del presupuesto; null = el del APU
            $table->string('actualizado_nombre', 200);
            $table->timestamps();
            $table->unique(['presupuesto_id', 'tipo', 'clave']);
        });
        DB::statement("ALTER TABLE presupuesto_horas ADD CONSTRAINT presupuesto_horas_ok
            CHECK (tipo IN ('hh', 'hm') AND clave = BTRIM(clave) AND clave <> '' AND (costo IS NULL OR costo > 0) AND NOT (no_cuenta AND (recurso_clave IS NOT NULL OR costo IS NOT NULL)))");
    }

    public function down(): void
    {
        Schema::dropIfExists('presupuesto_horas');
    }
};
