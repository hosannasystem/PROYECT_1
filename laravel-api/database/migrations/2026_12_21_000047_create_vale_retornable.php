<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Vales, fase 10: VALE DE SALIDA RETORNABLE (herramientas que vuelven).
 *
 * - vales_salida.fecha_devolucion: cuándo debe volver (obligatoria al
 *   solicitar un retornable; el no retornable no la tiene).
 * - vale_salida_responsables: en cada ítem, qué TRABAJADORES de la obra
 *   (lista de Recursos Humanos) se llevan cuánto (la suma = lo pedido al
 *   solicitar) y cuánto ya recibió cada uno.
 * - vale_salida_despacho_items: estado y condición con que el almacenero
 *   entrega la herramienta (solo retornable).
 * - vale_despacho_responsables: en cada entrega, cuánto recibió cada
 *   trabajador.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vales_salida', function (Blueprint $table) {
            $table->date('fecha_devolucion')->nullable();
        });
        DB::statement("ALTER TABLE vales_salida ADD CONSTRAINT vales_salida_devolucion CHECK (
            (tipo = 'retornable' OR fecha_devolucion IS NULL)
            AND (tipo <> 'retornable' OR correlativo IS NULL OR fecha_devolucion IS NOT NULL)
        )");

        Schema::create('vale_salida_responsables', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vale_salida_item_id')->constrained('vale_salida_items')->cascadeOnDelete();
            $table->foreignId('trabajador_id')->constrained('trabajadores')->restrictOnDelete();
            $table->string('trabajador_codigo', 20);
            $table->string('trabajador_nombre', 200);
            $table->decimal('cantidad', 14, 3);
            $table->decimal('cantidad_entregada', 14, 3)->default(0);
            $table->timestamps();

            $table->unique(['vale_salida_item_id', 'trabajador_id'], 'vale_responsable_unico');
            $table->index('trabajador_id');
        });
        DB::statement('ALTER TABLE vale_salida_responsables ADD CONSTRAINT vale_salida_responsables_cantidades CHECK (
            cantidad > 0 AND cantidad_entregada >= 0 AND cantidad_entregada <= cantidad)');

        Schema::table('vale_salida_despacho_items', function (Blueprint $table) {
            $table->string('estado_material', 10)->nullable();
            $table->string('condicion', 12)->nullable();
        });
        DB::statement("ALTER TABLE vale_salida_despacho_items ADD CONSTRAINT vale_salida_despacho_items_estado CHECK (
            (estado_material IS NULL OR estado_material IN ('nuevo', 'seminuevo', 'usado', 'vencido', 'malogrado'))
            AND (condicion IS NULL OR condicion IN ('operativo', 'inoperativo', 'malogrado'))
            AND ((estado_material IS NULL) = (condicion IS NULL))
        )");

        Schema::create('vale_despacho_responsables', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vale_despacho_item_id')->constrained('vale_salida_despacho_items')->cascadeOnDelete();
            $table->foreignId('vale_salida_responsable_id')->constrained('vale_salida_responsables')->restrictOnDelete();
            $table->decimal('cantidad', 14, 3);
            $table->timestamps();

            $table->unique(['vale_despacho_item_id', 'vale_salida_responsable_id'], 'vale_despacho_responsable_unico');
            $table->index('vale_salida_responsable_id');
        });
        DB::statement('ALTER TABLE vale_despacho_responsables ADD CONSTRAINT vale_despacho_responsables_cantidad CHECK (cantidad > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('vale_despacho_responsables');
        DB::statement('ALTER TABLE vale_salida_despacho_items DROP CONSTRAINT IF EXISTS vale_salida_despacho_items_estado');
        Schema::table('vale_salida_despacho_items', function (Blueprint $table) {
            $table->dropColumn(['estado_material', 'condicion']);
        });
        Schema::dropIfExists('vale_salida_responsables');
        DB::statement('ALTER TABLE vales_salida DROP CONSTRAINT IF EXISTS vales_salida_devolucion');
        Schema::table('vales_salida', function (Blueprint $table) {
            $table->dropColumn('fecha_devolucion');
        });
    }
};
