<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Módulo de Equipos: actas de inspección (ingreso, mensual y salida).
 *
 * - equipo_correos: el correo, por proyecto, al que se envían las actas. Lo
 *   registra el gerente.
 * - equipo_acta_modelos: los ítems con que empieza un acta nueva, una lista
 *   para equipo pesado y otra para liviano.
 * - equipo_actas: lo que se llenó. «contenido» es {sección: [filas]}, según
 *   EquipoActa::SECCIONES. Las fotos y el PDF NO se guardan (pedido del
 *   usuario): solo van al correo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('equipo_correos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->foreignId('proyecto_id')->unique()->constrained('proyectos')->cascadeOnDelete();
            $table->string('correo', 150);
            $table->string('actualizado_nombre', 200);
            $table->timestamps();
        });

        Schema::create('equipo_acta_modelos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->foreignId('proyecto_id')->constrained('proyectos')->cascadeOnDelete();
            $table->string('tipo', 10);
            $table->jsonb('contenido');
            $table->string('actualizado_nombre', 200);
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
            $table->unique(['proyecto_id', 'tipo']);
        });
        DB::statement("ALTER TABLE equipo_acta_modelos ADD CONSTRAINT equipo_acta_modelos_ok CHECK (tipo IN ('pesado','liviano'))");

        Schema::create('equipo_actas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->foreignId('proyecto_id')->constrained('proyectos')->restrictOnDelete();
            $table->foreignId('equipo_id')->constrained('equipos')->restrictOnDelete();
            $table->string('clase', 10);
            $table->unsignedInteger('numero');
            $table->string('tipo', 10);
            $table->string('equipo_nombre', 200);
            $table->string('equipo_codigo', 60);
            $table->date('fecha');
            $table->jsonb('contenido');
            $table->text('observaciones')->nullable();
            $table->string('elaborado_nombre', 200);
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
            $table->unique(['proyecto_id', 'clase', 'numero']);
            $table->index(['equipo_id', 'clase', 'fecha']);
        });
        DB::statement("ALTER TABLE equipo_actas ADD CONSTRAINT equipo_actas_ok CHECK (clase IN ('ingreso','mensual','salida') AND tipo IN ('pesado','liviano'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('equipo_actas');
        Schema::dropIfExists('equipo_acta_modelos');
        Schema::dropIfExists('equipo_correos');
    }
};
