<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Hoja «Parte de Control de proyecto (oficina técnica)», 1. Subir presupuesto
 * base: el tipo de contrato y la moneda (PEN o USD) del presupuesto. Los tres
 * contratos usan el mismo modelo de Excel; TYM lleva otro y vendrá después.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('presupuestos', function (Blueprint $table) {
            $table->string('tipo_contrato', 30)->nullable()->after('proyecto_id');
            $table->string('moneda', 3)->default('PEN')->after('tipo_contrato');
        });
        DB::statement("ALTER TABLE presupuestos ADD CONSTRAINT presupuestos_contrato_moneda_validos
            CHECK ((tipo_contrato IS NULL OR tipo_contrato IN ('suma_alzada', 'precios_unitarios', 'epc_llave_mano')) AND moneda IN ('PEN', 'USD'))");
        // Los que ya existían: el contrato registrado en su proyecto.
        DB::statement("UPDATE presupuestos SET tipo_contrato = p.modalidad FROM proyectos p
            WHERE p.id = presupuestos.proyecto_id AND p.modalidad IN ('suma_alzada', 'precios_unitarios', 'epc_llave_mano')");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE presupuestos DROP CONSTRAINT presupuestos_contrato_moneda_validos');
        Schema::table('presupuestos', fn (Blueprint $table) => $table->dropColumn(['tipo_contrato', 'moneda']));
    }
};
