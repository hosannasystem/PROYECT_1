<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * El staff (empleados del proyecto) entra al tareo de régimen común: cada
 * fila es de un trabajador de obra O de un empleado, nunca de los dos. El
 * código y el DNI crecen a 12 porque el código del empleado es su DNI.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tareo_trabajadores', function (Blueprint $table) {
            $table->foreignId('trabajador_id')->nullable()->change();
            $table->string('codigo', 12)->change();
            $table->string('dni', 12)->nullable()->change();
            $table->foreignId('empleado_id')->nullable()->after('trabajador_id')->constrained('empleados');
            $table->unique(['tareo_id', 'empleado_id']);
        });
        DB::statement('ALTER TABLE tareo_trabajadores ADD CONSTRAINT tareo_trabajadores_persona_ok CHECK (num_nonnulls(trabajador_id, empleado_id) = 1)');
    }

    public function down(): void
    {
        DB::table('tareo_trabajadores')->whereNotNull('empleado_id')->delete();
        DB::statement('ALTER TABLE tareo_trabajadores DROP CONSTRAINT IF EXISTS tareo_trabajadores_persona_ok');
        Schema::table('tareo_trabajadores', function (Blueprint $table) {
            $table->dropUnique(['tareo_id', 'empleado_id']);
            $table->dropConstrainedForeignId('empleado_id');
            $table->foreignId('trabajador_id')->nullable(false)->change();
            $table->string('codigo', 10)->change();
            $table->string('dni', 8)->nullable()->change();
        });
    }
};
