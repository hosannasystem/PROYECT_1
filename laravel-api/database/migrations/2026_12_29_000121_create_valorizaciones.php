<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Valorizaciones de una obra: qué fechas entran en cada una y cómo se cierran (fin de mes o un día de corte). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('valorizaciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->foreignId('proyecto_id')->constrained('proyectos')->restrictOnDelete();
            $table->unsignedSmallInteger('numero');
            $table->date('desde');
            $table->date('hasta');
            $table->unsignedSmallInteger('dia_corte')->nullable(); // null = mes cerrado
            $table->foreignId('creado_por')->nullable()->constrained('empleados')->nullOnDelete();
            $table->string('creado_nombre', 200);
            $table->timestamps();
            $table->unique(['proyecto_id', 'numero']);
        });
        DB::statement('ALTER TABLE valorizaciones ADD CONSTRAINT valorizaciones_valores CHECK (numero >= 1 AND desde <= hasta AND (dia_corte IS NULL OR dia_corte BETWEEN 1 AND 30))');
    }

    public function down(): void
    {
        if (DB::table('valorizaciones')->exists()) {
            throw new RuntimeException('Ya hay valorizaciones: al quitar la tabla se perderían.');
        }
        Schema::dropIfExists('valorizaciones');
    }
};
