<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Módulo de Equipos, fase 2.
 *
 * - equipo_accesorios: lo que trae cada equipo (radios, conos…). Se usará en la
 *   entrega y recepción y en la hoja de parada. Puede haber descripciones
 *   repetidas, como en la hoja.
 * - equipo_datos y equipos: quién hizo el último cambio.
 * - El código único del equipo se puede revisar al final del guardado: así se
 *   intercambian los códigos de dos equipos.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('equipo_accesorios', function (Blueprint $table) {
            $table->id();
            $table->foreignId('equipo_id')->constrained('equipos')->cascadeOnDelete();
            $table->unsignedSmallInteger('orden');
            $table->string('descripcion', 120);
            $table->unsignedSmallInteger('cantidad')->default(1);
            $table->string('condicion', 40)->nullable();
            $table->string('comentario', 200)->nullable();
            $table->timestamps();
            $table->index(['equipo_id', 'orden']);
        });
        DB::statement("ALTER TABLE equipo_accesorios ADD CONSTRAINT equipo_accesorios_ok CHECK (btrim(descripcion) <> '' AND descripcion = upper(descripcion) AND cantidad >= 1)");

        foreach (['equipo_datos', 'equipos'] as $tabla) {
            Schema::table($tabla, fn (Blueprint $table) => $table->string('actualizado_nombre', 200)->nullable());
        }
        Schema::table('equipos', fn (Blueprint $table) => $table->dropUnique(['proyecto_id', 'codigo']));
        DB::statement('ALTER TABLE equipos ADD CONSTRAINT equipos_codigo_unico UNIQUE (proyecto_id, codigo) DEFERRABLE INITIALLY IMMEDIATE');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE equipos DROP CONSTRAINT equipos_codigo_unico');
        Schema::table('equipos', fn (Blueprint $table) => $table->unique(['proyecto_id', 'codigo']));
        foreach (['equipo_datos', 'equipos'] as $tabla) {
            Schema::table($tabla, fn (Blueprint $table) => $table->dropColumn('actualizado_nombre'));
        }
        Schema::dropIfExists('equipo_accesorios');
    }
};
