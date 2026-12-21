<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Vales, fase 9: el almacenero DESPACHA el vale de salida.
 *
 * - vale_salida_despachos.recibe_nombre: quién recogió el material
 *   (opcional; va en la firma «Recibido por» del PDF).
 * - vale_despacho_prestamos: si lo entregado con el vale era material
 *   PRESTADO por otro almacén que falta devolver, cuánto de cada préstamo
 *   (lo propio sale primero). Ya se usó en obra: no se espera su devolución.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vale_salida_despachos', function (Blueprint $table) {
            $table->string('recibe_nombre', 200)->nullable();
        });
        DB::statement("ALTER TABLE vale_salida_despachos ADD CONSTRAINT vale_salida_despachos_textos CHECK (
            (recibe_nombre IS NULL OR (recibe_nombre = UPPER(btrim(recibe_nombre)) AND recibe_nombre <> ''))
            AND (observaciones IS NULL OR (observaciones = UPPER(btrim(observaciones)) AND observaciones <> ''))
        )");

        Schema::create('vale_despacho_prestamos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vale_despacho_item_id')->constrained('vale_salida_despacho_items')->cascadeOnDelete();
            $table->foreignId('traslado_salida_id')->constrained('traslado_almacen_salidas')->restrictOnDelete();
            $table->foreignId('traslado_almacen_item_id')->constrained('traslado_almacen_items')->restrictOnDelete();
            $table->decimal('cantidad', 14, 3);
            $table->timestamps();

            $table->unique(['vale_despacho_item_id', 'traslado_salida_id'], 'vale_despacho_prestamo_unico');
            $table->index('traslado_salida_id');
            $table->index('traslado_almacen_item_id');
        });
        DB::statement('ALTER TABLE vale_despacho_prestamos ADD CONSTRAINT vale_despacho_prestamos_cantidad CHECK (cantidad > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('vale_despacho_prestamos');
        DB::statement('ALTER TABLE vale_salida_despachos DROP CONSTRAINT IF EXISTS vale_salida_despachos_textos');
        Schema::table('vale_salida_despachos', function (Blueprint $table) {
            $table->dropColumn('recibe_nombre');
        });
    }
};
