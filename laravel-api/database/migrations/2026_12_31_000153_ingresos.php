<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** «Ingresos»: lo que la empresa vende (subalquileres, alquileres y bienes). Lo corriente = total − detracción. Si está mal, se corrige o se anula con motivo. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ingresos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $t->foreignId('cliente_id')->constrained('clientes')->restrictOnDelete();
            $t->foreignId('moneda_id')->constrained('monedas')->restrictOnDelete();
            $t->string('tipo', 15);
            $t->string('descripcion', 300);
            $t->string('serie', 10)->nullable();
            $t->string('numero', 15)->nullable();
            $t->date('fecha_emision');
            $t->date('fecha_vencimiento')->nullable();
            $t->decimal('total', 14, 2);
            $t->decimal('detraccion', 14, 2)->nullable();
            $t->string('registrado_nombre', 200);
            $t->string('actualizado_nombre', 200);
            $t->timestamp('anulado_en')->nullable();
            $t->string('anulado_motivo', 300)->nullable();
            $t->string('anulado_nombre', 200)->nullable();
            $t->timestamps();
            $t->index(['empresa_id', 'fecha_emision']);
            $t->index('cliente_id');
        });
        DB::statement("ALTER TABLE ingresos ADD CONSTRAINT ingresos_ok CHECK (tipo IN ('SUBALQUILER', 'ALQUILER', 'BIENES') AND btrim(descripcion) <> '' AND total > 0 AND (detraccion IS NULL OR (detraccion > 0 AND detraccion < total))
            AND (fecha_vencimiento IS NULL OR fecha_vencimiento >= fecha_emision) AND (serie IS NULL) = (numero IS NULL) AND num_nonnulls(anulado_en, anulado_motivo, anulado_nombre) IN (0, 3))");
        DB::statement('CREATE UNIQUE INDEX ingresos_factura_unica ON ingresos (empresa_id, serie, numero) WHERE anulado_en IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('ingresos');
    }
};
