<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Planilla mensual del régimen general de una obra: lo que costó cada persona del staff, del Excel que sube el administrador corporativo. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('planillas_mensuales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->foreignId('proyecto_id')->constrained('proyectos')->restrictOnDelete();
            $table->date('mes'); // su primer día
            $table->string('nomina', 100)->nullable();
            $table->decimal('total', 16, 2);
            $table->string('archivo', 200);
            $table->foreignId('subido_por')->nullable()->constrained('empleados')->nullOnDelete();
            $table->string('subido_nombre', 200);
            $table->timestamps();
            $table->unique(['proyecto_id', 'mes']);
        });
        DB::statement('ALTER TABLE planillas_mensuales ADD CONSTRAINT planillas_mensuales_valores CHECK (total >= 0 AND EXTRACT(DAY FROM mes) = 1)');
        Schema::create('planilla_mensual_personas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('planilla_mensual_id')->constrained('planillas_mensuales')->cascadeOnDelete();
            $table->unsignedSmallInteger('orden');
            $table->string('dni', 12);
            $table->string('nombre', 200);
            $table->string('cargo', 100)->nullable();
            $table->date('ingreso')->nullable();
            $table->decimal('monto', 14, 2);
            $table->unique(['planilla_mensual_id', 'dni']);
        });
        DB::statement('ALTER TABLE planilla_mensual_personas ADD CONSTRAINT planilla_mensual_personas_monto CHECK (monto >= 0)');
    }

    public function down(): void
    {
        if (DB::table('planillas_mensuales')->exists()) {
            throw new RuntimeException('Ya hay planillas mensuales subidas: al deshacer se perderían.');
        }
        Schema::dropIfExists('planilla_mensual_personas');
        Schema::dropIfExists('planillas_mensuales');
    }
};
