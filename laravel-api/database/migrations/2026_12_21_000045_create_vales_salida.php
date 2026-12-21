<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Vales, fase 6: VALE DE SALIDA (por ahora NO RETORNABLE; el retornable
 * usa las mismas tablas en la fase 10).
 *
 * - vales_salida: lo pide un ÁREA de un proyecto al almacén de ese proyecto.
 *   Número (correlativo por proyecto y año) al SOLICITAR; el borrador no
 *   tiene número. Guarda la versión/fecha del formato y el área que debe
 *   autorizar (del «Flujo de vales») tal como estaban al solicitar.
 * - vale_salida_items: cada ítem sale de una FILA DEL STOCK (material,
 *   unidad, área, ubicación, código de inventario). Si la fila es de un área,
 *   va con el ítem de SU requerimiento; si no tiene área (inventario
 *   inicial), sin requerimiento. Partida del presupuesto del proyecto.
 * - vale_salida_despachos (+ items): cada entrega del almacenero (salida 1,
 *   salida 2…). Cada ítem entregado baja el stock con un movimiento
 *   «vale_salida».
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vales_salida', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas');
            $table->foreignId('proyecto_id')->constrained('proyectos');
            $table->foreignId('almacen_id')->constrained('almacenes');
            $table->string('tipo', 20);
            $table->foreignId('area_id')->constrained('areas');
            // Lugar de trabajo que lo pide (al solicitar: el jefe si lo guardó un digitador).
            $table->foreignId('empleado_id')->constrained('empleados');
            $table->string('solicitante_nombre', 200);
            $table->foreignId('creado_por')->constrained('empleados');
            $table->string('digitado_por_nombre', 200)->nullable();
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
            $table->foreignId('cerrado_por')->nullable()->constrained('empleados');
            $table->string('cerrado_nombre', 200)->nullable();
            $table->timestamp('cerrado_en')->nullable();
            $table->string('motivo_cierre', 300)->nullable();
            $table->timestamps();
            $table->unique(['proyecto_id', 'anio', 'correlativo'], 'vales_salida_numero_unico');
            $table->index(['almacen_id', 'estado']);
            $table->index(['area_id', 'proyecto_id']);
        });
        DB::statement("ALTER TABLE vales_salida ADD CONSTRAINT vales_salida_valores_validos CHECK (
            tipo IN ('no_retornable', 'retornable')
            AND estado IN ('borrador', 'por_autorizar', 'por_despachar', 'parcial', 'atendido', 'cerrado', 'rechazado', 'anulado')
            AND ((estado = 'borrador') = (correlativo IS NULL))
            AND ((correlativo IS NULL) = (anio IS NULL))
            AND ((correlativo IS NULL) = (solicitado_en IS NULL))
            AND (correlativo IS NULL OR correlativo >= 1)
            AND (estado <> 'por_autorizar' OR autoriza_area_id IS NOT NULL)
            AND (estado <> 'rechazado' OR (motivo_rechazo IS NOT NULL AND rechazado_en IS NOT NULL))
            AND (estado <> 'anulado' OR (motivo_anulacion IS NOT NULL AND anulado_en IS NOT NULL))
            AND (estado <> 'cerrado' OR (motivo_cierre IS NOT NULL AND cerrado_en IS NOT NULL))
            AND (observaciones IS NULL OR (observaciones = UPPER(btrim(observaciones)) AND observaciones <> ''))
        )");

        Schema::create('vale_salida_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vale_salida_id')->constrained('vales_salida')->cascadeOnDelete();
            $table->smallInteger('item');
            // Fila del stock de la que sale.
            $table->foreignId('material_id')->nullable()->constrained('materiales');
            $table->string('descripcion', 300);
            $table->foreignId('unidad_medida_id')->constrained('unidades_medida');
            $table->foreignId('stock_area_id')->nullable()->constrained('areas');
            $table->string('ubicacion', 50)->nullable();
            $table->string('codigo_inventario', 50)->nullable();
            $table->foreignId('requerimiento_item_id')->nullable()->constrained('requerimiento_items');
            // Partida del presupuesto (y cómo era al pedirla).
            $table->foreignId('presupuesto_partida_id')->nullable()->constrained('presupuesto_partidas');
            $table->string('partida_item', 40)->nullable();
            $table->string('partida_descripcion', 500)->nullable();
            $table->string('centro_costo', 20)->nullable();
            $table->decimal('cantidad', 14, 3);
            $table->decimal('cantidad_entregada', 14, 3)->default(0);
            $table->string('observaciones', 300)->nullable();
            $table->timestamps();
            $table->unique(['vale_salida_id', 'item']);
            $table->index('requerimiento_item_id');
        });
        DB::statement("ALTER TABLE vale_salida_items ADD CONSTRAINT vale_salida_items_valores_validos CHECK (
            item >= 1 AND cantidad > 0 AND cantidad_entregada >= 0 AND cantidad_entregada <= cantidad
            AND (stock_area_id IS NULL OR requerimiento_item_id IS NOT NULL)
            AND descripcion = btrim(descripcion) AND descripcion <> ''
            AND (ubicacion IS NULL OR (ubicacion = UPPER(btrim(ubicacion)) AND ubicacion <> ''))
            AND (codigo_inventario IS NULL OR (codigo_inventario = UPPER(btrim(codigo_inventario)) AND codigo_inventario <> ''))
            AND ((presupuesto_partida_id IS NULL) = (partida_item IS NULL))
            AND (observaciones IS NULL OR (observaciones = UPPER(btrim(observaciones)) AND observaciones <> ''))
        )");

        Schema::create('vale_salida_despachos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vale_salida_id')->constrained('vales_salida');
            $table->smallInteger('numero');
            $table->date('fecha');
            $table->foreignId('empleado_id')->constrained('empleados');
            $table->string('empleado_nombre', 200);
            $table->string('observaciones', 300)->nullable();
            $table->timestamps();
            $table->unique(['vale_salida_id', 'numero']);
        });
        DB::statement('ALTER TABLE vale_salida_despachos ADD CONSTRAINT vale_salida_despachos_numero_ok CHECK (numero >= 1)');

        Schema::create('vale_salida_despacho_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vale_salida_despacho_id')->constrained('vale_salida_despachos');
            $table->foreignId('vale_salida_item_id')->constrained('vale_salida_items');
            $table->decimal('cantidad', 14, 3);
            $table->timestamps();
            $table->unique(['vale_salida_despacho_id', 'vale_salida_item_id'], 'vale_despacho_item_unico');
        });
        DB::statement('ALTER TABLE vale_salida_despacho_items ADD CONSTRAINT vale_salida_despacho_items_cantidad_ok CHECK (cantidad > 0)');

        // Movimiento de stock de cada ítem entregado.
        Schema::table('movimientos_almacen', function (Blueprint $table) {
            $table->foreignId('vale_despacho_item_id')->nullable()->constrained('vale_salida_despacho_items');
        });
        DB::statement('CREATE UNIQUE INDEX movimientos_almacen_vale_despacho_tipo ON movimientos_almacen (vale_despacho_item_id, tipo) WHERE vale_despacho_item_id IS NOT NULL');
        $this->restriccion(true);
    }

    public function down(): void
    {
        DB::table('movimientos_almacen')->where('origen', 'vale_salida')->delete();
        $this->restriccion(false); // primero la regla: así la columna se quita sin arrastrar nada
        DB::statement('DROP INDEX IF EXISTS movimientos_almacen_vale_despacho_tipo');
        Schema::table('movimientos_almacen', function (Blueprint $table) {
            $table->dropConstrainedForeignId('vale_despacho_item_id');
        });
        Schema::dropIfExists('vale_salida_despacho_items');
        Schema::dropIfExists('vale_salida_despachos');
        Schema::dropIfExists('vale_salida_items');
        Schema::dropIfExists('vales_salida');
    }

    /**
     * Regla de los orígenes de movimientos_almacen, con o sin «vale_salida»
     * (igual que la arma la migración de salidas por robo, más el vale).
     */
    private function restriccion(bool $conVale): void
    {
        // Cada origen lleva solo su propia referencia.
        $refs = ['envio_almacen_item_id', 'reingreso_almacen_id', 'cambio_ubicacion_id', 'inventario_item_id', 'codificacion_id', 'traslado_salida_id', 'devolucion_item_id', 'salida_robo_id'];
        if ($conVale) {
            $refs[] = 'vale_despacho_item_id';
        }
        $solo = function (string $ref) use ($refs) {
            $otras = array_map(fn ($r) => "$r IS NULL", array_values(array_diff($refs, [$ref])));

            return "$ref IS NOT NULL AND ".implode(' AND ', $otras);
        };
        $origenes = "'recepcion', 'reingreso', 'ubicacion', 'inventario', 'codificacion', 'traslado', 'devolucion', 'robo'".($conVale ? ", 'vale_salida'" : '');
        $vale = $conVale ? "AND (origen <> 'vale_salida' OR ({$solo('vale_despacho_item_id')} AND tipo = 'salida'))" : '';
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
                $vale
                AND (estado_material IS NULL OR estado_material IN ('nuevo', 'vencido', 'malogrado', 'usado', 'seminuevo'))
                AND (ubicacion IS NULL OR (ubicacion = UPPER(BTRIM(ubicacion)) AND ubicacion <> ''))
                AND (codigo_inventario IS NULL OR (codigo_inventario = UPPER(BTRIM(codigo_inventario)) AND codigo_inventario <> ''))
                AND descripcion = BTRIM(descripcion) AND descripcion <> '')");
    }
};
