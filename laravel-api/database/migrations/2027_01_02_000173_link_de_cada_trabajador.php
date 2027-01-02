<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * El link de registro puede ser de UN trabajador de la lista (null = un link
 * para varios). Los que ya se crearon con el nombre de un trabajador de su
 * proyecto quedan como suyos.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('enlaces_trabajador', function (Blueprint $table) {
            $table->foreignId('trabajador_id')->nullable()->index()->constrained('trabajadores')->nullOnDelete();
        });
        DB::statement(<<<'SQL'
            UPDATE enlaces_trabajador e SET trabajador_id = t.id
            FROM (SELECT proyecto_id, nombre_completo, min(id) AS id FROM trabajadores GROUP BY 1, 2 HAVING count(*) = 1) t
            WHERE t.proyecto_id = e.proyecto_id AND t.nombre_completo = e.nombre
        SQL);
    }

    public function down(): void
    {
        Schema::table('enlaces_trabajador', fn (Blueprint $table) => $table->dropConstrainedForeignId('trabajador_id'));
    }
};
