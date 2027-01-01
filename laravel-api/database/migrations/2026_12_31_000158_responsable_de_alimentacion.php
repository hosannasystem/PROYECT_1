<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** «Responsable de alimentación»: la persona que el gerente designa en cada obra para pedir la comida de todo su personal. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('responsables_alimentacion', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $t->foreignId('proyecto_id')->unique()->constrained('proyectos')->restrictOnDelete(); // uno por obra
            $t->foreignId('empleado_id')->constrained('empleados')->restrictOnDelete();
            $t->string('actualizado_nombre', 200);
            $t->timestamps();
            $t->index('empleado_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('responsables_alimentacion');
    }
};
