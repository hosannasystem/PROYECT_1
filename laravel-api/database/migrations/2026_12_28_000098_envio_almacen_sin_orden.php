<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Envío a almacén sin orden (requerimientos con la orden «después de
 * recibir»): nace de lo que atendió un proveedor en un requerimiento y
 * guarda el precio acordado, con el que luego se hará la orden.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('envios_almacen', function (Blueprint $table) {
            $table->unsignedBigInteger('orden_id')->nullable()->change();
            $table->foreignId('requerimiento_envio_id')->nullable()->constrained('requerimiento_envios')->restrictOnDelete();
            $table->foreignId('moneda_id')->nullable()->constrained('monedas')->restrictOnDelete();
            $table->boolean('incluye_igv')->nullable();
            $table->index('requerimiento_envio_id');
        });
        DB::statement('ALTER TABLE envios_almacen ADD CONSTRAINT envios_almacen_origen_completo
            CHECK (orden_id IS NOT NULL OR (requerimiento_envio_id IS NOT NULL AND moneda_id IS NOT NULL AND incluye_igv IS NOT NULL))');

        Schema::table('envio_almacen_items', function (Blueprint $table) {
            $table->unsignedBigInteger('orden_item_id')->nullable()->change();
            $table->foreignId('requerimiento_item_asignacion_id')->nullable()->constrained('requerimiento_item_asignaciones')->restrictOnDelete();
            $table->decimal('precio', 14, 4)->nullable();
            $table->foreignId('cotizacion_precio_envio_id')->nullable()->constrained('cotizacion_precio_envios')->restrictOnDelete();
            $table->unique(['envio_almacen_id', 'requerimiento_item_asignacion_id'], 'envio_almacen_items_asignacion_unica');
        });
        DB::statement('ALTER TABLE envio_almacen_items ADD CONSTRAINT envio_almacen_items_origen_completo
            CHECK ((orden_item_id IS NOT NULL OR (requerimiento_item_asignacion_id IS NOT NULL AND precio IS NOT NULL)) AND (precio IS NULL OR precio > 0))');
    }

    /** Con envíos sin orden guardados no se puede volver atrás (la base lo rechaza). */
    public function down(): void
    {
        DB::statement('ALTER TABLE envio_almacen_items DROP CONSTRAINT envio_almacen_items_origen_completo');
        Schema::table('envio_almacen_items', function (Blueprint $table) {
            $table->dropUnique('envio_almacen_items_asignacion_unica');
            $table->dropConstrainedForeignId('requerimiento_item_asignacion_id');
            $table->dropConstrainedForeignId('cotizacion_precio_envio_id');
            $table->dropColumn('precio');
            $table->unsignedBigInteger('orden_item_id')->nullable(false)->change();
        });
        DB::statement('ALTER TABLE envios_almacen DROP CONSTRAINT envios_almacen_origen_completo');
        Schema::table('envios_almacen', function (Blueprint $table) {
            $table->dropConstrainedForeignId('requerimiento_envio_id');
            $table->dropConstrainedForeignId('moneda_id');
            $table->dropColumn('incluye_igv');
            $table->unsignedBigInteger('orden_id')->nullable(false)->change();
        });
    }
};
