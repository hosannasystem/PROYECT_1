<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** «Préstamos» que recibe la empresa de una caja o un socio, con sus cuotas. Lo recibido y cada cuota pagada son movimientos de una cuenta. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('prestamos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $t->foreignId('cliente_id')->constrained('clientes')->restrictOnDelete(); // la caja o el socio
            $t->foreignId('moneda_id')->constrained('monedas')->restrictOnDelete();
            $t->string('descripcion', 300);
            $t->string('fin', 300); // para qué es
            $t->string('tiempo', 60);
            $t->date('fecha'); // cuándo entró el dinero
            $t->decimal('monto', 14, 2);
            $t->string('registrado_nombre', 200);
            $t->string('actualizado_nombre', 200);
            $t->timestamp('anulado_en')->nullable();
            $t->string('anulado_motivo', 300)->nullable();
            $t->string('anulado_nombre', 200)->nullable();
            $t->timestamps();
            $t->index(['empresa_id', 'fecha']);
            $t->index('cliente_id');
        });
        DB::statement("ALTER TABLE prestamos ADD CONSTRAINT prestamos_ok CHECK (btrim(descripcion) <> '' AND btrim(fin) <> '' AND btrim(tiempo) <> '' AND monto > 0 AND num_nonnulls(anulado_en, anulado_motivo, anulado_nombre) IN (0, 3))");

        Schema::create('prestamo_cuotas', function (Blueprint $t) {
            $t->id();
            $t->foreignId('prestamo_id')->constrained('prestamos')->cascadeOnDelete();
            $t->unsignedSmallInteger('numero');
            $t->date('vencimiento');
            $t->decimal('monto', 14, 2);
            $t->decimal('interes', 14, 2);
            $t->timestamps();
            $t->unique(['prestamo_id', 'numero']);
        });
        DB::statement('ALTER TABLE prestamo_cuotas ADD CONSTRAINT prestamo_cuotas_ok CHECK (numero > 0 AND monto >= 0 AND interes >= 0 AND monto + interes > 0)');

        Schema::table('movimientos_cuenta', function (Blueprint $t) {
            $t->foreignId('prestamo_id')->nullable()->constrained('prestamos')->restrictOnDelete(); // lo recibido
            $t->foreignId('prestamo_cuota_id')->nullable()->constrained('prestamo_cuotas')->nullOnDelete(); // la cuota pagada
        });
        DB::statement("ALTER TABLE movimientos_cuenta ADD CONSTRAINT movimientos_cuenta_prestamo CHECK (num_nonnulls(ingreso_id, prestamo_id, prestamo_cuota_id) <= 1 AND (prestamo_id IS NULL OR tipo = 'ingreso') AND (prestamo_cuota_id IS NULL OR (tipo = 'egreso' AND transferencia_id IS NULL)))");
        // Un préstamo se recibe una vez y cada cuota se paga una vez.
        DB::statement('CREATE UNIQUE INDEX movimientos_cuenta_prestamo_unico ON movimientos_cuenta (prestamo_id) WHERE anulado_en IS NULL AND prestamo_id IS NOT NULL');
        DB::statement('CREATE UNIQUE INDEX movimientos_cuenta_cuota_unica ON movimientos_cuenta (prestamo_cuota_id) WHERE anulado_en IS NULL AND prestamo_cuota_id IS NOT NULL');
        DB::statement('CREATE INDEX movimientos_cuenta_cuota ON movimientos_cuenta (prestamo_cuota_id) WHERE prestamo_cuota_id IS NOT NULL');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE movimientos_cuenta DROP CONSTRAINT movimientos_cuenta_prestamo');
        Schema::table('movimientos_cuenta', function (Blueprint $t) {
            $t->dropConstrainedForeignId('prestamo_cuota_id');
            $t->dropConstrainedForeignId('prestamo_id');
        });
        Schema::dropIfExists('prestamo_cuotas');
        Schema::dropIfExists('prestamos');
    }
};
