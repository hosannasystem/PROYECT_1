<?php

use App\Models\Area;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Módulo de Equipos, fase 1.
 *
 * - equipo_flujos: quién aprueba los partes diarios y las hojas de parada de
 *   cada proyecto (A, B o C). Lo elige el gerente. Un adicional sin fila usa
 *   la opción de su proyecto principal.
 * - equipo_datos: «1. Crear datos de equipos» (descripción, modelo, condición).
 * - equipos: «2. Elaborar máster de equipos» (tipo, código, proveedor…). Toma
 *   descripción, modelo y condición de equipo_datos, del mismo proyecto.
 * - Las empresas que ya existen reciben las tres áreas de proyecto nuevas:
 *   jefe de equipos, su asistente y el controlador.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('equipo_flujos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->foreignId('proyecto_id')->unique()->constrained('proyectos')->restrictOnDelete();
            $table->char('opcion', 1);
            $table->foreignId('actualizado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->string('actualizado_nombre', 200)->nullable();
            $table->timestamps();
        });
        DB::statement("ALTER TABLE equipo_flujos ADD CONSTRAINT equipo_flujos_opcion_ok CHECK (opcion IN ('A', 'B', 'C'))");

        Schema::create('equipo_datos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->foreignId('proyecto_id')->constrained('proyectos')->restrictOnDelete();
            $table->unsignedSmallInteger('orden');
            $table->string('descripcion', 120);
            $table->string('modelo', 60)->nullable();
            $table->string('condicion', 10); // alquilado (AL) | propio (PRO)
            $table->boolean('activo')->default(true);
            $table->timestamps();
            $table->index(['proyecto_id', 'orden']);
            $table->unique(['id', 'proyecto_id']); // para la llave compuesta de equipos
        });
        DB::statement("ALTER TABLE equipo_datos ADD CONSTRAINT equipo_datos_ok CHECK (btrim(descripcion) <> '' AND descripcion = upper(descripcion) AND condicion IN ('alquilado', 'propio'))");

        Schema::create('equipos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->foreignId('proyecto_id')->constrained('proyectos')->restrictOnDelete();
            $table->unsignedBigInteger('equipo_dato_id');
            $table->string('tipo', 10); // pesado (horómetro) | liviano (km)
            $table->string('codigo', 40);
            $table->string('proveedor', 200)->nullable();
            $table->string('proveedor_ruc', 11)->nullable();
            $table->string('proveedor_correo', 150)->nullable();
            $table->string('proveedor_celular', 20)->nullable();
            $table->string('propietario', 200)->nullable();
            $table->string('propietario_ruc', 11)->nullable();
            $table->date('fecha_llegada')->nullable();
            $table->boolean('activo')->default(true);
            $table->timestamps();
            $table->unique(['proyecto_id', 'codigo']);
            $table->foreign(['equipo_dato_id', 'proyecto_id'])->references(['id', 'proyecto_id'])->on('equipo_datos')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE equipos ADD CONSTRAINT equipos_ok CHECK (tipo IN ('pesado', 'liviano') AND btrim(codigo) <> '' AND codigo = upper(codigo))");

        // Solo se agregan estas tres (no crearIniciales: volvería a crear las que la empresa renombró).
        foreach (DB::table('empresas')->pluck('id') as $empresaId) {
            foreach (Area::AREAS_EQUIPOS as $nombre) {
                $existe = Area::where('empresa_id', $empresaId)->where('tipo', Area::TIPO_PROYECTO)
                    ->whereRaw('lower(nombre) = ?', [mb_strtolower($nombre)])->first();
                $area = $existe ?? new Area(['nombre' => $nombre, 'activo' => true]);
                if (! $existe) {
                    $area->empresa_id = $empresaId;
                    $area->tipo = Area::TIPO_PROYECTO;
                    $area->del_sistema = false;
                }
                $area->modulos = array_values(array_unique([...($area->modulos ?? []), ...Area::MODULOS_INICIALES[$nombre]]));
                $area->save();
            }
        }
    }

    /** Las áreas se quedan (pueden tener empleados); solo se les quitan los módulos de equipos. */
    public function down(): void
    {
        Schema::dropIfExists('equipos');
        Schema::dropIfExists('equipo_datos');
        Schema::dropIfExists('equipo_flujos');
        foreach (Area::all() as $area) {
            $quedan = array_values(array_diff($area->modulos ?? [], Area::MODULOS_SOLO_PROYECTO));
            if ($quedan !== ($area->modulos ?? [])) {
                $area->modulos = $quedan;
                $area->save();
            }
        }
    }
};
