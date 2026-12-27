<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Modificatoria de los gastos generales. Al fijarlos se guarda cómo estaba
 * cada fila (`base`) y la utilidad y otros costos (`gastos_base`). Desde ahí
 * cada cambio pide un motivo y queda en `presupuesto_gasto_cambios`. Un gasto
 * sin base en un presupuesto con los gastos fijados es NUEVO.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('presupuestos', function (Blueprint $table) {
            $table->timestamp('gastos_fijados_en')->nullable();
            $table->string('gastos_fijados_nombre', 200)->nullable();
            $table->jsonb('gastos_base')->nullable(); // {gastos_total, utilidad_porcentaje, otros_costos}
        });
        Schema::table('presupuesto_gastos', fn (Blueprint $table) => $table->jsonb('base')->nullable());

        Schema::create('presupuesto_gasto_cambios', function (Blueprint $table) {
            $table->id();
            $table->foreignId('presupuesto_id')->constrained('presupuestos')->cascadeOnDelete();
            $table->foreignId('presupuesto_gasto_id')->nullable()->constrained('presupuesto_gastos')->cascadeOnDelete(); // null = utilidad y otros costos
            $table->string('tipo', 10);             // nuevo | gasto | resumen
            $table->jsonb('antes')->nullable();     // null si es nuevo
            $table->jsonb('despues');
            $table->string('motivo', 500);
            $table->string('documento', 60)->nullable();
            $table->decimal('total_antes', 18, 2);  // del presupuesto, con IGV
            $table->decimal('total_despues', 18, 2);
            $table->foreignId('cambiado_por')->constrained('empleados')->restrictOnDelete();
            $table->string('cambiado_nombre', 200);
            $table->timestamp('created_at');
            $table->index(['presupuesto_id', 'id']);
            $table->index(['presupuesto_gasto_id', 'id']);
        });
        DB::statement("ALTER TABLE presupuesto_gasto_cambios ADD CONSTRAINT presupuesto_gasto_cambios_valores_validos
            CHECK (tipo IN ('nuevo', 'gasto', 'resumen') AND (tipo = 'resumen') = (presupuesto_gasto_id IS NULL) AND motivo = BTRIM(motivo) AND motivo <> ''
                AND (documento IS NULL OR (documento = BTRIM(documento) AND documento <> '')))");
    }

    public function down(): void
    {
        Schema::dropIfExists('presupuesto_gasto_cambios');
        Schema::table('presupuesto_gastos', fn (Blueprint $table) => $table->dropColumn('base'));
        Schema::table('presupuestos', fn (Blueprint $table) => $table->dropColumn(['gastos_fijados_en', 'gastos_fijados_nombre', 'gastos_base']));
    }
};
