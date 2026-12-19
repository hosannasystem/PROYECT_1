<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Codificación para inventario (Almacén, paso 4), hoja «2.3 Botón de crear
 * codificación para inventario - digitar».
 *
 * El responsable del almacén elige un área y un requerimiento ya recibido y
 * escribe a mano un código por cada unidad que quiera codificar (2 PALANAS
 * → P001 y P002). Cada código:
 * - queda en `codificaciones_almacen` (requerimiento, área, material,
 *   ubicación de donde se tomó, quién; vigente o quitado);
 * - mueve 1 unidad en el stock con dos movimientos de origen «codificacion»:
 *   una salida de la fila sin código y una entrada con el código (su propia
 *   fila, que luego se mueve de ubicación y saldrá con vale por su código).
 * El código no se repite en el almacén (tampoco con los del inventario
 * inicial: eso lo revisa la aplicación con el almacén bloqueado).
 *
 * Además `movimientos_almacen.requerimiento_id`: el requerimiento con que
 * llegó lo recibido, para saber qué unidades son de cada requerimiento.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('movimientos_almacen', function (Blueprint $table) {
            $table->foreignId('requerimiento_id')->nullable()->constrained('requerimientos')->restrictOnDelete();
            $table->index(['almacen_id', 'requerimiento_id']);
        });
        DB::statement("UPDATE movimientos_almacen m SET requerimiento_id = e.requerimiento_id
            FROM envio_almacen_items i JOIN envios_almacen e ON e.id = i.envio_almacen_id
            WHERE m.origen = 'recepcion' AND i.id = m.envio_almacen_item_id");
        DB::statement("UPDATE movimientos_almacen m SET requerimiento_id = e.requerimiento_id
            FROM reingresos_almacen ri JOIN envio_almacen_items i ON i.id = ri.envio_almacen_item_id JOIN envios_almacen e ON e.id = i.envio_almacen_id
            WHERE m.origen = 'reingreso' AND ri.id = m.reingreso_almacen_id");

        Schema::create('codificaciones_almacen', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->foreignId('almacen_id')->constrained('almacenes')->restrictOnDelete();
            $table->foreignId('requerimiento_id')->constrained('requerimientos')->restrictOnDelete();
            $table->foreignId('area_id')->nullable()->constrained('areas')->restrictOnDelete();
            $table->foreignId('material_id')->nullable()->constrained('materiales')->restrictOnDelete();
            $table->string('descripcion', 300);
            $table->foreignId('unidad_medida_id')->constrained('unidades_medida')->restrictOnDelete();
            $table->string('codigo_inventario', 50);
            $table->string('ubicacion', 50)->nullable(); // de dónde se tomó la unidad
            $table->foreignId('empleado_id')->constrained('empleados')->restrictOnDelete();
            $table->string('empleado_nombre', 200);
            $table->string('estado', 10)->default('vigente');
            $table->timestamp('quitado_en')->nullable();
            $table->string('quitado_por', 200)->nullable();
            $table->timestamps();

            $table->index(['almacen_id', 'requerimiento_id']);
        });
        DB::statement("ALTER TABLE codificaciones_almacen ADD CONSTRAINT codificaciones_valores_validos
            CHECK (estado IN ('vigente', 'quitado') AND ((estado = 'quitado') = (quitado_en IS NOT NULL))
                AND codigo_inventario = UPPER(BTRIM(codigo_inventario)) AND codigo_inventario <> ''
                AND descripcion = BTRIM(descripcion) AND descripcion <> '')");
        DB::statement("CREATE UNIQUE INDEX codificaciones_codigo_unico ON codificaciones_almacen (almacen_id, codigo_inventario) WHERE estado = 'vigente'");

        Schema::table('movimientos_almacen', function (Blueprint $table) {
            $table->foreignId('codificacion_id')->nullable()->constrained('codificaciones_almacen')->restrictOnDelete();
        });

        DB::statement('ALTER TABLE movimientos_almacen DROP CONSTRAINT movimientos_almacen_valores_validos');
        DB::statement("ALTER TABLE movimientos_almacen ADD CONSTRAINT movimientos_almacen_valores_validos
            CHECK (cantidad > 0 AND tipo IN ('entrada', 'salida')
                AND origen IN ('recepcion', 'reingreso', 'ubicacion', 'inventario', 'codificacion')
                AND (origen <> 'recepcion' OR (envio_almacen_item_id IS NOT NULL AND reingreso_almacen_id IS NULL AND cambio_ubicacion_id IS NULL AND inventario_item_id IS NULL AND codificacion_id IS NULL AND tipo = 'entrada'))
                AND (origen <> 'reingreso' OR (reingreso_almacen_id IS NOT NULL AND envio_almacen_item_id IS NULL AND cambio_ubicacion_id IS NULL AND inventario_item_id IS NULL AND codificacion_id IS NULL AND tipo = 'entrada'))
                AND (origen <> 'ubicacion' OR (cambio_ubicacion_id IS NOT NULL AND envio_almacen_item_id IS NULL AND reingreso_almacen_id IS NULL AND inventario_item_id IS NULL AND codificacion_id IS NULL))
                AND (origen <> 'inventario' OR (inventario_item_id IS NOT NULL AND envio_almacen_item_id IS NULL AND reingreso_almacen_id IS NULL AND cambio_ubicacion_id IS NULL AND codificacion_id IS NULL AND tipo = 'entrada' AND codigo_inventario IS NOT NULL))
                AND (origen <> 'codificacion' OR (codificacion_id IS NOT NULL AND envio_almacen_item_id IS NULL AND reingreso_almacen_id IS NULL AND cambio_ubicacion_id IS NULL AND inventario_item_id IS NULL))
                AND (estado_material IS NULL OR estado_material IN ('nuevo', 'vencido', 'malogrado', 'usado', 'seminuevo'))
                AND (ubicacion IS NULL OR (ubicacion = UPPER(BTRIM(ubicacion)) AND ubicacion <> ''))
                AND (codigo_inventario IS NULL OR (codigo_inventario = UPPER(BTRIM(codigo_inventario)) AND codigo_inventario <> ''))
                AND descripcion = BTRIM(descripcion) AND descripcion <> '')");
    }

    public function down(): void
    {
        // Lo codificado vuelve a quedar sin código: se borran sus movimientos y los cambios de ubicación de esos códigos.
        DB::statement("DELETE FROM cambios_ubicacion_almacen cu USING codificaciones_almacen c
            WHERE cu.almacen_id = c.almacen_id AND cu.codigo_inventario = c.codigo_inventario");
        DB::statement("DELETE FROM movimientos_almacen WHERE origen = 'codificacion'");
        DB::statement('ALTER TABLE movimientos_almacen DROP CONSTRAINT movimientos_almacen_valores_validos');
        DB::statement("ALTER TABLE movimientos_almacen ADD CONSTRAINT movimientos_almacen_valores_validos
            CHECK (cantidad > 0 AND tipo IN ('entrada', 'salida')
                AND origen IN ('recepcion', 'reingreso', 'ubicacion', 'inventario')
                AND (origen <> 'recepcion' OR (envio_almacen_item_id IS NOT NULL AND reingreso_almacen_id IS NULL AND cambio_ubicacion_id IS NULL AND inventario_item_id IS NULL AND tipo = 'entrada'))
                AND (origen <> 'reingreso' OR (reingreso_almacen_id IS NOT NULL AND envio_almacen_item_id IS NULL AND cambio_ubicacion_id IS NULL AND inventario_item_id IS NULL AND tipo = 'entrada'))
                AND (origen <> 'ubicacion' OR (cambio_ubicacion_id IS NOT NULL AND envio_almacen_item_id IS NULL AND reingreso_almacen_id IS NULL AND inventario_item_id IS NULL))
                AND (origen <> 'inventario' OR (inventario_item_id IS NOT NULL AND envio_almacen_item_id IS NULL AND reingreso_almacen_id IS NULL AND cambio_ubicacion_id IS NULL AND tipo = 'entrada' AND codigo_inventario IS NOT NULL))
                AND (estado_material IS NULL OR estado_material IN ('nuevo', 'vencido', 'malogrado', 'usado', 'seminuevo'))
                AND (ubicacion IS NULL OR (ubicacion = UPPER(BTRIM(ubicacion)) AND ubicacion <> ''))
                AND (codigo_inventario IS NULL OR (codigo_inventario = UPPER(BTRIM(codigo_inventario)) AND codigo_inventario <> ''))
                AND descripcion = BTRIM(descripcion) AND descripcion <> '')");
        Schema::table('movimientos_almacen', function (Blueprint $table) {
            $table->dropConstrainedForeignId('codificacion_id');
        });
        Schema::dropIfExists('codificaciones_almacen');
        Schema::table('movimientos_almacen', function (Blueprint $table) {
            $table->dropIndex(['almacen_id', 'requerimiento_id']);
            $table->dropConstrainedForeignId('requerimiento_id');
        });
    }
};
