<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tipo de cambio de cada empresa: cuántos soles vale 1 dólar en cada
 * fecha (uno por día). Lo usarán los reportes para convertir dólares a
 * soles con el tipo de cambio del día de cada operación; si ese día no
 * tiene, el último registrado antes (como SUNAT).
 * Hasta 3 decimales y mayor que 0. No se borran: se corrigen.
 * Todas las empresas empiezan con la lista vacía.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tipos_cambio', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->date('fecha');
            $table->decimal('valor', 10, 3);
            $table->timestamps();

            // Una fecha por empresa; también sirve para buscar el último antes de una fecha.
            $table->unique(['empresa_id', 'fecha']);
        });

        // Aunque falle el programa: siempre mayor que 0.
        DB::statement('ALTER TABLE tipos_cambio ADD CONSTRAINT tipos_cambio_valor_positivo CHECK (valor > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('tipos_cambio');
    }
};
