<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** La cuenta del prestamista, a la que se le transfieren las cuotas. Opcional; con banco lleva número, CCI o los dos. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clientes', function (Blueprint $t) {
            $t->string('cuenta_banco', 100)->nullable();
            $t->string('cuenta_tipo', 10)->nullable();
            $t->string('cuenta_numero', 30)->nullable();
            $t->string('cuenta_cci', 20)->nullable();
        });
        DB::statement("ALTER TABLE clientes ADD CONSTRAINT clientes_cuenta_ok CHECK (num_nonnulls(cuenta_banco, cuenta_tipo, cuenta_numero, cuenta_cci) = 0
            OR (tipo <> 'CLIENTE' AND cuenta_banco IS NOT NULL AND btrim(cuenta_banco) <> '' AND cuenta_tipo IS NOT NULL AND cuenta_tipo IN ('CORRIENTE', 'AHORROS') AND num_nonnulls(cuenta_numero, cuenta_cci) > 0 AND (cuenta_numero IS NULL OR cuenta_numero ~ '^[0-9][0-9-]*$') AND (cuenta_cci IS NULL OR cuenta_cci ~ '^[0-9]{20}$')))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE clientes DROP CONSTRAINT clientes_cuenta_ok');
        Schema::table('clientes', fn (Blueprint $t) => $t->dropColumn(['cuenta_banco', 'cuenta_tipo', 'cuenta_numero', 'cuenta_cci']));
    }
};
