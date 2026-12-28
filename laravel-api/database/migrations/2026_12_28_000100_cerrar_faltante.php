<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * «Cerrar faltante» de una guía sin orden: el proveedor ya no mandará lo que
 * falta y Logística acepta una parte de lo recibido, con un motivo. Esa
 * cantidad es la que entra a la orden (0 = no se paga nada).
 */
return new class extends Migration
{
    private const REVISADOS = "'conforme', 'observado', 'reingreso_en_ruta'";

    public function up(): void
    {
        Schema::table('envio_almacen_items', function (Blueprint $table) {
            $table->decimal('cierre_cantidad', 14, 3)->nullable();
            $table->string('cierre_motivo', 300)->nullable();
            $table->timestampTz('cerrado_en')->nullable();
            $table->foreignId('cerrado_por')->nullable()->constrained('empleados')->restrictOnDelete();
        });
        $this->checks(self::REVISADOS.", 'cerrado'");
        DB::statement("ALTER TABLE envio_almacen_items ADD CONSTRAINT envio_almacen_items_cierre_completo CHECK (
            (estado = 'cerrado') = (cierre_cantidad IS NOT NULL) AND (cierre_cantidad IS NULL) = (cierre_motivo IS NULL)
            AND (cierre_cantidad IS NULL) = (cerrado_en IS NULL) AND (cierre_cantidad IS NULL) = (cerrado_por IS NULL)
            AND (cierre_cantidad IS NULL OR (cierre_cantidad >= 0 AND cierre_cantidad <= cantidad AND orden_item_id IS NULL)))");
    }

    /** Con faltantes cerrados no se puede volver atrás (la base lo rechaza). */
    public function down(): void
    {
        DB::statement('ALTER TABLE envio_almacen_items DROP CONSTRAINT envio_almacen_items_cierre_completo');
        $this->checks(self::REVISADOS);
        Schema::table('envio_almacen_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('cerrado_por');
            $table->dropColumn(['cierre_cantidad', 'cierre_motivo', 'cerrado_en']);
        });
    }

    /** Los estados válidos y los que exigen la recepción completa. */
    private function checks(string $revisados): void
    {
        DB::statement('ALTER TABLE envio_almacen_items DROP CONSTRAINT envio_almacen_items_valores_validos');
        DB::statement('ALTER TABLE envio_almacen_items DROP CONSTRAINT envio_almacen_items_recepcion_completa');
        DB::statement("ALTER TABLE envio_almacen_items ADD CONSTRAINT envio_almacen_items_valores_validos CHECK (
            cantidad > 0 AND estado IN ('por_enviar', 'en_ruta', $revisados, 'anulado')
            AND (cantidad_recibida IS NULL OR cantidad_recibida >= 0)
            AND (estado_material IS NULL OR estado_material IN ('nuevo', 'vencido', 'malogrado'))
            AND (resultado IS NULL OR resultado IN ('ok', 'faltante'))
            AND (ubicacion IS NULL OR (ubicacion = UPPER(BTRIM(ubicacion)) AND ubicacion <> ''))
            AND (comentario IS NULL OR (comentario = UPPER(BTRIM(comentario)) AND comentario <> '')))");
        DB::statement("ALTER TABLE envio_almacen_items ADD CONSTRAINT envio_almacen_items_recepcion_completa CHECK (
            (recibido_en IS NULL AND cantidad_recibida IS NULL AND fecha_ingreso IS NULL AND estado_material IS NULL AND resultado IS NULL
                AND recibido_por IS NULL AND ubicacion IS NULL AND comentario IS NULL AND estado IN ('por_enviar', 'en_ruta', 'anulado'))
            OR (recibido_en IS NOT NULL AND cantidad_recibida IS NOT NULL AND fecha_ingreso IS NOT NULL AND estado_material IS NOT NULL
                AND resultado IS NOT NULL AND recibido_por IS NOT NULL AND estado IN ($revisados)))");
    }
};
