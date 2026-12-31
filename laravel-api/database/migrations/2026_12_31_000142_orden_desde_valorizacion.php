<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Orden de servicio de una valorización de equipos que el proveedor aprobó.
 * No sale de un requerimiento: una orden tiene uno u otro origen. A lo más una
 * vigente por valorización. «ajustes» lleva la penalidad, las consideraciones
 * y el adelanto, para que el total sea el mismo que aprobó el proveedor.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            Schema::table('ordenes', function (Blueprint $table) {
                $table->foreignId('valorizacion_proveedor_id')->nullable()->constrained('valorizaciones_proveedor')->restrictOnDelete();
                $table->jsonb('ajustes')->nullable(); // [{ concepto, monto }] sin IGV
                $table->decimal('igv_pct', 5, 2)->nullable(); // el del contrato de alquiler
                $table->unsignedBigInteger('requerimiento_id')->nullable()->change();
                $table->unsignedBigInteger('requerimiento_envio_id')->nullable()->change();
            });
            DB::statement('ALTER TABLE ordenes ADD CONSTRAINT ordenes_origen_ok CHECK (
                (valorizacion_proveedor_id IS NULL AND requerimiento_id IS NOT NULL AND requerimiento_envio_id IS NOT NULL AND ajustes IS NULL AND igv_pct IS NULL)
                OR (valorizacion_proveedor_id IS NOT NULL AND requerimiento_id IS NULL AND requerimiento_envio_id IS NULL AND envio_almacen_id IS NULL AND proyecto_id IS NOT NULL
                    AND igv_pct IS NOT NULL AND ajustes IS NOT NULL AND jsonb_typeof(ajustes) = \'array\'))');
            DB::statement("CREATE UNIQUE INDEX ordenes_valorizacion_vigente ON ordenes (valorizacion_proveedor_id) WHERE estado <> 'anulada'");
            Schema::table('orden_items', function (Blueprint $table) {
                $table->string('unidad', 20)->nullable(); // si no es del catálogo (HM)
                $table->unsignedBigInteger('requerimiento_item_id')->nullable()->change();
                $table->unsignedBigInteger('requerimiento_item_asignacion_id')->nullable()->change();
                $table->unsignedBigInteger('unidad_medida_id')->nullable()->change();
            });
            DB::statement('ALTER TABLE orden_items ADD CONSTRAINT orden_items_origen_ok CHECK (
                (requerimiento_item_id IS NOT NULL AND requerimiento_item_asignacion_id IS NOT NULL AND unidad_medida_id IS NOT NULL AND unidad IS NULL)
                OR (requerimiento_item_id IS NULL AND requerimiento_item_asignacion_id IS NULL AND unidad_medida_id IS NULL AND unidad IS NOT NULL AND envio_almacen_item_id IS NULL))');
        });
    }

    /** Si ya hay órdenes de valorizaciones, no se deshace: la base lo rechaza y todo queda como estaba. */
    public function down(): void
    {
        DB::transaction(function () {
            DB::statement('ALTER TABLE orden_items DROP CONSTRAINT orden_items_origen_ok');
            Schema::table('orden_items', function (Blueprint $table) {
                $table->unsignedBigInteger('requerimiento_item_id')->nullable(false)->change();
                $table->unsignedBigInteger('requerimiento_item_asignacion_id')->nullable(false)->change();
                $table->unsignedBigInteger('unidad_medida_id')->nullable(false)->change();
                $table->dropColumn('unidad');
            });
            DB::statement('DROP INDEX ordenes_valorizacion_vigente');
            DB::statement('ALTER TABLE ordenes DROP CONSTRAINT ordenes_origen_ok');
            Schema::table('ordenes', function (Blueprint $table) {
                $table->unsignedBigInteger('requerimiento_id')->nullable(false)->change();
                $table->unsignedBigInteger('requerimiento_envio_id')->nullable(false)->change();
                $table->dropConstrainedForeignId('valorizacion_proveedor_id');
                $table->dropColumn(['ajustes', 'igv_pct']);
            });
        });
    }
};
