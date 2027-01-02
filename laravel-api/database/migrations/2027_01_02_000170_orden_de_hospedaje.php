<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Orden de servicio de una valorización de hospedaje que el proveedor
 * aprobó (una vigente por valorización) y a qué gasto general va en cada obra.
 */
return new class extends Migration
{
    private const DE_REQUERIMIENTO = 'requerimiento_id IS NOT NULL AND requerimiento_envio_id IS NOT NULL AND ajustes IS NULL AND igv_pct IS NULL';

    private const DE_VALORIZACION = "requerimiento_id IS NULL AND requerimiento_envio_id IS NULL AND envio_almacen_id IS NULL AND proyecto_id IS NOT NULL
        AND igv_pct IS NOT NULL AND ajustes IS NOT NULL AND jsonb_typeof(ajustes) = 'array'";

    public function up(): void
    {
        DB::transaction(function () {
            Schema::table('ordenes', fn (Blueprint $t) => $t->foreignId('valorizacion_hospedaje_id')->nullable()->constrained('valorizaciones_hospedaje')->restrictOnDelete());
            DB::statement('ALTER TABLE ordenes DROP CONSTRAINT ordenes_origen_ok');
            DB::statement('ALTER TABLE ordenes ADD CONSTRAINT ordenes_origen_ok CHECK ((num_nonnulls(valorizacion_proveedor_id, valorizacion_alimentacion_id, valorizacion_hospedaje_id) = 0 AND '.self::DE_REQUERIMIENTO.')
                OR (num_nonnulls(valorizacion_proveedor_id, valorizacion_alimentacion_id, valorizacion_hospedaje_id) = 1 AND '.self::DE_VALORIZACION.'))');
            DB::statement("CREATE UNIQUE INDEX ordenes_hospedaje_vigente ON ordenes (valorizacion_hospedaje_id) WHERE estado <> 'anulada'");

            // Sin elegir, va a la única línea cuyo nombre habla de hospedaje.
            Schema::create('hospedaje_gastos', function (Blueprint $t) {
                $t->foreignId('proyecto_id')->primary()->constrained('proyectos')->cascadeOnDelete();
                $t->foreignId('presupuesto_gasto_id')->constrained('presupuesto_gastos')->cascadeOnDelete();
                $t->string('actualizado_nombre', 200);
                $t->timestamps();
            });
        });
    }

    /** Si ya hay órdenes de hospedaje, no se deshace: la base lo rechaza y todo queda como estaba. */
    public function down(): void
    {
        DB::transaction(function () {
            Schema::dropIfExists('hospedaje_gastos');
            DB::statement('DROP INDEX ordenes_hospedaje_vigente');
            DB::statement('ALTER TABLE ordenes DROP CONSTRAINT ordenes_origen_ok');
            DB::statement('ALTER TABLE ordenes ADD CONSTRAINT ordenes_origen_ok CHECK ((num_nonnulls(valorizacion_proveedor_id, valorizacion_alimentacion_id) = 0 AND '.self::DE_REQUERIMIENTO.')
                OR (num_nonnulls(valorizacion_proveedor_id, valorizacion_alimentacion_id) = 1 AND '.self::DE_VALORIZACION.'))');
            Schema::table('ordenes', fn (Blueprint $t) => $t->dropConstrainedForeignId('valorizacion_hospedaje_id'));
        });
    }
};
