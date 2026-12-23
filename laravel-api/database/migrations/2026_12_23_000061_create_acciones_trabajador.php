<?php

use App\Models\RrhhIndicador;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Conducta del personal de obra, fase 1 (hojas «Crear tabla de indicadores
 * para trabajador» y «Realizar acciones de trabajador»).
 *
 * - rrhh_indicadores: la lista de cada empresa (PROACTIVO, ACTITUD…), la
 *   edita Recursos Humanos. Viene con los 6 de la hoja.
 * - acciones_trabajador: lo que un área registró de una persona de la obra
 *   (trabajador o staff, por DNI, con copia de sus datos): fecha, indicador,
 *   puntaje 1-5, observación y documento. Luego la misma área la CONCILIA
 *   (acción tomada, respuesta y comentario) y queda cerrada. area_id vacío =
 *   la registró el gerente. Borrar es lógico (deleted_at).
 * - acciones_trabajador_cambios: qué se corrigió o borró, quién y cuándo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rrhh_indicadores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas');
            $table->unsignedSmallInteger('orden');
            $table->string('nombre', 60);
            $table->boolean('activo')->default(true);
            $table->timestamps();
            $table->unique(['empresa_id', 'nombre']);
        });
        DB::statement("ALTER TABLE rrhh_indicadores ADD CONSTRAINT rrhh_indicadores_ok CHECK (btrim(nombre) <> '' AND nombre = upper(nombre))");

        Schema::create('acciones_trabajador', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas');
            $table->foreignId('proyecto_id')->constrained('proyectos');
            $table->foreignId('area_id')->nullable()->constrained('areas');
            $table->string('dni', 12);
            $table->string('nombre_completo', 200);
            $table->string('cargo', 120)->nullable();
            $table->string('regimen', 20)->nullable();
            $table->date('fecha');
            $table->foreignId('rrhh_indicador_id')->constrained('rrhh_indicadores');
            $table->unsignedSmallInteger('puntaje');
            $table->string('observacion', 1000);
            $table->string('documento', 200)->nullable();
            $table->string('accion_tomada', 1000)->nullable();
            $table->string('respuesta', 1000)->nullable();
            $table->string('comentario', 1000)->nullable();
            $table->timestamp('conciliado_en')->nullable();
            $table->string('conciliado_nombre', 200)->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->string('registrado_nombre', 200);
            $table->string('registrado_area', 120);
            $table->string('borrado_nombre', 200)->nullable();
            $table->softDeletes();
            $table->timestamps();
            $table->index(['proyecto_id', 'fecha']);
            $table->index(['empresa_id', 'dni']);
        });
        DB::statement("ALTER TABLE acciones_trabajador ADD CONSTRAINT acciones_trabajador_ok CHECK (puntaje BETWEEN 1 AND 5 AND btrim(observacion) <> ''
            AND (conciliado_en IS NULL OR (accion_tomada IS NOT NULL AND respuesta IS NOT NULL AND deleted_at IS NULL))
            AND (conciliado_en IS NOT NULL OR (accion_tomada IS NULL AND respuesta IS NULL AND comentario IS NULL)))");

        Schema::create('acciones_trabajador_cambios', function (Blueprint $table) {
            $table->id();
            $table->foreignId('accion_trabajador_id')->constrained('acciones_trabajador')->cascadeOnDelete();
            $table->string('campo', 20);
            $table->text('antes')->nullable();
            $table->text('despues')->nullable();
            $table->string('nombre', 200);
            $table->timestamp('created_at')->nullable();
        });

        // Las empresas que ya existen reciben los indicadores de la hoja.
        foreach (DB::table('empresas')->pluck('id') as $empresaId) {
            RrhhIndicador::crearIniciales($empresaId);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('acciones_trabajador_cambios');
        Schema::dropIfExists('acciones_trabajador');
        Schema::dropIfExists('rrhh_indicadores');
    }
};
