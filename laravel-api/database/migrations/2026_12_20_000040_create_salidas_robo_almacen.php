<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Salida de material de almacén por caso de robo o extravío (hojas del
 * almacenero de proyecto y del de sede principal; gerencia y administración
 * solo ven).
 *
 * - `salidas_robo_almacen`: cada material robado o extraviado (número
 *   0001-2026): la fila del stock de donde sale (material, área, ubicación,
 *   código), cantidad, estado, condición, guía de compra y ref. de
 *   requerimiento (salen solas de la fila), motivo ROBO/EXTRAVÍO, fecha del
 *   robo, comentario, documento sustentatorio (texto) y fecha de salida
 *   (el día del clic en SALIDA). Sin aprobación: al registrar baja el stock.
 *   El almacenero puede anularla con motivo: el material vuelve a su fila.
 * - `salida_robo_prestamos`: si lo robado era prestado por otro almacén, cuánto
 *   de cada préstamo (para que el préstamo diga ROBADO/EXTRAVIADO y ya no se
 *   espere su devolución).
 * - Movimientos de origen «robo»: la salida al registrar y la entrada de
 *   vuelta si se anula.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('salidas_robo_almacen', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->unsignedSmallInteger('anio');
            $table->unsignedInteger('correlativo'); // 0001-2026
            $table->foreignId('almacen_id')->constrained('almacenes')->restrictOnDelete();
            $table->foreignId('empleado_id')->constrained('empleados')->restrictOnDelete(); // almacenero
            $table->string('empleado_nombre', 200);
            // Fila del stock de donde sale
            $table->foreignId('material_id')->nullable()->constrained('materiales')->restrictOnDelete();
            $table->string('descripcion', 300);
            $table->foreignId('unidad_medida_id')->constrained('unidades_medida')->restrictOnDelete();
            $table->foreignId('area_id')->nullable()->constrained('areas')->restrictOnDelete();
            $table->string('ubicacion', 50)->nullable();
            $table->string('codigo_inventario', 50)->nullable();
            $table->decimal('cantidad', 14, 3);
            $table->string('estado_material', 10);
            $table->string('condicion', 12);
            $table->string('guias_compra', 300)->nullable();
            $table->string('requerimientos', 300)->nullable();
            // El caso
            $table->string('motivo', 10); // robo | extravio
            $table->date('fecha_robo');
            $table->string('comentario', 300);
            $table->string('documento_sustento', 200);
            $table->date('fecha_salida');
            $table->string('estado', 10)->default('registrado');
            // Anulación
            $table->string('motivo_anulacion', 300)->nullable();
            $table->timestamp('anulado_en')->nullable();
            $table->foreignId('anulado_por')->nullable()->constrained('empleados')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['empresa_id', 'anio', 'correlativo']);
            $table->index('almacen_id');
            $table->index('estado');
            $table->index('codigo_inventario');
        });
        $mayus = fn ($c) => "($c IS NULL OR ($c = UPPER(BTRIM($c)) AND $c <> ''))";
        DB::statement("ALTER TABLE salidas_robo_almacen ADD CONSTRAINT salidas_robo_valores_validos
            CHECK (cantidad > 0 AND correlativo > 0
                AND estado IN ('registrado', 'anulado')
                AND motivo IN ('robo', 'extravio')
                AND estado_material IN ('nuevo', 'seminuevo', 'usado', 'vencido', 'malogrado')
                AND condicion IN ('operativo', 'inoperativo', 'malogrado')
                AND fecha_robo <= fecha_salida
                AND descripcion = BTRIM(descripcion) AND descripcion <> ''
                AND comentario = UPPER(BTRIM(comentario)) AND comentario <> ''
                AND documento_sustento = UPPER(BTRIM(documento_sustento)) AND documento_sustento <> ''
                AND {$mayus('ubicacion')} AND {$mayus('codigo_inventario')} AND {$mayus('motivo_anulacion')})");
        DB::statement("ALTER TABLE salidas_robo_almacen ADD CONSTRAINT salidas_robo_estado_completo
            CHECK ((estado = 'anulado' AND anulado_en IS NOT NULL AND motivo_anulacion IS NOT NULL AND anulado_por IS NOT NULL)
                OR (estado = 'registrado' AND anulado_en IS NULL AND motivo_anulacion IS NULL AND anulado_por IS NULL))");

        Schema::create('salida_robo_prestamos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('salida_robo_id')->constrained('salidas_robo_almacen')->cascadeOnDelete();
            $table->foreignId('traslado_salida_id')->constrained('traslado_almacen_salidas')->restrictOnDelete();
            $table->foreignId('traslado_almacen_item_id')->constrained('traslado_almacen_items')->restrictOnDelete();
            $table->decimal('cantidad', 14, 3);
            $table->timestamps();

            $table->unique(['salida_robo_id', 'traslado_salida_id']);
            $table->index('traslado_salida_id');
            $table->index('traslado_almacen_item_id');
        });
        DB::statement('ALTER TABLE salida_robo_prestamos ADD CONSTRAINT salida_robo_prestamos_cantidad CHECK (cantidad > 0)');

        Schema::table('movimientos_almacen', function (Blueprint $table) {
            $table->foreignId('salida_robo_id')->nullable()->constrained('salidas_robo_almacen')->restrictOnDelete();
        });
        // Una salida (al registrar) y una entrada (si se anula) por cada robo.
        DB::statement('CREATE UNIQUE INDEX movimientos_almacen_robo_tipo ON movimientos_almacen (salida_robo_id, tipo) WHERE salida_robo_id IS NOT NULL');
        $this->restriccion(true);
    }

    public function down(): void
    {
        DB::statement("DELETE FROM movimientos_almacen WHERE origen = 'robo'");
        $this->restriccion(false);
        DB::statement('DROP INDEX IF EXISTS movimientos_almacen_robo_tipo');
        Schema::table('movimientos_almacen', function (Blueprint $table) {
            $table->dropConstrainedForeignId('salida_robo_id');
        });
        Schema::dropIfExists('salida_robo_prestamos');
        Schema::dropIfExists('salidas_robo_almacen');
    }

    /** Regla de los orígenes de movimientos_almacen, con o sin «robo». */
    private function restriccion(bool $conRobo): void
    {
        // Cada origen lleva solo su propia referencia.
        $refs = ['envio_almacen_item_id', 'reingreso_almacen_id', 'cambio_ubicacion_id', 'inventario_item_id', 'codificacion_id', 'traslado_salida_id', 'devolucion_item_id'];
        if ($conRobo) {
            $refs[] = 'salida_robo_id';
        }
        $solo = function (string $ref) use ($refs) {
            $otras = array_map(fn ($r) => "$r IS NULL", array_values(array_diff($refs, [$ref])));

            return "$ref IS NOT NULL AND ".implode(' AND ', $otras);
        };
        $origenes = "'recepcion', 'reingreso', 'ubicacion', 'inventario', 'codificacion', 'traslado', 'devolucion'".($conRobo ? ", 'robo'" : '');
        $robo = $conRobo ? "AND (origen <> 'robo' OR ({$solo('salida_robo_id')}))" : '';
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
                $robo
                AND (estado_material IS NULL OR estado_material IN ('nuevo', 'vencido', 'malogrado', 'usado', 'seminuevo'))
                AND (ubicacion IS NULL OR (ubicacion = UPPER(BTRIM(ubicacion)) AND ubicacion <> ''))
                AND (codigo_inventario IS NULL OR (codigo_inventario = UPPER(BTRIM(codigo_inventario)) AND codigo_inventario <> ''))
                AND descripcion = BTRIM(descripcion) AND descripcion <> '')");
    }
};
