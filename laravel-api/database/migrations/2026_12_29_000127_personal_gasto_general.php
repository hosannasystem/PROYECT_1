<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** A qué gasto general del presupuesto va cada persona de la planilla mensual. Se elige una vez y vale para todos sus meses. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('personal_gasto_general', function (Blueprint $table) {
            $table->id();
            $table->foreignId('proyecto_id')->constrained('proyectos')->cascadeOnDelete();
            $table->string('dni', 12);
            // Vacío: se decidió que no tiene línea. Si la línea se elimina, hay que volver a elegir.
            $table->foreignId('presupuesto_gasto_id')->nullable()->constrained('presupuesto_gastos')->cascadeOnDelete();
            $table->string('actualizado_nombre', 200);
            $table->timestamps();
            $table->unique(['proyecto_id', 'dni']);
        });
    }

    public function down(): void
    {
        if (DB::table('personal_gasto_general')->exists()) {
            throw new RuntimeException('Ya se eligió a qué gasto general va el personal: al deshacer se perdería.');
        }
        Schema::dropIfExists('personal_gasto_general');
    }
};
