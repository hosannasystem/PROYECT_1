<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Inventario inicial desde Excel (Almacén, pasos 4-5-6), hoja «2.3 Importar
 * materiales desde Excel para inventario inicial».
 *
 * - `inventarios_almacen`: cada subida (almacén, número, fecha de subida que
 *   pone el sistema, archivo, quién). Se puede subir varias veces; una
 *   subida se anula completa mientras no se haya movido nada de ella.
 * - `inventario_almacen_items`: cada fila del Excel (descripción, cantidad,
 *   unidad, estado NUEVO/USADO/SEMINUEVO, condición OPERATIVO/INOPERATIVO/
 *   MALOGRADO, código de inventario libre, motivo, guía, referencia,
 *   ubicación). El código de inventario no se repite en el almacén (entre
 *   las filas vigentes).
 * - Cada fila entra al stock con un movimiento de origen «inventario» (sin
 *   área: en el stock se ve como «INVENTARIO INICIAL»). El movimiento y los
 *   cambios de ubicación llevan el código de inventario, que separa la fila
 *   del stock.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventarios_almacen', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->foreignId('almacen_id')->constrained('almacenes')->restrictOnDelete();
            $table->unsignedInteger('numero'); // 1, 2, 3… por almacén
            $table->date('fecha'); // fecha de subida (la pone el sistema)
            $table->string('archivo', 200)->nullable();
            $table->foreignId('empleado_id')->constrained('empleados')->restrictOnDelete();
            $table->string('empleado_nombre', 200);
            $table->string('estado', 10)->default('vigente');
            $table->timestamp('anulado_en')->nullable();
            $table->string('anulado_por', 200)->nullable();
            $table->timestamps();

            $table->unique(['almacen_id', 'numero']);
        });
        DB::statement("ALTER TABLE inventarios_almacen ADD CONSTRAINT inventarios_almacen_valores_validos
            CHECK (numero > 0 AND estado IN ('vigente', 'anulado')
                AND ((estado = 'anulado') = (anulado_en IS NOT NULL)))");

        Schema::create('inventario_almacen_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inventario_almacen_id')->constrained('inventarios_almacen')->cascadeOnDelete();
            $table->foreignId('almacen_id')->constrained('almacenes')->restrictOnDelete(); // copia, para el código único
            $table->unsignedInteger('item');
            $table->string('descripcion', 300);
            $table->decimal('cantidad', 14, 3);
            $table->foreignId('unidad_medida_id')->constrained('unidades_medida')->restrictOnDelete();
            $table->string('estado_material', 10);
            $table->string('condicion', 12);
            $table->string('codigo_inventario', 50);
            $table->string('motivo', 200)->nullable();
            $table->string('guia', 200)->nullable();
            $table->string('referencia', 200)->nullable();
            $table->string('ubicacion', 50)->nullable();
            $table->boolean('vigente')->default(true); // false si se anuló la subida
            $table->timestamps();

            $table->unique(['inventario_almacen_id', 'item']);
        });
        DB::statement("ALTER TABLE inventario_almacen_items ADD CONSTRAINT inventario_items_valores_validos
            CHECK (cantidad > 0 AND item > 0
                AND estado_material IN ('nuevo', 'usado', 'seminuevo')
                AND condicion IN ('operativo', 'inoperativo', 'malogrado')
                AND descripcion = BTRIM(descripcion) AND descripcion <> ''
                AND codigo_inventario = UPPER(BTRIM(codigo_inventario)) AND codigo_inventario <> ''
                AND (ubicacion IS NULL OR (ubicacion = UPPER(BTRIM(ubicacion)) AND ubicacion <> '')))");
        DB::statement('CREATE UNIQUE INDEX inventario_items_codigo_unico ON inventario_almacen_items (almacen_id, codigo_inventario) WHERE vigente');

        Schema::table('movimientos_almacen', function (Blueprint $table) {
            $table->foreignId('inventario_item_id')->nullable()->constrained('inventario_almacen_items')->restrictOnDelete();
            $table->string('codigo_inventario', 50)->nullable();
        });
        Schema::table('cambios_ubicacion_almacen', function (Blueprint $table) {
            $table->string('codigo_inventario', 50)->nullable();
        });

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
        DB::statement('CREATE UNIQUE INDEX movimientos_almacen_inventario_unico ON movimientos_almacen (inventario_item_id) WHERE inventario_item_id IS NOT NULL');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS movimientos_almacen_inventario_unico');
        // Lo que vino del inventario (y sus cambios de ubicación) sale del stock.
        DB::statement("DELETE FROM cambios_ubicacion_almacen WHERE codigo_inventario IS NOT NULL");
        DB::statement("DELETE FROM movimientos_almacen WHERE origen = 'inventario' OR codigo_inventario IS NOT NULL");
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
        Schema::table('cambios_ubicacion_almacen', function (Blueprint $table) {
            $table->dropColumn('codigo_inventario');
        });
        Schema::table('movimientos_almacen', function (Blueprint $table) {
            $table->dropConstrainedForeignId('inventario_item_id');
            $table->dropColumn('codigo_inventario');
        });
        Schema::dropIfExists('inventario_almacen_items');
        Schema::dropIfExists('inventarios_almacen');
    }
};
