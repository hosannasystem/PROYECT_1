<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * De dónde sale el dinero de lo que se pida a un centro de costo adicional,
 * decidido una vez por el administrador corporativo. Sin destino, se decide en
 * cada compra. Si se borra la partida o el gasto, el centro queda sin decidir.
 * `por_centro`: la decisión de la compra la puso el sistema con la del centro.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('presupuesto_centros', function (Blueprint $table) {
            $table->string('destino', 10)->nullable();
            $table->foreignId('destino_partida_id')->nullable()->constrained('presupuesto_partidas')->nullOnDelete();
            $table->foreignId('destino_gasto_id')->nullable()->constrained('presupuesto_gastos')->nullOnDelete();
            $table->string('destino_nota', 300)->nullable();
            $table->foreignId('destino_por')->nullable()->constrained('empleados')->restrictOnDelete();
            $table->string('destino_nombre', 200)->nullable();
            $table->timestamp('destino_en')->nullable();
            $table->index('destino_partida_id');
            $table->index('destino_gasto_id');
        });
        DB::statement("ALTER TABLE presupuesto_centros ADD CONSTRAINT presupuesto_centros_destino_ok
            CHECK ((destino IS NULL OR (destino IN ('utilidad', 'partida', 'gasto') AND NOT es_titulo AND destino_por IS NOT NULL AND destino_nombre IS NOT NULL AND destino_en IS NOT NULL))
                AND (destino_partida_id IS NULL OR destino = 'partida') AND (destino_gasto_id IS NULL OR destino = 'gasto'))");
        Schema::table('fuera_presupuesto_decisiones', fn (Blueprint $table) => $table->boolean('por_centro')->default(false));
    }

    public function down(): void
    {
        if (DB::table('presupuesto_centros')->whereNotNull('destino')->exists() || DB::table('fuera_presupuesto_decisiones')->where('por_centro', true)->exists()) {
            throw new RuntimeException('Hay centros de costo con su decisión: al quitar las columnas se perdería.');
        }
        Schema::table('fuera_presupuesto_decisiones', fn (Blueprint $table) => $table->dropColumn('por_centro'));
        DB::statement('ALTER TABLE presupuesto_centros DROP CONSTRAINT presupuesto_centros_destino_ok');
        Schema::table('presupuesto_centros', function (Blueprint $table) {
            $table->dropConstrainedForeignId('destino_partida_id');
            $table->dropConstrainedForeignId('destino_gasto_id');
            $table->dropConstrainedForeignId('destino_por');
            $table->dropColumn(['destino', 'destino_nota', 'destino_nombre', 'destino_en']);
        });
    }
};
