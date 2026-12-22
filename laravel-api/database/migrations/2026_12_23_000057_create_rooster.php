<?php

use App\Models\RrhhLeyendaRooster;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Recursos Humanos, «ROOSTER» (hoja «11. ROOSTER»), fase 1.
 *
 * - rrhh_leyenda_rooster: leyenda PROPIA del rooster (aparte de la del
 *   tareo): descripción, abreviatura, color y «cuenta como» (guardia, libre
 *   o no cuenta). Viene con ASISTIR (A), DÍA LIBRE (DL) y LIQUIDAR (L).
 * - roosters: UNO por proyecto (principal) + régimen + rango DESDE-HASTA
 *   (hasta 31 días, puede pasar de un mes a otro; dos roosters del mismo
 *   proyecto y régimen no se cruzan). Estados: borrador (RRHH lo llena) →
 *   revision (las áreas del proyecto lo aceptan o lo modifican) → cerrado
 *   (RRHH lo cierra; ya nadie lo cambia).
 *   «modificado»: alguien lo cambió en revisión y falta que el Residente lo
 *   apruebe. Sin modificaciones se entiende aprobado. «version» sube con
 *   cada cambio en revisión: una aceptación vale solo para su versión.
 * - rooster_trabajadores: los trabajadores del rooster, con copia de sus
 *   datos (código, nombre, DNI, cargo, tipo).
 * - rooster_dias: una casilla por trabajador y día con su letra.
 * - rooster_cambios: historial de quién cambió cada casilla y desde qué área.
 * - rooster_aceptaciones: qué área lo aceptó y en qué versión.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rrhh_leyenda_rooster', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas');
            $table->unsignedSmallInteger('orden');
            $table->string('descripcion', 40);
            $table->string('abreviatura', 5);
            $table->string('color', 7);
            $table->string('cuenta', 8);
            $table->boolean('activo')->default(true);
            $table->timestamps();
            $table->index(['empresa_id', 'orden']);
        });
        DB::statement("ALTER TABLE rrhh_leyenda_rooster ADD CONSTRAINT rrhh_leyenda_rooster_ok CHECK (btrim(descripcion) <> '' AND descripcion = upper(descripcion)
            AND btrim(abreviatura) <> '' AND abreviatura = upper(abreviatura) AND color ~ '^#[0-9A-F]{6}$' AND cuenta IN ('guardia','libre','nada'))");
        DB::statement('ALTER TABLE rrhh_leyenda_rooster ADD CONSTRAINT rrhh_leyenda_rooster_abreviatura_unica UNIQUE (empresa_id, abreviatura) DEFERRABLE INITIALLY DEFERRED');
        DB::statement('ALTER TABLE rrhh_leyenda_rooster ADD CONSTRAINT rrhh_leyenda_rooster_descripcion_unica UNIQUE (empresa_id, descripcion) DEFERRABLE INITIALLY DEFERRED');

        Schema::create('roosters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas');
            $table->foreignId('proyecto_id')->constrained('proyectos');
            $table->string('regimen', 20);
            $table->date('desde');
            $table->date('hasta');
            $table->string('estado', 10)->default('borrador');
            $table->boolean('modificado')->default(false);
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('creado_por')->nullable()->constrained('empleados')->nullOnDelete();
            $table->string('creado_nombre', 200)->nullable();
            $table->string('enviado_nombre', 200)->nullable();
            $table->timestamp('enviado_en')->nullable();
            $table->foreignId('aprobado_por')->nullable()->constrained('empleados')->nullOnDelete();
            $table->string('aprobado_nombre', 200)->nullable();
            $table->timestamp('aprobado_en')->nullable();
            $table->foreignId('cerrado_por')->nullable()->constrained('empleados')->nullOnDelete();
            $table->string('cerrado_nombre', 200)->nullable();
            $table->timestamp('cerrado_en')->nullable();
            $table->timestamps();
            $table->index(['proyecto_id', 'regimen', 'desde']);
        });
        DB::statement("ALTER TABLE roosters ADD CONSTRAINT roosters_ok CHECK (regimen IN ('regimen_comun','construccion_civil')
            AND estado IN ('borrador','revision','cerrado') AND hasta >= desde AND hasta - desde <= 30 AND version >= 1
            AND (estado <> 'borrador' OR modificado = false))");

        Schema::create('rooster_trabajadores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rooster_id')->constrained('roosters')->cascadeOnDelete();
            $table->foreignId('trabajador_id')->constrained('trabajadores');
            $table->unsignedSmallInteger('orden')->default(0);
            $table->string('codigo', 10);
            $table->string('nombre_completo', 200);
            $table->string('dni', 8)->nullable();
            $table->string('cargo', 100)->nullable();
            $table->string('tipo_trabajador', 10)->nullable();
            $table->timestamps();
            $table->unique(['rooster_id', 'trabajador_id']);
        });

        Schema::create('rooster_dias', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rooster_trabajador_id')->constrained('rooster_trabajadores')->cascadeOnDelete();
            $table->date('fecha');
            $table->foreignId('rrhh_leyenda_rooster_id')->constrained('rrhh_leyenda_rooster');
            $table->string('actualizado_nombre', 200)->nullable();
            $table->string('actualizado_area', 120)->nullable();
            $table->timestamps();
            $table->unique(['rooster_trabajador_id', 'fecha']);
        });

        Schema::create('rooster_cambios', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rooster_id')->constrained('roosters')->cascadeOnDelete();
            $table->foreignId('rooster_trabajador_id')->constrained('rooster_trabajadores')->cascadeOnDelete();
            $table->date('fecha');
            $table->string('antes', 5)->nullable();
            $table->string('despues', 5)->nullable();
            $table->foreignId('empleado_id')->nullable()->constrained('empleados')->nullOnDelete();
            $table->string('nombre', 200)->nullable();
            $table->string('area', 120)->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index(['rooster_id', 'created_at']);
        });

        Schema::create('rooster_aceptaciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rooster_id')->constrained('roosters')->cascadeOnDelete();
            $table->foreignId('area_id')->constrained('areas');
            $table->unsignedInteger('version');
            $table->foreignId('empleado_id')->nullable()->constrained('empleados')->nullOnDelete();
            $table->string('nombre', 200)->nullable();
            $table->timestamps();
            $table->unique(['rooster_id', 'area_id']);
        });

        // Las empresas que ya existen reciben la leyenda del modelo.
        foreach (DB::table('empresas')->pluck('id') as $empresaId) {
            RrhhLeyendaRooster::crearIniciales($empresaId);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('rooster_aceptaciones');
        Schema::dropIfExists('rooster_cambios');
        Schema::dropIfExists('rooster_dias');
        Schema::dropIfExists('rooster_trabajadores');
        Schema::dropIfExists('roosters');
        Schema::dropIfExists('rrhh_leyenda_rooster');
    }
};
