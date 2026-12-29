<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * El centro de costo adicional que puso el administrador corporativo al
 * decidir. Va en la decisión y no en el ítem: el requerimiento ya enviado no
 * cambia. Nulo = el que eligió el área al pedir, si eligió uno.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fuera_presupuesto_decisiones', function (Blueprint $table) {
            $table->foreignId('presupuesto_centro_id')->nullable()->constrained('presupuesto_centros')->restrictOnDelete();
            $table->index('presupuesto_centro_id');
        });
    }

    public function down(): void
    {
        if (DB::table('fuera_presupuesto_decisiones')->whereNotNull('presupuesto_centro_id')->exists()) {
            throw new RuntimeException('Hay decisiones con su centro de costo: al quitar la columna se perderían.');
        }
        Schema::table('fuera_presupuesto_decisiones', fn (Blueprint $table) => $table->dropConstrainedForeignId('presupuesto_centro_id'));
    }
};
