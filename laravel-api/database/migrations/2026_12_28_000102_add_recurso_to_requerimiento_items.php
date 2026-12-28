<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Subcontratos, equipos alquilados y herramientas: el ítem recuerda a qué
 * recurso del APU va (`tipo|nombre|unidad`). Se controla por monto, por eso no
 * lleva equivalencia ni exceso como los insumos materiales.
 */
return new class extends Migration
{
    private const SIN_INSUMO = 'insumo_clave IS NULL AND insumo IS NULL AND insumo_unidad IS NULL AND equivale IS NULL AND compra_clave IS NULL AND excede IS NULL';

    private const CON_INSUMO = 'NOT fuera_presupuesto AND insumo_clave IS NOT NULL AND insumo IS NOT NULL AND insumo_unidad IS NOT NULL AND equivale IS NOT NULL AND equivale > 0
        AND (excede IS NULL OR excede > 0)';

    public function up(): void
    {
        foreach (['requerimiento_items', 'requerimiento_item_repartos'] as $tabla) {
            Schema::table($tabla, function (Blueprint $table) {
                $table->string('recurso_clave', 345)->nullable();
                $table->string('recurso', 300)->nullable();
            });
        }
        DB::statement('ALTER TABLE requerimiento_items ADD CONSTRAINT requerimiento_items_recurso_completo
            CHECK ((recurso_clave IS NULL AND recurso IS NULL)
                OR (recurso_clave IS NOT NULL AND recurso IS NOT NULL AND presupuesto_partida_id IS NOT NULL AND insumo_clave IS NULL AND NOT fuera_presupuesto))');
        $this->reglaReparto('('.self::SIN_INSUMO.' AND fuera_presupuesto = (recurso_clave IS NULL) AND (recurso_clave IS NULL) = (recurso IS NULL))
            OR ('.self::CON_INSUMO.' AND recurso_clave IS NULL AND recurso IS NULL)');
        $this->unico(", COALESCE(recurso_clave, '')");
    }

    public function down(): void
    {
        foreach (['requerimiento_items', 'requerimiento_item_repartos'] as $tabla) {
            if (DB::table($tabla)->whereNotNull('recurso_clave')->exists()) {
                throw new RuntimeException('Ya hay ítems cargados a subcontratos, equipos o herramientas: al quitar la columna se perdería a cuál va cada uno.');
            }
        }
        $this->unico('');
        $this->reglaReparto('(fuera_presupuesto AND '.self::SIN_INSUMO.') OR ('.self::CON_INSUMO.')');
        DB::statement('ALTER TABLE requerimiento_items DROP CONSTRAINT requerimiento_items_recurso_completo');
        foreach (['requerimiento_items', 'requerimiento_item_repartos'] as $tabla) {
            Schema::table($tabla, fn (Blueprint $table) => $table->dropColumn(['recurso_clave', 'recurso']));
        }
    }

    private function reglaReparto(string $regla): void
    {
        DB::statement('ALTER TABLE requerimiento_item_repartos DROP CONSTRAINT requerimiento_item_repartos_insumo_completo');
        DB::statement("ALTER TABLE requerimiento_item_repartos ADD CONSTRAINT requerimiento_item_repartos_insumo_completo CHECK ($regla)");
    }

    private function unico(string $mas): void
    {
        DB::statement('DROP INDEX requerimiento_item_repartos_unico');
        DB::statement("CREATE UNIQUE INDEX requerimiento_item_repartos_unico ON requerimiento_item_repartos
            (requerimiento_item_id, presupuesto_partida_id, COALESCE(insumo_clave, ''), COALESCE(compra_clave, '')$mas)");
    }
};
