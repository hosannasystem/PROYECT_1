<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * El «solo detalle» ya no es solo de los materiales: también la mano de obra,
 * las herramientas, los equipos y los subcontratos (PALA, 2 UND, detalle de
 * HERRAMIENTAS MANUALES).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE apu_recursos DROP CONSTRAINT apu_recursos_detalle_valido');
        DB::statement('ALTER TABLE apu_recursos ADD CONSTRAINT apu_recursos_detalle_valido CHECK (NOT detalle OR (precio = 0 AND parcial = 0))');
    }

    public function down(): void
    {
        // Con detalles que no son materiales no se puede volver: falla y no borra nada.
        DB::statement('ALTER TABLE apu_recursos DROP CONSTRAINT apu_recursos_detalle_valido');
        DB::statement("ALTER TABLE apu_recursos ADD CONSTRAINT apu_recursos_detalle_valido CHECK (NOT detalle OR (tipo = 'material' AND precio = 0 AND parcial = 0))");
    }
};
