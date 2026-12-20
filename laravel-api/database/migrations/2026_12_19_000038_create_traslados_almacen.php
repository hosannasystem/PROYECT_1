<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Movimiento entre almacenes (hojas «Parte de logístico», «Parte de
 * almacenero de sede principal / de obra», «Pantalla de envío» y
 * «Pantalla de recepción - Otros ingresos de material»).
 *
 * - `traslados_almacen`: la solicitud del logístico (número 0001-2026,
 *   almacén de origen → almacén de destino). Solo el logístico la crea.
 * - `traslado_almacen_items`: cada material pedido, con su requerimiento de
 *   referencia (y su ítem), el área (la del requerimiento), la cantidad y
 *   su camino: solicitado → aprobado | rechazado (motivo) → en_ruta (guía y
 *   fecha de salida) → conforme | observado. El logístico puede anular
 *   mientras no salió. «Tiempo de uso» es solo un dato (préstamo sin
 *   regreso automático).
 * - `traslado_almacen_salidas`: de qué filas del stock de origen sale lo
 *   enviado (área, ubicación, código de inventario), con su estado y
 *   condición y las guías de la compra. Cada salida mueve el stock con una
 *   salida en el origen y, al recibirse con «agregar almacén», una entrada
 *   en el destino (movimientos de origen «traslado»).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('traslados_almacen', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->unsignedSmallInteger('anio');
            $table->unsignedInteger('correlativo'); // 0001-2026
            $table->foreignId('almacen_origen_id')->constrained('almacenes')->restrictOnDelete();
            $table->foreignId('almacen_destino_id')->constrained('almacenes')->restrictOnDelete();
            $table->foreignId('empleado_id')->constrained('empleados')->restrictOnDelete(); // logístico
            $table->string('empleado_nombre', 200);
            $table->timestamps();

            $table->unique(['empresa_id', 'anio', 'correlativo']);
            $table->index('almacen_origen_id');
            $table->index('almacen_destino_id');
        });
        DB::statement('ALTER TABLE traslados_almacen ADD CONSTRAINT traslados_almacen_valores_validos
            CHECK (correlativo > 0 AND almacen_origen_id <> almacen_destino_id)');

        Schema::create('traslado_almacen_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('traslado_almacen_id')->constrained('traslados_almacen')->cascadeOnDelete();
            $table->unsignedSmallInteger('item');
            $table->foreignId('requerimiento_id')->constrained('requerimientos')->restrictOnDelete();
            $table->foreignId('requerimiento_item_id')->constrained('requerimiento_items')->restrictOnDelete();
            $table->foreignId('area_id')->constrained('areas')->restrictOnDelete(); // la del requerimiento
            $table->foreignId('material_id')->nullable()->constrained('materiales')->restrictOnDelete();
            $table->string('descripcion', 300);
            $table->foreignId('unidad_medida_id')->constrained('unidades_medida')->restrictOnDelete();
            $table->decimal('cantidad', 14, 3);
            $table->string('estado', 10)->default('solicitado');
            // Aprobación del responsable del almacén de origen
            $table->string('tiempo_uso', 300)->nullable();
            $table->string('motivo_rechazo', 300)->nullable();
            $table->timestamp('revisado_en')->nullable();
            $table->foreignId('revisado_por')->nullable()->constrained('empleados')->restrictOnDelete();
            $table->string('revisado_nombre', 200)->nullable();
            // Envío
            $table->string('guia', 30)->nullable();
            $table->date('fecha_salida')->nullable();
            $table->timestamp('enviado_en')->nullable();
            $table->foreignId('enviado_por')->nullable()->constrained('empleados')->restrictOnDelete();
            // Recepción en el almacén de destino
            $table->decimal('cantidad_recibida', 14, 3)->nullable();
            $table->date('fecha_recepcion')->nullable();
            $table->string('ubicacion', 50)->nullable();            // la que va al stock
            $table->string('ubicacion_ingresante', 50)->nullable(); // dato informativo
            $table->boolean('agregar_almacen')->nullable();
            $table->string('comentario', 300)->nullable();
            $table->timestamp('recibido_en')->nullable();
            $table->foreignId('recibido_por')->nullable()->constrained('empleados')->restrictOnDelete();
            // Anulación (logístico, antes de que salga)
            $table->string('motivo_anulacion', 300)->nullable();
            $table->timestamp('anulado_en')->nullable();
            $table->timestamps();

            $table->unique(['traslado_almacen_id', 'item']);
            $table->index('requerimiento_item_id');
            $table->index('estado');
        });
        $mayus = fn ($c) => "($c IS NULL OR ($c = UPPER(BTRIM($c)) AND $c <> ''))";
        DB::statement("ALTER TABLE traslado_almacen_items ADD CONSTRAINT traslado_items_valores_validos
            CHECK (cantidad > 0 AND item > 0
                AND estado IN ('solicitado', 'aprobado', 'rechazado', 'en_ruta', 'conforme', 'observado', 'anulado')
                AND descripcion = BTRIM(descripcion) AND descripcion <> ''
                AND (cantidad_recibida IS NULL OR (cantidad_recibida >= 0 AND cantidad_recibida <= cantidad))
                AND {$mayus('tiempo_uso')} AND {$mayus('motivo_rechazo')} AND {$mayus('guia')}
                AND {$mayus('ubicacion')} AND {$mayus('ubicacion_ingresante')} AND {$mayus('comentario')}
                AND {$mayus('motivo_anulacion')})");
        // Cada estado con sus datos completos.
        DB::statement("ALTER TABLE traslado_almacen_items ADD CONSTRAINT traslado_items_estado_completo
            CHECK ((estado IN ('solicitado', 'anulado') OR revisado_en IS NOT NULL)
                AND (estado <> 'rechazado' OR motivo_rechazo IS NOT NULL)
                AND ((estado IN ('en_ruta', 'conforme', 'observado')) = (enviado_en IS NOT NULL AND guia IS NOT NULL AND fecha_salida IS NOT NULL))
                AND ((estado IN ('conforme', 'observado')) = (recibido_en IS NOT NULL AND cantidad_recibida IS NOT NULL
                        AND fecha_recepcion IS NOT NULL AND agregar_almacen IS NOT NULL AND recibido_por IS NOT NULL))
                AND ((estado = 'anulado') = (anulado_en IS NOT NULL AND motivo_anulacion IS NOT NULL)))");

        Schema::create('traslado_almacen_salidas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('traslado_almacen_item_id')->constrained('traslado_almacen_items')->cascadeOnDelete();
            // Fila del stock de origen de donde sale
            $table->foreignId('area_id')->nullable()->constrained('areas')->restrictOnDelete();
            $table->string('ubicacion', 50)->nullable();
            $table->string('codigo_inventario', 50)->nullable();
            $table->decimal('cantidad', 14, 3);
            $table->string('estado_material', 10);
            $table->string('condicion', 12);
            $table->string('guias', 200)->nullable(); // guías de la compra con que llegó
            $table->decimal('cantidad_recibida', 14, 3)->nullable(); // lo que entró al destino
            $table->timestamps();

            $table->index('traslado_almacen_item_id');
        });
        DB::statement("ALTER TABLE traslado_almacen_salidas ADD CONSTRAINT traslado_salidas_valores_validos
            CHECK (cantidad > 0
                AND (cantidad_recibida IS NULL OR (cantidad_recibida >= 0 AND cantidad_recibida <= cantidad))
                AND estado_material IN ('nuevo', 'seminuevo', 'usado', 'vencido', 'malogrado')
                AND condicion IN ('operativo', 'inoperativo', 'malogrado')
                AND {$mayus('ubicacion')} AND {$mayus('codigo_inventario')})");

        // Movimientos de stock del traslado: una salida en el origen y, si se agrega, una entrada en el destino.
        Schema::table('movimientos_almacen', function (Blueprint $table) {
            $table->foreignId('traslado_salida_id')->nullable()->constrained('traslado_almacen_salidas')->restrictOnDelete();
        });
        DB::statement('CREATE UNIQUE INDEX movimientos_almacen_traslado_tipo ON movimientos_almacen (traslado_salida_id, tipo) WHERE traslado_salida_id IS NOT NULL');
        $this->restriccion(true);
    }

    public function down(): void
    {
        DB::statement("DELETE FROM movimientos_almacen WHERE origen = 'traslado'");
        $this->restriccion(false);
        DB::statement('DROP INDEX IF EXISTS movimientos_almacen_traslado_tipo');
        Schema::table('movimientos_almacen', function (Blueprint $table) {
            $table->dropConstrainedForeignId('traslado_salida_id');
        });
        Schema::dropIfExists('traslado_almacen_salidas');
        Schema::dropIfExists('traslado_almacen_items');
        Schema::dropIfExists('traslados_almacen');
    }

    /** Regla de los orígenes de movimientos_almacen, con o sin «traslado». */
    private function restriccion(bool $conTraslado): void
    {
        $t = $conTraslado ? ' AND traslado_salida_id IS NULL' : '';
        $origenes = "'recepcion', 'reingreso', 'ubicacion', 'inventario', 'codificacion'".($conTraslado ? ", 'traslado'" : '');
        $traslado = $conTraslado
            ? "AND (origen <> 'traslado' OR (traslado_salida_id IS NOT NULL AND envio_almacen_item_id IS NULL AND reingreso_almacen_id IS NULL AND cambio_ubicacion_id IS NULL AND inventario_item_id IS NULL AND codificacion_id IS NULL))"
            : '';
        DB::statement('ALTER TABLE movimientos_almacen DROP CONSTRAINT movimientos_almacen_valores_validos');
        DB::statement("ALTER TABLE movimientos_almacen ADD CONSTRAINT movimientos_almacen_valores_validos
            CHECK (cantidad > 0 AND tipo IN ('entrada', 'salida')
                AND origen IN ($origenes)
                AND (origen <> 'recepcion' OR (envio_almacen_item_id IS NOT NULL AND reingreso_almacen_id IS NULL AND cambio_ubicacion_id IS NULL AND inventario_item_id IS NULL AND codificacion_id IS NULL$t AND tipo = 'entrada'))
                AND (origen <> 'reingreso' OR (reingreso_almacen_id IS NOT NULL AND envio_almacen_item_id IS NULL AND cambio_ubicacion_id IS NULL AND inventario_item_id IS NULL AND codificacion_id IS NULL$t AND tipo = 'entrada'))
                AND (origen <> 'ubicacion' OR (cambio_ubicacion_id IS NOT NULL AND envio_almacen_item_id IS NULL AND reingreso_almacen_id IS NULL AND inventario_item_id IS NULL AND codificacion_id IS NULL$t))
                AND (origen <> 'inventario' OR (inventario_item_id IS NOT NULL AND envio_almacen_item_id IS NULL AND reingreso_almacen_id IS NULL AND cambio_ubicacion_id IS NULL AND codificacion_id IS NULL$t AND tipo = 'entrada' AND codigo_inventario IS NOT NULL))
                AND (origen <> 'codificacion' OR (codificacion_id IS NOT NULL AND envio_almacen_item_id IS NULL AND reingreso_almacen_id IS NULL AND cambio_ubicacion_id IS NULL AND inventario_item_id IS NULL$t))
                $traslado
                AND (estado_material IS NULL OR estado_material IN ('nuevo', 'vencido', 'malogrado', 'usado', 'seminuevo'))
                AND (ubicacion IS NULL OR (ubicacion = UPPER(BTRIM(ubicacion)) AND ubicacion <> ''))
                AND (codigo_inventario IS NULL OR (codigo_inventario = UPPER(BTRIM(codigo_inventario)) AND codigo_inventario <> ''))
                AND descripcion = BTRIM(descripcion) AND descripcion <> '')");
    }
};
