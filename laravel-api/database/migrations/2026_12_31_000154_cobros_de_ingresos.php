<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** El pago de un cliente es un ingreso de la cuenta que dice qué venta paga, qué parte (corriente o detracción) y cuánto, en la moneda de la factura. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('movimientos_cuenta', function (Blueprint $t) {
            $t->foreignId('ingreso_id')->nullable()->index()->constrained('ingresos')->restrictOnDelete();
            $t->string('cobro_parte', 10)->nullable();
            $t->decimal('cobro_monto', 14, 2)->nullable(); // «monto» es lo que entró, en la moneda de la cuenta
        });
        DB::statement("ALTER TABLE movimientos_cuenta ADD CONSTRAINT movimientos_cuenta_cobro CHECK (num_nonnulls(ingreso_id, cobro_parte, cobro_monto) = 0
            OR (num_nonnulls(ingreso_id, cobro_parte, cobro_monto) = 3 AND tipo = 'ingreso' AND cobro_parte IN ('corriente', 'detraccion') AND cobro_monto > 0))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE movimientos_cuenta DROP CONSTRAINT movimientos_cuenta_cobro');
        Schema::table('movimientos_cuenta', function (Blueprint $t) {
            $t->dropConstrainedForeignId('ingreso_id');
            $t->dropColumn(['cobro_parte', 'cobro_monto']);
        });
    }
};
