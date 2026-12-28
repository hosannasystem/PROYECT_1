<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Registro de «Eliminar todo el presupuesto»: quién, cuándo, por qué y qué se
 * perdió. El presupuesto sí se borra; esto solo deja constancia.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('presupuesto_eliminados', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->foreignId('proyecto_id')->constrained('proyectos')->restrictOnDelete();
            $table->string('moneda', 3);
            $table->decimal('total', 16, 2); // costo directo
            $table->unsignedInteger('partidas');
            $table->unsignedInteger('apus');
            $table->unsignedInteger('gastos');
            $table->string('motivo', 500);
            $table->foreignId('eliminado_por')->constrained('empleados')->restrictOnDelete();
            $table->string('eliminado_nombre', 200);
            $table->timestamp('created_at');
            $table->index(['proyecto_id', 'id']);
        });
        DB::statement("ALTER TABLE presupuesto_eliminados ADD CONSTRAINT presupuesto_eliminados_motivo_valido CHECK (motivo = BTRIM(motivo) AND motivo <> '')");
    }

    public function down(): void
    {
        Schema::dropIfExists('presupuesto_eliminados');
    }
};
