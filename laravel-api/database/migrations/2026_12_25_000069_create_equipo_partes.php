<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Módulo de Equipos, fase 5: parte de equipo diario.
 *
 * - equipo_partes: uno por equipo, fecha y turno, con número correlativo por
 *   proyecto. El operador lo empieza al iniciar el turno, lo va guardando y lo
 *   termina al final (realizado_en). «lectura» es el kilometraje del equipo
 *   liviano (y será el horómetro del pesado).
 * - equipo_parte_viajes: descripción, origen, destino, km y viajes (liviano).
 * - equipo_parte_abastecimientos: combustible echado, interno o de grifo.
 *
 * El nombre, el cargo y el equipo se copian: el parte no cambia si luego
 * cambian en el máster.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('equipo_partes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->foreignId('proyecto_id')->constrained('proyectos')->restrictOnDelete();
            $table->unsignedInteger('numero');
            $table->foreignId('equipo_id')->constrained('equipos')->restrictOnDelete();
            $table->foreignId('equipo_asignacion_id')->constrained('equipo_asignaciones')->restrictOnDelete();
            $table->string('tipo', 10); // pesado | liviano
            $table->string('equipo_nombre', 200);
            $table->string('equipo_codigo', 60);
            $table->string('operador', 200);
            $table->date('fecha');
            $table->string('turno', 5);
            $table->decimal('lectura_inicial', 12, 2)->nullable();
            $table->decimal('lectura_final', 12, 2)->nullable();
            foreach (['inicio', 'final'] as $momento) {
                $table->string("combustible_{$momento}_galon", 30)->nullable();
                $table->string("combustible_{$momento}_tablero", 30)->nullable();
            }
            $table->string('estado', 10)->default('T'); // T trabajando, o el código del tiempo no productivo
            $table->string('observaciones', 1000)->nullable();
            $table->string('realizado_nombre', 200)->nullable();
            $table->string('realizado_cargo', 200)->nullable();
            $table->timestamp('realizado_en')->nullable();
            $table->timestamps();
            $table->unique(['proyecto_id', 'numero']);
            $table->unique(['equipo_id', 'fecha', 'turno']);
            $table->index(['equipo_asignacion_id', 'fecha']);
        });
        DB::statement("ALTER TABLE equipo_partes ADD CONSTRAINT equipo_partes_ok CHECK (
            tipo IN ('pesado', 'liviano') AND turno IN ('dia', 'noche') AND numero > 0
            AND (lectura_inicial IS NULL OR lectura_inicial >= 0)
            AND (lectura_final IS NULL OR lectura_inicial IS NULL OR lectura_final >= lectura_inicial)
            AND (realizado_en IS NULL) = (realizado_nombre IS NULL)
            AND (realizado_en IS NULL OR (lectura_inicial IS NOT NULL AND lectura_final IS NOT NULL)))");

        Schema::create('equipo_parte_viajes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('equipo_parte_id')->constrained('equipo_partes')->cascadeOnDelete();
            $table->unsignedSmallInteger('orden');
            $table->string('descripcion', 200);
            $table->string('origen', 120)->nullable();
            $table->string('destino', 120)->nullable();
            $table->decimal('km', 10, 2)->nullable();
            $table->unsignedSmallInteger('viajes')->nullable();
            $table->timestamps();
        });

        Schema::create('equipo_parte_abastecimientos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('equipo_parte_id')->constrained('equipo_partes')->cascadeOnDelete();
            $table->unsignedSmallInteger('orden');
            $table->date('fecha');
            $table->string('unidad', 20);
            $table->decimal('cantidad', 10, 2);
            $table->string('interno', 120)->nullable();
            $table->string('externo', 120)->nullable();
            $table->string('vale', 40)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['equipo_parte_abastecimientos', 'equipo_parte_viajes', 'equipo_partes'] as $tabla) {
            Schema::dropIfExists($tabla);
        }
    }
};
