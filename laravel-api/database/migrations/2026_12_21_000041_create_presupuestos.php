<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Presupuesto base del proyecto (hoja «Parte de administrador», formato S10).
 * Hay uno por proyecto y uno por cada adicional (el adicional funciona como
 * un proyecto aparte). Sirve para que las áreas elijan la PARTIDA (y su
 * centro de costo) en los vales de salida. Lo modifican el residente de obra
 * y el administrador corporativo; el gerente solo lo ve.
 *
 * - `presupuestos`: la cabecera del S10 (presupuesto, subpresupuesto,
 *   cliente, lugar) y el total.
 * - `presupuesto_partidas`: cada fila, con su ítem por niveles (01, 01.01,
 *   01.01.01…), descripción, centro de costo (único dentro del presupuesto),
 *   unidad, metrado, precio y parcial. Una fila con filas debajo es TÍTULO:
 *   no lleva unidad, metrado ni precio, y su parcial es la suma de las de
 *   abajo. Las demás: parcial = metrado × precio.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('presupuestos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->foreignId('proyecto_id')->unique()->constrained('proyectos')->restrictOnDelete();
            $table->string('codigo', 30)->nullable();          // 0301081
            $table->string('nombre', 500)->nullable();         // « CONSTRUCCIÓN DEL SERVICIO… »
            $table->string('subpresupuesto_codigo', 20)->nullable(); // 001
            $table->string('subpresupuesto_nombre', 300)->nullable();
            $table->string('cliente', 300)->nullable();
            $table->string('lugar', 300)->nullable();
            $table->decimal('total', 16, 2)->default(0);
            $table->foreignId('actualizado_por')->nullable()->constrained('empleados')->restrictOnDelete();
            $table->string('actualizado_nombre', 200)->nullable();
            $table->timestamps();
        });
        $texto = fn ($c) => "($c IS NULL OR ($c = BTRIM($c) AND $c <> ''))";
        DB::statement("ALTER TABLE presupuestos ADD CONSTRAINT presupuestos_valores_validos
            CHECK (total >= 0 AND {$texto('codigo')} AND {$texto('nombre')} AND {$texto('subpresupuesto_codigo')}
                AND {$texto('subpresupuesto_nombre')} AND {$texto('cliente')} AND {$texto('lugar')})");

        Schema::create('presupuesto_partidas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('presupuesto_id')->constrained('presupuestos')->cascadeOnDelete();
            $table->unsignedInteger('orden');
            $table->string('item', 40);            // 01.01.01.01
            $table->unsignedSmallInteger('nivel'); // cuántas partes tiene el ítem
            $table->boolean('es_titulo')->default(false);
            $table->string('descripcion', 500);
            $table->string('centro_costo', 20)->nullable();
            $table->string('unidad', 20)->nullable();
            $table->decimal('metrado', 16, 4)->nullable();
            $table->decimal('precio', 16, 4)->nullable();
            $table->decimal('parcial', 16, 2)->default(0);
            $table->timestamps();

            $table->index(['presupuesto_id', 'orden']);
        });
        DB::statement("ALTER TABLE presupuesto_partidas ADD CONSTRAINT presupuesto_partidas_valores_validos
            CHECK (item ~ '^[0-9]+(\\.[0-9]+)*$' AND nivel >= 1 AND orden >= 1
                AND descripcion = BTRIM(descripcion) AND descripcion <> ''
                AND (centro_costo IS NULL OR (centro_costo = UPPER(BTRIM(centro_costo)) AND centro_costo <> ''))
                AND (unidad IS NULL OR (unidad = BTRIM(unidad) AND unidad <> ''))
                AND (metrado IS NULL OR metrado >= 0) AND (precio IS NULL OR precio >= 0) AND parcial >= 0
                AND (NOT es_titulo OR (unidad IS NULL AND metrado IS NULL AND precio IS NULL)))");
        // Únicos que se revisan al final de la transacción: así se pueden
        // intercambiar ítems o centros de costo entre filas al guardar.
        // Los centros de costo NULL no chocan entre sí.
        DB::statement('ALTER TABLE presupuesto_partidas ADD CONSTRAINT presupuesto_partidas_item_unico
            UNIQUE (presupuesto_id, item) DEFERRABLE INITIALLY DEFERRED');
        DB::statement('ALTER TABLE presupuesto_partidas ADD CONSTRAINT presupuesto_partidas_centro_costo_unico
            UNIQUE (presupuesto_id, centro_costo) DEFERRABLE INITIALLY DEFERRED');
    }

    public function down(): void
    {
        Schema::dropIfExists('presupuesto_partidas');
        Schema::dropIfExists('presupuestos');
    }
};
