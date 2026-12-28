<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Orden hecha con lo que el almacén recibió conforme (requerimientos con la
 * orden «después de recibir»): sale de la guía, así que un producto del
 * requerimiento que llegó en varias guías está en varias órdenes, pero cada
 * producto de una guía está a lo más en una orden vigente.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ordenes', function (Blueprint $table) {
            $table->foreignId('envio_almacen_id')->nullable()->index()->constrained('envios_almacen')->restrictOnDelete();
        });
        Schema::table('orden_items', function (Blueprint $table) {
            $table->foreignId('envio_almacen_item_id')->nullable()->constrained('envio_almacen_items')->restrictOnDelete();
        });
        DB::statement('DROP INDEX orden_items_producto_vigente');
        DB::statement('CREATE UNIQUE INDEX orden_items_producto_vigente ON orden_items (requerimiento_item_id) WHERE vigente AND envio_almacen_item_id IS NULL');
        DB::statement('CREATE UNIQUE INDEX orden_items_recibido_vigente ON orden_items (envio_almacen_item_id) WHERE vigente');
    }

    /** Si un producto ya está en varias órdenes vigentes no se puede volver atrás (la base lo rechaza). */
    public function down(): void
    {
        DB::statement('DROP INDEX orden_items_recibido_vigente');
        DB::statement('DROP INDEX orden_items_producto_vigente');
        DB::statement('CREATE UNIQUE INDEX orden_items_producto_vigente ON orden_items (requerimiento_item_id) WHERE vigente');
        Schema::table('orden_items', fn (Blueprint $table) => $table->dropConstrainedForeignId('envio_almacen_item_id'));
        Schema::table('ordenes', fn (Blueprint $table) => $table->dropConstrainedForeignId('envio_almacen_id'));
    }
};
