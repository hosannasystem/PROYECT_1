<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Quién aprueba el rol de alimentación en cada obra (A a D): lo elige el gerente. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('alimentacion_flujos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $t->foreignId('proyecto_id')->unique()->constrained('proyectos')->restrictOnDelete();
            $t->char('rol', 1);
            $t->string('actualizado_nombre', 200);
            $t->timestamps();
        });
        DB::statement("ALTER TABLE alimentacion_flujos ADD CONSTRAINT alimentacion_flujos_rol_ok CHECK (rol IN ('A', 'B', 'C', 'D'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('alimentacion_flujos');
    }
};
