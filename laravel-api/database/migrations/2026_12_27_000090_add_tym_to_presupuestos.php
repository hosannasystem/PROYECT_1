<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Presupuesto del contrato TYM (tiempo y materiales): sin APUs. En cada
 * partida, metrado = cantidad × horas (HH o HM) × meses; lo que va vacío no
 * multiplica. Sus gastos generales usan las columnas de siempre (incidencia =
 * días, duración = meses) y llevan centro de costo.
 */
return new class extends Migration
{
    private function contratos(string $lista): void
    {
        DB::statement('ALTER TABLE presupuestos DROP CONSTRAINT presupuestos_contrato_moneda_validos');
        DB::statement("ALTER TABLE presupuestos ADD CONSTRAINT presupuestos_contrato_moneda_validos
            CHECK ((tipo_contrato IS NULL OR tipo_contrato IN ($lista)) AND moneda IN ('PEN', 'USD'))");
    }

    public function up(): void
    {
        $this->contratos("'suma_alzada', 'precios_unitarios', 'epc_llave_mano', 'tym'");
        Schema::table('presupuesto_partidas', function (Blueprint $table) {
            $table->decimal('cantidad', 16, 4)->nullable();
            $table->decimal('horas', 16, 4)->nullable();
            $table->decimal('meses', 16, 4)->nullable();
        });
        DB::statement('ALTER TABLE presupuesto_partidas ADD CONSTRAINT presupuesto_partidas_tym_valido
            CHECK (cantidad >= 0 AND horas >= 0 AND meses >= 0 AND (NOT es_titulo OR (cantidad IS NULL AND horas IS NULL AND meses IS NULL)))');
        Schema::table('presupuesto_gastos', fn (Blueprint $table) => $table->string('centro_costo', 20)->nullable());
    }

    public function down(): void
    {
        Schema::table('presupuesto_gastos', fn (Blueprint $table) => $table->dropColumn('centro_costo'));
        DB::statement('ALTER TABLE presupuesto_partidas DROP CONSTRAINT IF EXISTS presupuesto_partidas_tym_valido');
        Schema::table('presupuesto_partidas', fn (Blueprint $table) => $table->dropColumn(['cantidad', 'horas', 'meses']));
        DB::table('presupuestos')->where('tipo_contrato', 'tym')->update(['tipo_contrato' => null]);
        $this->contratos("'suma_alzada', 'precios_unitarios', 'epc_llave_mano'");
    }
};
