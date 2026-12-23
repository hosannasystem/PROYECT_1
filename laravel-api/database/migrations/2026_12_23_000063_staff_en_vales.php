<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * El staff también puede ser responsable de lo que sale con un vale
 * RETORNABLE: cada responsable es un trabajador de obra O un empleado, nunca
 * los dos. En trabajador_codigo va el DNI del empleado (es su código).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vale_salida_responsables', function (Blueprint $table) {
            $table->foreignId('trabajador_id')->nullable()->change();
            $table->foreignId('empleado_id')->nullable()->after('trabajador_id')->constrained('empleados')->restrictOnDelete();
            $table->unique(['vale_salida_item_id', 'empleado_id'], 'vale_responsable_staff_unico');
            $table->index('empleado_id');
        });
        DB::statement('ALTER TABLE vale_salida_responsables ADD CONSTRAINT vale_salida_responsables_persona_ok CHECK (num_nonnulls(trabajador_id, empleado_id) = 1)');
    }

    public function down(): void
    {
        // No se borra lo ya entregado al staff: primero hay que resolver esos vales.
        if (DB::table('vale_salida_responsables')->whereNotNull('empleado_id')->exists()) {
            throw new RuntimeException('Hay vales con staff como responsable: no se puede deshacer esta migración.');
        }
        DB::statement('ALTER TABLE vale_salida_responsables DROP CONSTRAINT IF EXISTS vale_salida_responsables_persona_ok');
        Schema::table('vale_salida_responsables', function (Blueprint $table) {
            $table->dropUnique('vale_responsable_staff_unico');
            $table->dropConstrainedForeignId('empleado_id');
            $table->foreignId('trabajador_id')->nullable(false)->change();
        });
    }
};
