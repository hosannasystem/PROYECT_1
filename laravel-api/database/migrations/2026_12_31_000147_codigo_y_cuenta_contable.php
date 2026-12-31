<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cuentas de la empresa, como en la hoja de Tesorería: código de cuenta
 * bancaria (INT1, BCP1…) y cuenta contable. Los escribe quien crea la cuenta;
 * las que ya existían quedan sin ellos hasta que se editen.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            Schema::table('cuentas_empresa', function (Blueprint $t) {
                $t->string('codigo', 15)->nullable();
                $t->string('cuenta_contable', 20)->nullable();
                $t->unique(['empresa_id', 'codigo']);
            });
            DB::statement("ALTER TABLE cuentas_empresa ADD CONSTRAINT cuentas_empresa_codigos CHECK ((codigo IS NULL OR codigo ~ '^[A-Z0-9-]+$') AND (cuenta_contable IS NULL OR cuenta_contable ~ '^[0-9.]+$'))");
        });
    }

    public function down(): void
    {
        DB::transaction(function () {
            DB::statement('ALTER TABLE cuentas_empresa DROP CONSTRAINT cuentas_empresa_codigos');
            Schema::table('cuentas_empresa', function (Blueprint $t) {
                $t->dropUnique(['empresa_id', 'codigo']);
                $t->dropColumn(['codigo', 'cuenta_contable']);
            });
        });
    }
};
