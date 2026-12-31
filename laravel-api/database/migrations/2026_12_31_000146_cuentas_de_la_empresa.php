<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cuentas bancarias de la empresa: su saldo inicial a una fecha y sus
 * movimientos a mano (ingresos, egresos y transferencias entre ellas). Los
 * pagos a proveedores dicen de qué cuenta salieron: no se copian aquí.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            Schema::create('cuentas_empresa', function (Blueprint $t) {
                $t->id();
                $t->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
                $t->string('banco', 100);
                $t->string('tipo', 15);
                $t->string('numero', 30);
                $t->string('cci', 20)->nullable();
                $t->foreignId('moneda_id')->constrained('monedas')->restrictOnDelete();
                $t->decimal('saldo_inicial', 14, 2);
                $t->date('saldo_fecha'); // el saldo al empezar ese día
                $t->boolean('activo')->default(true);
                $t->string('actualizado_nombre', 200);
                $t->timestamps();
                $t->unique(['empresa_id', 'banco', 'numero']);
            });
            DB::statement("ALTER TABLE cuentas_empresa ADD CONSTRAINT cuentas_empresa_ok CHECK (tipo IN ('AHORROS', 'CORRIENTE', 'DETRACCIÓN') AND btrim(banco) <> '' AND banco = upper(banco) AND btrim(numero) <> '' AND (cci IS NULL OR cci ~ '^[0-9]{20}$'))");

            Schema::create('movimientos_cuenta', function (Blueprint $t) {
                $t->id();
                $t->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
                $t->foreignId('cuenta_empresa_id')->constrained('cuentas_empresa')->restrictOnDelete();
                $t->string('tipo', 15); // ingreso | egreso | transferencia (sale de la cuenta y entra a la de destino)
                $t->date('fecha');
                $t->decimal('monto', 14, 2);
                $t->foreignId('destino_id')->nullable()->constrained('cuentas_empresa')->restrictOnDelete();
                $t->decimal('monto_destino', 14, 2)->nullable(); // en la moneda de la de destino
                $t->string('concepto', 200);
                $t->string('operacion', 40)->nullable();
                $t->foreignId('registrado_por')->nullable()->constrained('empleados')->nullOnDelete();
                $t->string('registrado_nombre', 200);
                $t->timestamp('anulado_en')->nullable();
                $t->string('anulado_motivo', 300)->nullable();
                $t->string('anulado_nombre', 200)->nullable();
                $t->timestamps();
                $t->index(['cuenta_empresa_id', 'fecha']);
                $t->index(['destino_id', 'fecha']);
            });
            DB::statement("ALTER TABLE movimientos_cuenta ADD CONSTRAINT movimientos_cuenta_ok CHECK (tipo IN ('ingreso', 'egreso', 'transferencia') AND monto > 0 AND btrim(concepto) <> ''
                AND num_nonnulls(anulado_en, anulado_motivo, anulado_nombre) IN (0, 3)
                AND CASE WHEN tipo = 'transferencia' THEN destino_id IS NOT NULL AND monto_destino > 0 AND destino_id <> cuenta_empresa_id ELSE destino_id IS NULL AND monto_destino IS NULL END)");

            Schema::table('pagos_proveedor', function (Blueprint $t) {
                $t->foreignId('cuenta_empresa_id')->nullable()->constrained('cuentas_empresa')->restrictOnDelete();
                $t->decimal('monto_cuenta', 14, 2)->nullable(); // lo que salió, en la moneda de la cuenta
                $t->index(['cuenta_empresa_id', 'fecha']);
            });
            DB::statement('ALTER TABLE pagos_proveedor ADD CONSTRAINT pagos_proveedor_cuenta CHECK ((cuenta_empresa_id IS NULL) = (monto_cuenta IS NULL) AND (monto_cuenta IS NULL OR monto_cuenta >= 0))');
        });
    }

    public function down(): void
    {
        DB::transaction(function () {
            DB::statement('ALTER TABLE pagos_proveedor DROP CONSTRAINT pagos_proveedor_cuenta');
            Schema::table('pagos_proveedor', function (Blueprint $t) {
                $t->dropIndex(['cuenta_empresa_id', 'fecha']);
                $t->dropConstrainedForeignId('cuenta_empresa_id');
                $t->dropColumn('monto_cuenta');
            });
            Schema::dropIfExists('movimientos_cuenta');
            Schema::dropIfExists('cuentas_empresa');
        });
    }
};
