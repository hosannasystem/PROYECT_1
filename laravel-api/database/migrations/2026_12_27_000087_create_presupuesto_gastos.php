<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Gastos generales de un presupuesto (hoja «GG»): por grupos (G1, G1.2,
 * G1.2.1), parcial = incidencia × cantidad × duración × precio. Y lo que
 * falta para su resumen: la utilidad (% del costo directo) y otros costos.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('presupuesto_gastos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('presupuesto_id')->constrained('presupuestos')->cascadeOnDelete();
            $table->unsignedInteger('orden');
            $table->string('item', 40);
            $table->unsignedSmallInteger('nivel');
            $table->boolean('es_titulo')->default(false);
            $table->string('descripcion', 500);
            $table->string('unidad', 20)->nullable();
            $table->decimal('incidencia', 16, 4)->nullable();
            $table->decimal('cantidad', 16, 4)->nullable();
            $table->decimal('duracion', 16, 4)->nullable();
            $table->decimal('precio', 16, 4)->nullable();
            $table->decimal('parcial', 18, 2)->default(0);
            $table->timestamps();
            $table->unique(['presupuesto_id', 'item']);
            $table->index(['presupuesto_id', 'orden']);
        });
        DB::statement("ALTER TABLE presupuesto_gastos ADD CONSTRAINT presupuesto_gastos_valores_validos
            CHECK (item ~ '^[A-Z]*[0-9]+(\\.[0-9]+)*$' AND nivel >= 1 AND orden >= 1 AND descripcion = BTRIM(descripcion) AND descripcion <> '' AND parcial >= 0
                AND incidencia >= 0 AND cantidad >= 0 AND duracion >= 0 AND precio >= 0
                AND (NOT es_titulo OR (unidad IS NULL AND incidencia IS NULL AND cantidad IS NULL AND duracion IS NULL AND precio IS NULL)))");

        Schema::table('presupuestos', function (Blueprint $table) {
            $table->decimal('gastos_total', 18, 2)->nullable(); // null = todavía no se subieron
            $table->decimal('utilidad_porcentaje', 7, 4)->nullable();
            $table->decimal('otros_costos', 16, 2)->default(0);
            $table->string('gastos_nombre', 200)->nullable(); // quién los cambió por última vez
            $table->timestamp('gastos_en')->nullable();
        });
        DB::statement('ALTER TABLE presupuestos ADD CONSTRAINT presupuestos_resumen_valido
            CHECK (gastos_total >= 0 AND utilidad_porcentaje BETWEEN 0 AND 100 AND otros_costos >= 0)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE presupuestos DROP CONSTRAINT IF EXISTS presupuestos_resumen_valido');
        Schema::table('presupuestos', fn (Blueprint $table) => $table->dropColumn(['gastos_total', 'utilidad_porcentaje', 'otros_costos', 'gastos_nombre', 'gastos_en']));
        Schema::dropIfExists('presupuesto_gastos');
    }
};
