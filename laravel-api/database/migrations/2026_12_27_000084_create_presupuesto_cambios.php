<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Modificatoria del presupuesto. Al «fijar» el presupuesto base se guarda una
 * copia de cada partida (columnas base_*), que ya no cambia. Desde ahí cada
 * cambio pide un motivo y queda en `presupuesto_cambios`. Una partida sin
 * base_descripcion en un presupuesto fijado es NUEVA. Las que no se valorizan
 * conservan su parcial, pero no suman en sus títulos ni en el total.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('presupuestos', function (Blueprint $table) {
            $table->timestamp('base_fijada_en')->nullable();
            $table->string('base_fijada_nombre', 200)->nullable();
            $table->decimal('base_total', 16, 2)->nullable();
        });
        Schema::table('presupuesto_partidas', function (Blueprint $table) {
            $table->boolean('valoriza')->default(true);
            $table->string('base_descripcion', 500)->nullable();
            $table->string('base_unidad', 20)->nullable();
            $table->decimal('base_metrado', 16, 4)->nullable();
            $table->decimal('base_precio', 16, 4)->nullable();
            $table->decimal('base_parcial', 16, 2)->nullable();
        });
        DB::statement('ALTER TABLE presupuesto_partidas ADD CONSTRAINT presupuesto_partidas_titulo_valoriza CHECK (valoriza OR NOT es_titulo)');

        Schema::create('presupuesto_cambios', function (Blueprint $table) {
            $table->id();
            $table->foreignId('presupuesto_id')->constrained('presupuestos')->cascadeOnDelete();
            $table->foreignId('presupuesto_partida_id')->constrained('presupuesto_partidas')->cascadeOnDelete();
            $table->string('tipo', 10);             // nueva | partida | apu
            $table->jsonb('antes')->nullable();     // null si es nueva
            $table->jsonb('despues');
            $table->string('motivo', 500);
            $table->string('documento', 60)->nullable(); // número del documento de referencia
            $table->decimal('total_antes', 16, 2);  // del presupuesto
            $table->decimal('total_despues', 16, 2);
            $table->foreignId('cambiado_por')->constrained('empleados')->restrictOnDelete();
            $table->string('cambiado_nombre', 200);
            $table->timestamp('created_at');
            $table->index(['presupuesto_id', 'id']);
            $table->index(['presupuesto_partida_id', 'id']);
        });
        DB::statement("ALTER TABLE presupuesto_cambios ADD CONSTRAINT presupuesto_cambios_valores_validos
            CHECK (tipo IN ('nueva', 'partida', 'apu') AND motivo = BTRIM(motivo) AND motivo <> ''
                AND (documento IS NULL OR (documento = BTRIM(documento) AND documento <> '')))");
    }

    public function down(): void
    {
        Schema::dropIfExists('presupuesto_cambios');
        DB::statement('ALTER TABLE presupuesto_partidas DROP CONSTRAINT presupuesto_partidas_titulo_valoriza');
        Schema::table('presupuesto_partidas', fn (Blueprint $table) => $table->dropColumn(['valoriza', 'base_descripcion', 'base_unidad', 'base_metrado', 'base_precio', 'base_parcial']));
        Schema::table('presupuestos', fn (Blueprint $table) => $table->dropColumn(['base_fijada_en', 'base_fijada_nombre', 'base_total']));
    }
};
