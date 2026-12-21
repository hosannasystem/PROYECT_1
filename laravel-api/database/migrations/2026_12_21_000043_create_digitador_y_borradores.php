<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * DIGITADOR (hoja «Parte de producción»: el asistente digita pero no
 * aprueba ni envía; lo envía el jefe de su área).
 *
 * - `empleados.digitador`: el gerente marca la casilla en el empleado. Un
 *   digitador solo GUARDA; los demás empleados activos de su misma área y
 *   lugar (jefes) revisan, corrigen y ENVÍAN.
 * - `requerimiento_borradores`: lo que el digitador guardó (cabecera e
 *   ítems tal como los dejó, sin revisar todavía). Estados: borrador →
 *   enviado (el jefe lo envió: queda el requerimiento creado) o descartado
 *   (el jefe lo descartó, con motivo).
 * - `requerimientos.digitado_por_nombre`: en el requerimiento enviado, quién
 *   lo digitó (el solicitante es el jefe que lo envió).
 * (Los vales tendrán su propio estado «guardado»: no usan esta tabla.)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('empleados', function (Blueprint $table) {
            $table->boolean('digitador')->default(false);
        });

        Schema::table('requerimientos', function (Blueprint $table) {
            $table->string('digitado_por_nombre', 200)->nullable();
        });

        Schema::create('requerimiento_borradores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->foreignId('empleado_id')->constrained('empleados')->restrictOnDelete(); // el digitador (su lugar)
            $table->string('empleado_nombre', 200);
            $table->foreignId('area_id')->constrained('areas')->restrictOnDelete();
            $table->foreignId('proyecto_id')->nullable()->constrained('proyectos')->restrictOnDelete(); // null = corporativo
            $table->foreignId('tipo_requerimiento_id')->nullable()->constrained('tipos_requerimiento')->restrictOnDelete();
            $table->jsonb('items');
            $table->string('estado', 12)->default('borrador');
            $table->foreignId('requerimiento_id')->nullable()->constrained('requerimientos')->restrictOnDelete();
            $table->foreignId('revisado_por')->nullable()->constrained('empleados')->restrictOnDelete(); // el jefe
            $table->string('revisado_nombre', 200)->nullable();
            $table->timestamp('revisado_en')->nullable();
            $table->string('motivo_descarte', 300)->nullable();
            $table->timestamps();

            $table->index(['empresa_id', 'area_id', 'proyecto_id', 'estado']);
            $table->index('empleado_id');
        });
        DB::statement("ALTER TABLE requerimiento_borradores ADD CONSTRAINT requerimiento_borradores_valores_validos
            CHECK (estado IN ('borrador', 'enviado', 'descartado')
                AND jsonb_typeof(items) = 'array'
                AND (estado <> 'enviado' OR requerimiento_id IS NOT NULL)
                AND (estado <> 'descartado' OR (motivo_descarte IS NOT NULL AND motivo_descarte <> ''))
                AND (estado = 'borrador' OR revisado_por IS NOT NULL))");
    }

    public function down(): void
    {
        Schema::dropIfExists('requerimiento_borradores');
        Schema::table('requerimientos', fn (Blueprint $table) => $table->dropColumn('digitado_por_nombre'));
        Schema::table('empleados', fn (Blueprint $table) => $table->dropColumn('digitador'));
    }
};
