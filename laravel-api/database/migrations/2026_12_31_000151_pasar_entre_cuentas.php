<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * «Pasar entre cuentas»: el tipo de cambio de la transferencia, su comisión
 * (un egreso que apunta a ella) y quién las hace en la empresa: el gerente,
 * el tesorero o ambos. Hasta hoy las hacía el tesorero.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('movimientos_cuenta', function (Blueprint $t) {
            $t->decimal('tipo_cambio', 14, 6)->nullable();
            $t->foreignId('transferencia_id')->nullable()->unique()->constrained('movimientos_cuenta')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE movimientos_cuenta ADD CONSTRAINT movimientos_cuenta_transferencia CHECK ((tipo_cambio IS NULL OR (tipo = 'transferencia' AND tipo_cambio > 0)) AND (transferencia_id IS NULL OR tipo = 'egreso'))");
        Schema::table('empresas', fn (Blueprint $t) => $t->string('transferencias_por', 15)->default('tesorero'));
        DB::statement("ALTER TABLE empresas ADD CONSTRAINT empresas_transferencias_por_valida CHECK (transferencias_por IN ('gerente', 'ambos', 'tesorero'))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE empresas DROP CONSTRAINT empresas_transferencias_por_valida');
        Schema::table('empresas', fn (Blueprint $t) => $t->dropColumn('transferencias_por'));
        DB::statement('ALTER TABLE movimientos_cuenta DROP CONSTRAINT movimientos_cuenta_transferencia');
        Schema::table('movimientos_cuenta', function (Blueprint $t) {
            $t->dropConstrainedForeignId('transferencia_id');
            $t->dropColumn('tipo_cambio');
        });
    }
};
