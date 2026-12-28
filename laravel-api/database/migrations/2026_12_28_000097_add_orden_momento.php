<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cuándo se genera la orden de compra: «antes» de que el material llegue al
 * almacén (como hasta ahora) o «después», con lo recibido conforme. El
 * gerente fija el valor inicial por tipo de requerimiento y Logística lo
 * puede cambiar en cada requerimiento, con motivo (queda el historial).
 * Solo los de materiales pueden ir «después». Lo que ya existe: «antes».
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['tipos_requerimiento', 'requerimientos'] as $tabla) {
            Schema::table($tabla, fn (Blueprint $table) => $table->string('orden_momento', 10)->default('antes'));
            DB::statement("ALTER TABLE $tabla ADD CONSTRAINT {$tabla}_orden_momento_valido
                CHECK (orden_momento = 'antes' OR (orden_momento = 'despues' AND clase = 'material'))");
        }

        Schema::create('requerimiento_orden_cambios', function (Blueprint $table) {
            $table->id();
            $table->foreignId('requerimiento_id')->constrained('requerimientos')->cascadeOnDelete();
            $table->string('de', 10);
            $table->string('a', 10);
            $table->string('motivo', 300);
            $table->foreignId('empleado_id')->constrained('empleados')->restrictOnDelete();
            $table->string('nombre', 200);
            $table->timestamps();
            $table->index('requerimiento_id');
        });
        DB::statement("ALTER TABLE requerimiento_orden_cambios ADD CONSTRAINT requerimiento_orden_cambios_validos
            CHECK (de IN ('antes', 'despues') AND a IN ('antes', 'despues') AND de <> a
                AND motivo = upper(motivo) AND motivo = btrim(motivo) AND motivo <> '')");
    }

    public function down(): void
    {
        Schema::dropIfExists('requerimiento_orden_cambios');
        foreach (['requerimientos', 'tipos_requerimiento'] as $tabla) {
            DB::statement("ALTER TABLE $tabla DROP CONSTRAINT {$tabla}_orden_momento_valido");
            Schema::table($tabla, fn (Blueprint $table) => $table->dropColumn('orden_momento'));
        }
    }
};
