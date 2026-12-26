<?php

use App\Models\Area;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Módulo de Equipos, fase 3.
 *
 * - control_grupos y control_actividades: «Actividades de control» de cada
 *   proyecto (1 OBRAS PRELIMINARES → TR TRAZO Y REPLANTEO…). Las crea el área
 *   Control de proyecto.
 * - control_actividad_periodos: desde y hasta cuándo se ejecutó cada una (sin
 *   hasta = sigue activa). Una actividad terminada puede volver a empezar.
 * - equipo_tiempos: tiempos no productivos de cada proyecto (maquinaria y
 *   mano de obra). Los iniciales de la hoja se crean al abrir la lista.
 * - Las empresas que ya existen reciben el área «Control de proyecto».
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('control_grupos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->foreignId('proyecto_id')->constrained('proyectos')->restrictOnDelete();
            $table->unsignedSmallInteger('orden');
            $table->string('nombre', 150);
            $table->timestamps();
            $table->index(['proyecto_id', 'orden']);
        });
        DB::statement("ALTER TABLE control_grupos ADD CONSTRAINT control_grupos_ok CHECK (btrim(nombre) <> '' AND nombre = upper(nombre))");

        Schema::create('control_actividades', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->foreignId('proyecto_id')->constrained('proyectos')->restrictOnDelete();
            $table->foreignId('control_grupo_id')->constrained('control_grupos')->restrictOnDelete();
            $table->unsignedSmallInteger('orden');
            $table->string('codigo', 10);
            $table->string('nombre', 200);
            $table->string('actualizado_nombre', 200)->nullable();
            $table->timestamps();
            $table->index(['control_grupo_id', 'orden']);
        });
        DB::statement("ALTER TABLE control_actividades ADD CONSTRAINT control_actividades_ok CHECK (btrim(codigo) <> '' AND codigo = upper(codigo) AND btrim(nombre) <> '' AND nombre = upper(nombre))");
        DB::statement('ALTER TABLE control_actividades ADD CONSTRAINT control_actividades_codigo_unico UNIQUE (proyecto_id, codigo) DEFERRABLE INITIALLY IMMEDIATE');

        Schema::create('control_actividad_periodos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('control_actividad_id')->constrained('control_actividades')->cascadeOnDelete();
            $table->date('desde');
            $table->date('hasta')->nullable();
            $table->string('inicio_nombre', 200)->nullable();
            $table->string('termino_nombre', 200)->nullable();
            $table->timestamps();
            $table->index(['control_actividad_id', 'desde']);
        });
        DB::statement('ALTER TABLE control_actividad_periodos ADD CONSTRAINT control_actividad_periodos_ok CHECK (hasta IS NULL OR hasta >= desde)');
        DB::statement('CREATE UNIQUE INDEX control_actividad_periodos_uno_abierto ON control_actividad_periodos (control_actividad_id) WHERE hasta IS NULL');

        Schema::create('equipo_tiempos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->foreignId('proyecto_id')->constrained('proyectos')->restrictOnDelete();
            $table->unsignedSmallInteger('orden');
            $table->string('grupo', 12); // maquinaria | mano_obra
            $table->string('codigo', 5);
            $table->string('nombre', 120);
            $table->boolean('activo')->default(true);
            $table->string('actualizado_nombre', 200)->nullable();
            $table->timestamps();
            $table->index(['proyecto_id', 'orden']);
        });
        // T es «trabajando»: el estado normal del equipo, no un tiempo perdido.
        DB::statement("ALTER TABLE equipo_tiempos ADD CONSTRAINT equipo_tiempos_ok CHECK (grupo IN ('maquinaria', 'mano_obra') AND btrim(codigo) <> '' AND codigo = upper(codigo) AND codigo <> 'T' AND btrim(nombre) <> '' AND nombre = upper(nombre))");
        DB::statement('ALTER TABLE equipo_tiempos ADD CONSTRAINT equipo_tiempos_codigo_unico UNIQUE (proyecto_id, codigo) DEFERRABLE INITIALLY IMMEDIATE');

        foreach (DB::table('empresas')->pluck('id') as $empresaId) {
            $area = Area::where('empresa_id', $empresaId)->where('tipo', Area::TIPO_PROYECTO)
                ->whereRaw('lower(nombre) = ?', [mb_strtolower(Area::CONTROL_PROYECTO)])->first();
            if (! $area) {
                $area = new Area(['nombre' => Area::CONTROL_PROYECTO, 'activo' => true]);
                $area->empresa_id = $empresaId;
                $area->tipo = Area::TIPO_PROYECTO;
                $area->del_sistema = false;
            }
            $area->modulos = array_values(array_unique([...($area->modulos ?? []), Area::MODULO_CONTROL_PROYECTO]));
            $area->save();
        }
    }

    /** El área se queda (puede tener empleados); solo pierde el módulo. */
    public function down(): void
    {
        foreach (['equipo_tiempos', 'control_actividad_periodos', 'control_actividades', 'control_grupos'] as $tabla) {
            Schema::dropIfExists($tabla);
        }
        foreach (Area::whereJsonContains('modulos', Area::MODULO_CONTROL_PROYECTO)->get() as $area) {
            $area->modulos = array_values(array_diff($area->modulos, [Area::MODULO_CONTROL_PROYECTO]));
            $area->save();
        }
    }
};
