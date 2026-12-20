<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Salida y entrada de material entre almacenes (hojas «Salida de material
 * entre almacenes» del almacenero de proyecto y «Entrada de material entre
 * almacenes» del almacenero de sede principal): la DEVOLUCIÓN de lo prestado.
 *
 * - `devoluciones_almacen`: lo que el almacenero de obra devuelve en un envío
 *   (número 0001-2026), del almacén que recibió el préstamo (origen) al que
 *   lo prestó (destino, fijo). Solo se devuelve lo que llegó por un
 *   movimiento entre almacenes.
 * - `devolucion_almacen_items`: cada material devuelto: la salida del
 *   préstamo de donde vino (traslado_salida_id), la fila del stock de la obra
 *   de donde sale (área, ubicación, código), cantidad, estado, condición,
 *   guía de salida (obra) y, al recibir, guía de ENTRADA (otra, la digita la
 *   sede), ubicación en el almacén de sede, conforme OK/OBSERVADO, agregar
 *   almacén y comentario. Camino: en_ruta → conforme | observado; la obra
 *   puede anular mientras está en ruta (el material vuelve a su stock).
 * - Movimientos de origen «devolucion»: salida en la obra al enviar; entrada
 *   en la sede SIN área («INVENTARIO INICIAL») al recibir con «agregar
 *   almacén»; o entrada de vuelta en la obra si se anula.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('devoluciones_almacen', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->unsignedSmallInteger('anio');
            $table->unsignedInteger('correlativo'); // 0001-2026
            $table->foreignId('almacen_origen_id')->constrained('almacenes')->restrictOnDelete();  // obra que devuelve
            $table->foreignId('almacen_destino_id')->constrained('almacenes')->restrictOnDelete(); // el que prestó
            $table->foreignId('empleado_id')->constrained('empleados')->restrictOnDelete();        // almacenero de obra
            $table->string('empleado_nombre', 200);
            $table->date('fecha_salida');
            $table->timestamps();

            $table->unique(['empresa_id', 'anio', 'correlativo']);
            $table->index('almacen_origen_id');
            $table->index('almacen_destino_id');
        });
        DB::statement('ALTER TABLE devoluciones_almacen ADD CONSTRAINT devoluciones_almacen_valores_validos
            CHECK (correlativo > 0 AND almacen_origen_id <> almacen_destino_id)');

        Schema::create('devolucion_almacen_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('devolucion_almacen_id')->constrained('devoluciones_almacen')->cascadeOnDelete();
            $table->unsignedSmallInteger('item');
            // El préstamo que se devuelve
            $table->foreignId('traslado_salida_id')->constrained('traslado_almacen_salidas')->restrictOnDelete();
            $table->foreignId('traslado_almacen_item_id')->constrained('traslado_almacen_items')->restrictOnDelete();
            $table->foreignId('material_id')->nullable()->constrained('materiales')->restrictOnDelete();
            $table->string('descripcion', 300);
            $table->foreignId('unidad_medida_id')->constrained('unidades_medida')->restrictOnDelete();
            // Fila del stock de la obra de donde sale
            $table->foreignId('area_id')->nullable()->constrained('areas')->restrictOnDelete();
            $table->string('ubicacion', 50)->nullable();
            $table->string('codigo_inventario', 50)->nullable();
            $table->decimal('cantidad', 14, 3);
            $table->string('estado_material', 10);
            $table->string('condicion', 12);
            $table->string('guias_compra', 200)->nullable();
            $table->string('guia_salida', 30);
            $table->string('estado', 10)->default('en_ruta');
            // Recepción en el almacén que prestó
            $table->string('guia_entrada', 30)->nullable();
            $table->decimal('cantidad_recibida', 14, 3)->nullable();
            $table->date('fecha_recepcion')->nullable();
            $table->string('ubicacion_sede', 50)->nullable(); // la que va al stock de la sede
            $table->boolean('agregar_almacen')->nullable();
            $table->string('comentario', 300)->nullable();
            $table->timestamp('recibido_en')->nullable();
            $table->foreignId('recibido_por')->nullable()->constrained('empleados')->restrictOnDelete();
            // Anulación (almacenero de obra, mientras está en ruta)
            $table->string('motivo_anulacion', 300)->nullable();
            $table->timestamp('anulado_en')->nullable();
            $table->timestamps();

            $table->unique(['devolucion_almacen_id', 'item']);
            $table->index('traslado_salida_id');
            $table->index('traslado_almacen_item_id');
            $table->index('estado');
        });
        $mayus = fn ($c) => "($c IS NULL OR ($c = UPPER(BTRIM($c)) AND $c <> ''))";
        DB::statement("ALTER TABLE devolucion_almacen_items ADD CONSTRAINT devolucion_items_valores_validos
            CHECK (cantidad > 0 AND item > 0
                AND estado IN ('en_ruta', 'conforme', 'observado', 'anulado')
                AND estado_material IN ('nuevo', 'seminuevo', 'usado', 'vencido', 'malogrado')
                AND condicion IN ('operativo', 'inoperativo', 'malogrado')
                AND descripcion = BTRIM(descripcion) AND descripcion <> ''
                AND (cantidad_recibida IS NULL OR (cantidad_recibida >= 0 AND cantidad_recibida <= cantidad))
                AND guia_salida = UPPER(BTRIM(guia_salida)) AND guia_salida <> ''
                AND {$mayus('guia_entrada')} AND {$mayus('ubicacion')} AND {$mayus('codigo_inventario')}
                AND {$mayus('ubicacion_sede')} AND {$mayus('comentario')} AND {$mayus('motivo_anulacion')})");
        // Cada estado con sus datos completos.
        DB::statement("ALTER TABLE devolucion_almacen_items ADD CONSTRAINT devolucion_items_estado_completo
            CHECK (((estado IN ('conforme', 'observado')) = (recibido_en IS NOT NULL AND cantidad_recibida IS NOT NULL AND guia_entrada IS NOT NULL
                        AND fecha_recepcion IS NOT NULL AND agregar_almacen IS NOT NULL AND recibido_por IS NOT NULL))
                AND ((estado = 'anulado') = (anulado_en IS NOT NULL AND motivo_anulacion IS NOT NULL)))");

        Schema::table('movimientos_almacen', function (Blueprint $table) {
            $table->foreignId('devolucion_item_id')->nullable()->constrained('devolucion_almacen_items')->restrictOnDelete();
        });
        // Una salida (al enviar) y una entrada (en la sede al recibir, o en la obra al anular) por ítem.
        DB::statement('CREATE UNIQUE INDEX movimientos_almacen_devolucion_tipo ON movimientos_almacen (devolucion_item_id, tipo) WHERE devolucion_item_id IS NOT NULL');
        $this->restriccion(true);
    }

    public function down(): void
    {
        DB::statement("DELETE FROM movimientos_almacen WHERE origen = 'devolucion'");
        $this->restriccion(false);
        DB::statement('DROP INDEX IF EXISTS movimientos_almacen_devolucion_tipo');
        Schema::table('movimientos_almacen', function (Blueprint $table) {
            $table->dropConstrainedForeignId('devolucion_item_id');
        });
        Schema::dropIfExists('devolucion_almacen_items');
        Schema::dropIfExists('devoluciones_almacen');
    }

    /** Regla de los orígenes de movimientos_almacen, con o sin «devolucion». */
    private function restriccion(bool $conDevolucion): void
    {
        // Cada origen lleva solo su propia referencia.
        $refs = ['envio_almacen_item_id', 'reingreso_almacen_id', 'cambio_ubicacion_id', 'inventario_item_id', 'codificacion_id', 'traslado_salida_id'];
        if ($conDevolucion) {
            $refs[] = 'devolucion_item_id';
        }
        $solo = function (string $ref) use ($refs) {
            $otras = array_map(fn ($r) => "$r IS NULL", array_values(array_diff($refs, [$ref])));

            return "$ref IS NOT NULL AND ".implode(' AND ', $otras);
        };
        $origenes = "'recepcion', 'reingreso', 'ubicacion', 'inventario', 'codificacion', 'traslado'".($conDevolucion ? ", 'devolucion'" : '');
        $devolucion = $conDevolucion ? "AND (origen <> 'devolucion' OR ({$solo('devolucion_item_id')}))" : '';
        DB::statement('ALTER TABLE movimientos_almacen DROP CONSTRAINT movimientos_almacen_valores_validos');
        DB::statement("ALTER TABLE movimientos_almacen ADD CONSTRAINT movimientos_almacen_valores_validos
            CHECK (cantidad > 0 AND tipo IN ('entrada', 'salida')
                AND origen IN ($origenes)
                AND (origen <> 'recepcion' OR ({$solo('envio_almacen_item_id')} AND tipo = 'entrada'))
                AND (origen <> 'reingreso' OR ({$solo('reingreso_almacen_id')} AND tipo = 'entrada'))
                AND (origen <> 'ubicacion' OR ({$solo('cambio_ubicacion_id')}))
                AND (origen <> 'inventario' OR ({$solo('inventario_item_id')} AND tipo = 'entrada' AND codigo_inventario IS NOT NULL))
                AND (origen <> 'codificacion' OR ({$solo('codificacion_id')}))
                AND (origen <> 'traslado' OR ({$solo('traslado_salida_id')}))
                $devolucion
                AND (estado_material IS NULL OR estado_material IN ('nuevo', 'vencido', 'malogrado', 'usado', 'seminuevo'))
                AND (ubicacion IS NULL OR (ubicacion = UPPER(BTRIM(ubicacion)) AND ubicacion <> ''))
                AND (codigo_inventario IS NULL OR (codigo_inventario = UPPER(BTRIM(codigo_inventario)) AND codigo_inventario <> ''))
                AND descripcion = BTRIM(descripcion) AND descripcion <> '')");
    }
};
