<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Cantidad de cada centro de costo adicional, aparte de su unidad de medida.
 * Los números que se escribieron en «Unidad» eran cantidades: se pasan.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE presupuesto_centros ADD COLUMN cantidad numeric(14,3)');
        DB::statement("UPDATE presupuesto_centros SET cantidad = unidad::numeric, unidad = NULL WHERE unidad ~ '^[0-9]{1,9}([.][0-9]{1,3})?$' AND unidad::numeric > 0");
        DB::statement('ALTER TABLE presupuesto_centros ADD CONSTRAINT presupuesto_centros_cantidad CHECK (cantidad IS NULL OR (cantidad > 0 AND NOT es_titulo))');
    }

    public function down(): void
    {
        DB::statement("UPDATE presupuesto_centros SET unidad = trim_scale(cantidad)::text WHERE unidad IS NULL AND cantidad IS NOT NULL");
        DB::statement('ALTER TABLE presupuesto_centros DROP COLUMN cantidad');
    }
};
