<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Valorización a proveedores, fase 2A: quién la elabora y quién la aprueba en
 * cada proyecto (A, B, C, D o E). Lo elige el gerente. Un adicional sin fila
 * usa la opción de su proyecto principal.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('valorizacion_proveedor_flujos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->foreignId('proyecto_id')->unique()->constrained('proyectos')->restrictOnDelete();
            $table->char('opcion', 1);
            $table->foreignId('actualizado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->string('actualizado_nombre', 200)->nullable();
            $table->timestamps();
        });
        DB::statement("ALTER TABLE valorizacion_proveedor_flujos ADD CONSTRAINT valorizacion_proveedor_flujos_opcion_ok CHECK (opcion IN ('A', 'B', 'C', 'D', 'E'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('valorizacion_proveedor_flujos');
    }
};
