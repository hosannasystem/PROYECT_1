<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Historial del trabajador, fase 1: la marca «Recomendado / No recomendado»
 * para volver a contratar, por empresa y DNI. La pone Recursos Humanos con su
 * motivo. No se corrige: cada cambio es una fila nueva y vale la última
 * («sin_marca» = la quitaron). Lo demás del historial sale de lo ya registrado.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trabajador_recomendaciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas');
            $table->string('dni', 12);
            $table->string('nombre_completo', 200);
            $table->string('valor', 20);
            $table->string('motivo', 500);
            $table->string('registrado_nombre', 200);
            $table->timestamps();
            $table->index(['empresa_id', 'dni', 'id']);
        });
        DB::statement("ALTER TABLE trabajador_recomendaciones ADD CONSTRAINT trabajador_recomendaciones_ok CHECK (valor IN ('recomendado', 'no_recomendado', 'sin_marca') AND btrim(motivo) <> '')");
    }

    public function down(): void
    {
        Schema::dropIfExists('trabajador_recomendaciones');
    }
};
