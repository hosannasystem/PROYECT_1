<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Al fijar un presupuesto TYM, la base guarda también la cantidad, las horas y los meses de cada partida. */
return new class extends Migration
{
    private const COLUMNAS = ['base_cantidad', 'base_horas', 'base_meses'];

    public function up(): void
    {
        Schema::table('presupuesto_partidas', function (Blueprint $table) {
            foreach (self::COLUMNAS as $c) {
                $table->decimal($c, 16, 4)->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('presupuesto_partidas', fn (Blueprint $table) => $table->dropColumn(self::COLUMNAS));
    }
};
