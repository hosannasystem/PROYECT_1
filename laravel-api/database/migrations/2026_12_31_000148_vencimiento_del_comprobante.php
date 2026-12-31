<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fecha de vencimiento que escribe el proveedor en su comprobante. Los que ya
 * existían quedan sin ella: su vencimiento se sigue calculando con los días de
 * la condición de pago de la orden.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            Schema::table('comprobantes', fn (Blueprint $t) => $t->date('fecha_vencimiento')->nullable());
            DB::statement('ALTER TABLE comprobantes ADD CONSTRAINT comprobantes_vencimiento CHECK (fecha_vencimiento IS NULL OR fecha_vencimiento >= fecha_emision)');
        });
    }

    public function down(): void
    {
        DB::transaction(function () {
            DB::statement('ALTER TABLE comprobantes DROP CONSTRAINT comprobantes_vencimiento');
            Schema::table('comprobantes', fn (Blueprint $t) => $t->dropColumn('fecha_vencimiento'));
        });
    }
};
