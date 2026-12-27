<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * En un presupuesto TYM los requerimientos se cargan a las filas del costo
 * directo. Las que no pasan por requerimientos (mano de obra, equipos propios)
 * se marcan con se_compra = false, igual que los gastos generales.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('presupuesto_partidas', fn (Blueprint $table) => $table->boolean('se_compra')->default(true));
    }

    public function down(): void
    {
        Schema::table('presupuesto_partidas', fn (Blueprint $table) => $table->dropColumn('se_compra'));
    }
};
