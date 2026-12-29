<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * De dónde sale el dinero de lo que se compró sin estar en el presupuesto: la
 * utilidad, el saldo de una partida o un gasto general. Lo decide el
 * administrador corporativo. Cada cambio es una fila nueva; vale la vigente.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fuera_presupuesto_decisiones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('requerimiento_item_id')->constrained('requerimiento_items')->cascadeOnDelete();
            $table->foreignId('presupuesto_id')->constrained('presupuestos')->restrictOnDelete();
            $table->string('destino', 10);
            $table->foreignId('presupuesto_partida_id')->nullable()->constrained('presupuesto_partidas')->restrictOnDelete();
            $table->foreignId('presupuesto_gasto_id')->nullable()->constrained('presupuesto_gastos')->restrictOnDelete();
            $table->string('nota', 300)->nullable();
            $table->decimal('monto', 18, 2)->nullable();       // sin IGV, al decidir
            $table->decimal('saldo_antes', 18, 2);             // lo que quedaba en ese destino
            $table->boolean('vigente')->default(true);
            $table->foreignId('decidido_por')->constrained('empleados')->restrictOnDelete();
            $table->string('decidido_nombre', 200);
            $table->timestamp('created_at');
            $table->index('presupuesto_partida_id');
            $table->index('presupuesto_gasto_id');
        });
        DB::statement('CREATE UNIQUE INDEX fuera_presupuesto_decisiones_vigente ON fuera_presupuesto_decisiones (requerimiento_item_id) WHERE vigente');
        DB::statement("ALTER TABLE fuera_presupuesto_decisiones ADD CONSTRAINT fuera_presupuesto_decisiones_ok
            CHECK (destino IN ('utilidad', 'partida', 'gasto') AND (destino = 'partida') = (presupuesto_partida_id IS NOT NULL)
                AND (destino = 'gasto') = (presupuesto_gasto_id IS NOT NULL) AND (destino <> 'partida' OR nota IS NOT NULL) AND (nota IS NULL OR BTRIM(nota) <> ''))");
    }

    public function down(): void
    {
        if (DB::table('fuera_presupuesto_decisiones')->exists()) {
            throw new RuntimeException('Ya hay decisiones sobre compras fuera del presupuesto: al quitar la tabla se perderían.');
        }
        Schema::dropIfExists('fuera_presupuesto_decisiones');
    }
};
