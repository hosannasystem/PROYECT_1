<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Estado del proyecto (y del adicional): en_ejecucion / paralizado /
 * terminado. Los que ya existen quedan «En ejecución».
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('proyectos', function (Blueprint $table) {
            $table->string('estado', 20)->default('en_ejecucion')->after('modalidad_otro');
        });
    }

    public function down(): void
    {
        Schema::table('proyectos', function (Blueprint $table) {
            $table->dropColumn('estado');
        });
    }
};
