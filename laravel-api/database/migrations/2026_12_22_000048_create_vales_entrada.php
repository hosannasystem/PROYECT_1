<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Vales, fase 11: VALE DE ENTRADA (devolución de lo que salió con un vale de
 * salida RETORNABLE).
 *
 * - vales_entrada: lo pide el ÁREA que hizo el vale de salida (el digitador
 *   solo lo guarda). Número propio (correlativo por proyecto y año) al
 *   SOLICITAR; copia la versión/fecha del formato y el área que autoriza
 *   según el «Flujo de vales» (tipo entrada). PARCIAL o TOTAL lo calcula el
 *   sistema al solicitar (TOTAL = con esto ya no queda nada por devolver).
 * - vale_entrada_items: cada fila = lo que devuelve UN trabajador de un ítem
 *   del vale de salida. El almacenero, al recibir, anota cuánto llegó, el
 *   estado de ingreso (nuevo, usado…), la condición (operativo, inoperativo,
 *   malogrado), la ubicación y un comentario. Lo recibido vuelve al stock
 *   (movimiento «vale_entrada»); si no está operativo queda bloqueado
 *   (no se entrega con otro vale).
 * - vale_salida_items.reposicion_de_id: REPOSICIÓN. Si la herramienta volvió
 *   malograda o inoperativa, el almacenero agrega en el MISMO vale de salida
 *   otra (otro código), con referencia al ítem del vale de entrada.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vales_entrada', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas');
            $table->foreignId('proyecto_id')->constrained('proyectos');
            $table->foreignId('almacen_id')->constrained('almacenes');
            $table->foreignId('vale_salida_id')->constrained('vales_salida');
            $table->foreignId('area_id')->constrained('areas');
            $table->foreignId('empleado_id')->constrained('empleados');
            $table->string('solicitante_nombre', 200);
            $table->foreignId('creado_por')->constrained('empleados');
            $table->string('digitado_por_nombre', 200)->nullable();
            $table->string('tipo', 10)->nullable();
            $table->string('estado', 20)->default('borrador');
            $table->smallInteger('anio')->nullable();
            $table->integer('correlativo')->nullable();
            $table->string('formato_version', 10)->nullable();
            $table->date('formato_fecha')->nullable();
            $table->foreignId('autoriza_area_id')->nullable()->constrained('areas');
            $table->string('observaciones', 300)->nullable();
            $table->timestamp('solicitado_en')->nullable();
            $table->foreignId('autorizado_por')->nullable()->constrained('empleados');
            $table->string('autorizado_nombre', 200)->nullable();
            $table->timestamp('autorizado_en')->nullable();
            $table->foreignId('rechazado_por')->nullable()->constrained('empleados');
            $table->string('rechazado_nombre', 200)->nullable();
            $table->timestamp('rechazado_en')->nullable();
            $table->string('motivo_rechazo', 300)->nullable();
            $table->foreignId('anulado_por')->nullable()->constrained('empleados');
            $table->string('anulado_nombre', 200)->nullable();
            $table->timestamp('anulado_en')->nullable();
            $table->string('motivo_anulacion', 300)->nullable();
            // Recepción del almacenero (fecha de devolución = el día que recibe).
            $table->foreignId('recibido_por')->nullable()->constrained('empleados');
            $table->string('recibido_nombre', 200)->nullable();
            $table->timestamp('recibido_en')->nullable();
            $table->date('fecha_devolucion')->nullable();
            $table->string('observaciones_almacen', 300)->nullable();
            $table->timestamps();
            $table->unique(['proyecto_id', 'anio', 'correlativo'], 'vales_entrada_numero_unico');
            $table->index(['almacen_id', 'estado']);
            $table->index(['area_id', 'proyecto_id']);
            $table->index('vale_salida_id');
        });
        DB::statement("ALTER TABLE vales_entrada ADD CONSTRAINT vales_entrada_valores_validos CHECK (
            estado IN ('borrador', 'por_autorizar', 'por_recibir', 'recibido', 'rechazado', 'anulado')
            AND (tipo IS NULL OR tipo IN ('parcial', 'total'))
            AND ((estado = 'borrador') = (correlativo IS NULL))
            AND ((correlativo IS NULL) = (anio IS NULL))
            AND ((correlativo IS NULL) = (solicitado_en IS NULL))
            AND ((correlativo IS NULL) = (tipo IS NULL))
            AND (correlativo IS NULL OR correlativo >= 1)
            AND (estado <> 'por_autorizar' OR autoriza_area_id IS NOT NULL)
            AND (estado <> 'rechazado' OR (motivo_rechazo IS NOT NULL AND rechazado_en IS NOT NULL))
            AND (estado <> 'anulado' OR (motivo_anulacion IS NOT NULL AND anulado_en IS NOT NULL))
            AND ((estado = 'recibido') = (recibido_en IS NOT NULL))
            AND ((recibido_en IS NULL) = (fecha_devolucion IS NULL))
            AND (observaciones IS NULL OR (observaciones = UPPER(btrim(observaciones)) AND observaciones <> ''))
            AND (observaciones_almacen IS NULL OR (observaciones_almacen = UPPER(btrim(observaciones_almacen)) AND observaciones_almacen <> ''))
        )");

        Schema::create('vale_entrada_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vale_entrada_id')->constrained('vales_entrada')->cascadeOnDelete();
            $table->smallInteger('item');
            $table->foreignId('vale_salida_item_id')->constrained('vale_salida_items');
            $table->foreignId('vale_salida_responsable_id')->constrained('vale_salida_responsables');
            $table->string('trabajador_codigo', 20);
            $table->string('trabajador_nombre', 200);
            $table->decimal('cantidad', 14, 3);
            $table->string('comentario', 300)->nullable();
            // Lo que anota el almacenero al recibir.
            $table->decimal('cantidad_recibida', 14, 3)->nullable();
            $table->string('estado_material', 10)->nullable();
            $table->string('condicion', 12)->nullable();
            $table->string('ubicacion', 50)->nullable();
            $table->string('comentario_almacen', 300)->nullable();
            $table->timestamps();
            $table->unique(['vale_entrada_id', 'item']);
            $table->unique(['vale_entrada_id', 'vale_salida_responsable_id'], 'vale_entrada_responsable_unico');
            $table->index('vale_salida_responsable_id');
        });
        DB::statement("ALTER TABLE vale_entrada_items ADD CONSTRAINT vale_entrada_items_valores_validos CHECK (
            item >= 1 AND cantidad > 0
            AND (cantidad_recibida IS NULL OR (cantidad_recibida >= 0 AND cantidad_recibida <= cantidad))
            AND (estado_material IS NULL OR estado_material IN ('nuevo', 'seminuevo', 'usado', 'vencido', 'malogrado'))
            AND (condicion IS NULL OR condicion IN ('operativo', 'inoperativo', 'malogrado'))
            AND ((estado_material IS NULL) = (condicion IS NULL))
            AND (cantidad_recibida IS NOT NULL OR condicion IS NULL)
            AND (COALESCE(cantidad_recibida, 0) = 0 OR condicion IS NOT NULL)
            AND (comentario IS NULL OR (comentario = UPPER(btrim(comentario)) AND comentario <> ''))
            AND (comentario_almacen IS NULL OR (comentario_almacen = UPPER(btrim(comentario_almacen)) AND comentario_almacen <> ''))
            AND (ubicacion IS NULL OR (ubicacion = UPPER(btrim(ubicacion)) AND ubicacion <> ''))
        )");

        // Reposición: el ítem nuevo del vale de salida que reemplaza lo que volvió malogrado.
        Schema::table('vale_salida_items', function (Blueprint $table) {
            $table->foreignId('reposicion_de_id')->nullable()->unique()->constrained('vale_entrada_items');
        });

        // Movimiento de stock de lo que vuelve.
        Schema::table('movimientos_almacen', function (Blueprint $table) {
            $table->foreignId('vale_entrada_item_id')->nullable()->constrained('vale_entrada_items');
        });
        DB::statement('CREATE UNIQUE INDEX movimientos_almacen_vale_entrada_tipo ON movimientos_almacen (vale_entrada_item_id, tipo) WHERE vale_entrada_item_id IS NOT NULL');
        $this->restriccion(true);
    }

    public function down(): void
    {
        DB::table('movimientos_almacen')->where('origen', 'vale_entrada')->delete();
        $this->restriccion(false); // primero la regla: así la columna se quita sin arrastrar nada
        DB::statement('DROP INDEX IF EXISTS movimientos_almacen_vale_entrada_tipo');
        Schema::table('movimientos_almacen', function (Blueprint $table) {
            $table->dropConstrainedForeignId('vale_entrada_item_id');
        });
        DB::table('vale_salida_items')->whereNotNull('reposicion_de_id')->delete();
        Schema::table('vale_salida_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reposicion_de_id');
        });
        Schema::dropIfExists('vale_entrada_items');
        Schema::dropIfExists('vales_entrada');
    }

    /**
     * Regla de los orígenes de movimientos_almacen, con o sin «vale_entrada»
     * (igual que la arma la migración del vale de salida, más la entrada).
     */
    private function restriccion(bool $conEntrada): void
    {
        // Cada origen lleva solo su propia referencia.
        $refs = ['envio_almacen_item_id', 'reingreso_almacen_id', 'cambio_ubicacion_id', 'inventario_item_id', 'codificacion_id', 'traslado_salida_id', 'devolucion_item_id', 'salida_robo_id', 'vale_despacho_item_id'];
        if ($conEntrada) {
            $refs[] = 'vale_entrada_item_id';
        }
        $solo = function (string $ref) use ($refs) {
            $otras = array_map(fn ($r) => "$r IS NULL", array_values(array_diff($refs, [$ref])));

            return "$ref IS NOT NULL AND ".implode(' AND ', $otras);
        };
        $origenes = "'recepcion', 'reingreso', 'ubicacion', 'inventario', 'codificacion', 'traslado', 'devolucion', 'robo', 'vale_salida'".($conEntrada ? ", 'vale_entrada'" : '');
        $entrada = $conEntrada ? "AND (origen <> 'vale_entrada' OR ({$solo('vale_entrada_item_id')} AND tipo = 'entrada'))" : '';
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
                AND (origen <> 'devolucion' OR ({$solo('devolucion_item_id')}))
                AND (origen <> 'robo' OR ({$solo('salida_robo_id')}))
                AND (origen <> 'vale_salida' OR ({$solo('vale_despacho_item_id')} AND tipo = 'salida'))
                $entrada
                AND (estado_material IS NULL OR estado_material IN ('nuevo', 'vencido', 'malogrado', 'usado', 'seminuevo'))
                AND (ubicacion IS NULL OR (ubicacion = UPPER(BTRIM(ubicacion)) AND ubicacion <> ''))
                AND (codigo_inventario IS NULL OR (codigo_inventario = UPPER(BTRIM(codigo_inventario)) AND codigo_inventario <> ''))
                AND descripcion = BTRIM(descripcion) AND descripcion <> '')");
    }
};
