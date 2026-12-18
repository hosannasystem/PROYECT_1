<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Stock de materiales (Almacén, paso 3), hoja «2.3 Ver stock de materiales».
 *
 * Cada fila del stock es material + área que lo pidió + ubicación (R1…),
 * con las guías con que llegó. Para eso:
 * - `movimientos_almacen` guarda el área (del requerimiento) y la guía;
 * - `cambios_ubicacion_almacen`: el historial de «Actualizar ubicación»
 *   (fecha, de → a, cantidad, quién). Cada cambio mueve el stock con dos
 *   movimientos de origen «ubicacion»: una salida de la ubicación anterior
 *   y una entrada en la nueva (se puede mover solo una parte).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cambios_ubicacion_almacen', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->foreignId('almacen_id')->constrained('almacenes')->restrictOnDelete();
            // La fila del stock que se movió (material del catálogo o escrito a mano).
            $table->foreignId('material_id')->nullable()->constrained('materiales')->restrictOnDelete();
            $table->string('descripcion', 300);
            $table->foreignId('unidad_medida_id')->constrained('unidades_medida')->restrictOnDelete();
            $table->foreignId('area_id')->nullable()->constrained('areas')->restrictOnDelete();
            $table->string('desde', 50)->nullable(); // null = estaba sin ubicación
            $table->string('hasta', 50);
            $table->decimal('cantidad', 14, 3);
            // Quién lo hizo (el responsable del almacén), con copia del nombre.
            $table->foreignId('empleado_id')->constrained('empleados')->restrictOnDelete();
            $table->string('empleado_nombre', 200);
            $table->timestamps();

            $table->index(['almacen_id', 'created_at']);
        });
        DB::statement("ALTER TABLE cambios_ubicacion_almacen ADD CONSTRAINT cambios_ubicacion_valores_validos
            CHECK (cantidad > 0
                AND hasta = UPPER(BTRIM(hasta)) AND hasta <> ''
                AND (desde IS NULL OR (desde = UPPER(BTRIM(desde)) AND desde <> ''))
                AND desde IS DISTINCT FROM hasta)");

        Schema::table('movimientos_almacen', function (Blueprint $table) {
            $table->foreignId('area_id')->nullable()->constrained('areas')->restrictOnDelete();
            $table->string('guia', 200)->nullable(); // guía(s) con que llegó, ej. «EG07-2»
            $table->foreignId('cambio_ubicacion_id')->nullable()->constrained('cambios_ubicacion_almacen')->cascadeOnDelete();
            $table->index(['almacen_id', 'area_id']);
        });

        // Lo que ya entró: área del requerimiento y guía del envío o del reingreso.
        DB::statement("UPDATE movimientos_almacen m SET area_id = r.area_id, guia = e.guia_serie || '-' || e.guia_numero
            FROM envio_almacen_items i JOIN envios_almacen e ON e.id = i.envio_almacen_id JOIN requerimientos r ON r.id = e.requerimiento_id
            WHERE m.origen = 'recepcion' AND i.id = m.envio_almacen_item_id");
        DB::statement("UPDATE movimientos_almacen m SET area_id = r.area_id, guia = ri.guia
            FROM reingresos_almacen ri JOIN envio_almacen_items i ON i.id = ri.envio_almacen_item_id
                JOIN envios_almacen e ON e.id = i.envio_almacen_id JOIN requerimientos r ON r.id = e.requerimiento_id
            WHERE m.origen = 'reingreso' AND ri.id = m.reingreso_almacen_id");
        // Ubicación en MAYÚSCULAS y sin espacios sobrantes; vacía = sin ubicación.
        DB::statement("UPDATE movimientos_almacen SET ubicacion = NULLIF(UPPER(BTRIM(ubicacion)), '') WHERE ubicacion IS NOT NULL");

        DB::statement('ALTER TABLE movimientos_almacen DROP CONSTRAINT movimientos_almacen_valores_validos');
        DB::statement("ALTER TABLE movimientos_almacen ADD CONSTRAINT movimientos_almacen_valores_validos
            CHECK (cantidad > 0 AND tipo IN ('entrada', 'salida')
                AND origen IN ('recepcion', 'reingreso', 'ubicacion')
                AND (origen <> 'recepcion' OR (envio_almacen_item_id IS NOT NULL AND reingreso_almacen_id IS NULL AND cambio_ubicacion_id IS NULL AND tipo = 'entrada'))
                AND (origen <> 'reingreso' OR (reingreso_almacen_id IS NOT NULL AND envio_almacen_item_id IS NULL AND cambio_ubicacion_id IS NULL AND tipo = 'entrada'))
                AND (origen <> 'ubicacion' OR (cambio_ubicacion_id IS NOT NULL AND envio_almacen_item_id IS NULL AND reingreso_almacen_id IS NULL))
                AND (estado_material IS NULL OR estado_material IN ('nuevo', 'vencido', 'malogrado'))
                AND (ubicacion IS NULL OR (ubicacion = UPPER(BTRIM(ubicacion)) AND ubicacion <> ''))
                AND descripcion = BTRIM(descripcion) AND descripcion <> '')");
        // Un cambio de ubicación = exactamente una salida y una entrada.
        DB::statement('CREATE UNIQUE INDEX movimientos_almacen_cambio_tipo ON movimientos_almacen (cambio_ubicacion_id, tipo) WHERE cambio_ubicacion_id IS NOT NULL');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS movimientos_almacen_cambio_tipo');
        DB::statement("DELETE FROM movimientos_almacen WHERE origen = 'ubicacion'");
        DB::statement('ALTER TABLE movimientos_almacen DROP CONSTRAINT movimientos_almacen_valores_validos');
        DB::statement("ALTER TABLE movimientos_almacen ADD CONSTRAINT movimientos_almacen_valores_validos
            CHECK (cantidad > 0 AND tipo IN ('entrada', 'salida')
                AND origen IN ('recepcion', 'reingreso')
                AND (origen <> 'recepcion' OR (envio_almacen_item_id IS NOT NULL AND reingreso_almacen_id IS NULL AND tipo = 'entrada'))
                AND (origen <> 'reingreso' OR (reingreso_almacen_id IS NOT NULL AND envio_almacen_item_id IS NULL AND tipo = 'entrada'))
                AND (estado_material IS NULL OR estado_material IN ('nuevo', 'vencido', 'malogrado'))
                AND descripcion = BTRIM(descripcion) AND descripcion <> '')");
        Schema::table('movimientos_almacen', function (Blueprint $table) {
            $table->dropIndex(['almacen_id', 'area_id']);
            $table->dropConstrainedForeignId('cambio_ubicacion_id');
            $table->dropConstrainedForeignId('area_id');
            $table->dropColumn('guia');
        });
        Schema::dropIfExists('cambios_ubicacion_almacen');
    }
};
