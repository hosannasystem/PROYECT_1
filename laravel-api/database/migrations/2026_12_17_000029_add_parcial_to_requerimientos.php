<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Seguimiento «Atendido parcialmente»: algunos proveedores ya dieron OK a
 * sus productos y otros todavía no (ninguno observó y todos los productos
 * tienen proveedor). Los requerimientos «enviado» que ya tienen algún
 * producto atendido pasan a «parcial».
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE requerimientos DROP CONSTRAINT requerimientos_estado_valido');
        DB::statement("ALTER TABLE requerimientos ADD CONSTRAINT requerimientos_estado_valido
            CHECK (estado IN ('pendiente', 'aprobado', 'enviado', 'observado', 'parcial', 'atendido', 'rechazado', 'anulado'))");

        DB::statement("UPDATE requerimientos r SET estado = 'parcial'
            WHERE r.estado = 'enviado' AND EXISTS (
                SELECT 1 FROM requerimiento_items i
                JOIN requerimiento_item_asignaciones a ON a.requerimiento_item_id = i.id
                WHERE i.requerimiento_id = r.id AND a.estado = 'atendido')");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE requerimientos DROP CONSTRAINT requerimientos_estado_valido');
        DB::statement("UPDATE requerimientos SET estado = 'enviado' WHERE estado = 'parcial'");
        DB::statement("ALTER TABLE requerimientos ADD CONSTRAINT requerimientos_estado_valido
            CHECK (estado IN ('pendiente', 'aprobado', 'enviado', 'observado', 'atendido', 'rechazado', 'anulado'))");
    }
};
