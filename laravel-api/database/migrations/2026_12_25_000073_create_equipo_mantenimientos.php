<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Módulo de Equipos, fase 9: cronograma de mantenimiento y reporte en trabajo.
 *
 * - equipo_cronogramas: uno por equipo. «borrador» es lo que digita el área de
 *   equipos y «enviado», la copia que ve el operador desde el último ENVIAR.
 *   Los dos son la lista de actividades: {clase, descripcion, cada, ingreso:
 *   {fecha, lectura}, hechos: [{fecha, lectura} | null]}. «lectura» es el
 *   horómetro del equipo pesado o el kilometraje del liviano.
 * - equipo_reportes: lo que el operador reporta mientras trabaja (se cayó un
 *   faro…): {descripcion, unidad, cantidad}. Lo atiende el área de equipos.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('equipo_cronogramas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->foreignId('equipo_id')->unique()->constrained('equipos')->restrictOnDelete();
            $table->jsonb('borrador');
            $table->jsonb('enviado')->nullable();
            $table->timestamp('enviado_en')->nullable();
            $table->string('enviado_nombre', 200)->nullable();
            $table->string('actualizado_nombre', 200);
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
        });
        DB::statement('ALTER TABLE equipo_cronogramas ADD CONSTRAINT equipo_cronogramas_ok CHECK ((enviado IS NULL) = (enviado_en IS NULL) AND (enviado IS NULL) = (enviado_nombre IS NULL))');

        Schema::create('equipo_reportes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->foreignId('proyecto_id')->constrained('proyectos')->restrictOnDelete();
            $table->foreignId('equipo_id')->constrained('equipos')->restrictOnDelete();
            $table->foreignId('equipo_asignacion_id')->constrained('equipo_asignaciones')->restrictOnDelete();
            $table->string('equipo_nombre', 200);
            $table->string('equipo_codigo', 60);
            $table->string('operador', 200);
            $table->date('fecha');
            $table->jsonb('items');
            $table->string('atendido_nombre', 200)->nullable();
            $table->timestamp('atendido_en')->nullable();
            $table->string('respuesta', 500)->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
            $table->index(['proyecto_id', 'fecha']);
            $table->index('equipo_asignacion_id');
        });
        DB::statement('ALTER TABLE equipo_reportes ADD CONSTRAINT equipo_reportes_ok CHECK ((atendido_en IS NULL) = (atendido_nombre IS NULL) AND (respuesta IS NULL OR atendido_en IS NOT NULL))');
        DB::statement('CREATE INDEX equipo_reportes_pendientes ON equipo_reportes (proyecto_id) WHERE atendido_en IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('equipo_reportes');
        Schema::dropIfExists('equipo_cronogramas');
    }
};
