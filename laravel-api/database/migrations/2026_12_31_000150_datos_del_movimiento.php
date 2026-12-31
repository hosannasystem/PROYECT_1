<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Lo que Tesorería digita en los movimientos de una cuenta, también en los que vienen de un pago. Fecha de valor vacía = la misma de la operación. */
return new class extends Migration
{
    private const TABLAS = ['movimientos_cuenta', 'pagos_proveedor'];

    public function up(): void
    {
        foreach (self::TABLAS as $tabla) {
            Schema::table($tabla, function (Blueprint $t) {
                $t->date('fecha_valor')->nullable();
                $t->string('origen', 60)->nullable();
                $t->string('referencia', 60)->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLAS as $tabla) {
            Schema::table($tabla, fn (Blueprint $t) => $t->dropColumn(['fecha_valor', 'origen', 'referencia']));
        }
    }
};
