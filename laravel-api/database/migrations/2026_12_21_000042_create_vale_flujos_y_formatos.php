<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Configuración de los vales de almacén (antes de crear los vales):
 *
 * - `vale_flujos`: el administrador corporativo decide, por proyecto (o
 *   adicional) y por tipo de vale (salida / entrada), si el vale necesita
 *   AUTORIZACIÓN antes de que el almacenero lo atienda, y de qué área es
 *   quien autoriza (por ejemplo «Residente de obra»). area_id null = sin
 *   autorización: el área solicita y el almacenero despacha. Sin fila =
 *   sin autorización.
 * - `formatos_vale`: el gerente fija el control del formato impreso de cada
 *   vale («versión 1», «fecha de aprobación 01/12/2026»).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vale_flujos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->foreignId('proyecto_id')->constrained('proyectos')->restrictOnDelete();
            $table->string('tipo', 10); // salida | entrada
            $table->foreignId('area_id')->nullable()->constrained('areas')->restrictOnDelete(); // quién autoriza (null = nadie)
            $table->foreignId('actualizado_por')->nullable()->constrained('empleados')->restrictOnDelete();
            $table->string('actualizado_nombre', 200)->nullable();
            $table->timestamps();

            $table->unique(['proyecto_id', 'tipo']);
        });
        DB::statement("ALTER TABLE vale_flujos ADD CONSTRAINT vale_flujos_tipo_valido CHECK (tipo IN ('salida', 'entrada'))");

        Schema::create('formatos_vale', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->string('tipo', 10); // salida | entrada
            $table->string('version', 10);
            $table->date('fecha_aprobacion')->nullable();
            $table->timestamps();

            $table->unique(['empresa_id', 'tipo']);
        });
        DB::statement("ALTER TABLE formatos_vale ADD CONSTRAINT formatos_vale_valores_validos
            CHECK (tipo IN ('salida', 'entrada') AND version = UPPER(BTRIM(version)) AND version <> '')");
    }

    public function down(): void
    {
        Schema::dropIfExists('formatos_vale');
        Schema::dropIfExists('vale_flujos');
    }
};
