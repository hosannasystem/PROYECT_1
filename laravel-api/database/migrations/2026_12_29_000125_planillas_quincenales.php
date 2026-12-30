<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** «Planilla quincenal» de una obra: lo que costó cada trabajador de construcción civil, del Excel que sube el administrador corporativo. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('planillas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->foreignId('proyecto_id')->constrained('proyectos')->restrictOnDelete();
            // El día 1 (hasta el 15) o el 16 (hasta fin de mes).
            $table->date('desde');
            $table->date('hasta');
            $table->string('nomina', 100)->nullable();
            $table->decimal('total', 16, 2);
            $table->string('archivo', 200);
            $table->foreignId('subido_por')->nullable()->constrained('empleados')->nullOnDelete();
            $table->string('subido_nombre', 200);
            $table->timestamps();
            $table->unique(['proyecto_id', 'desde']);
        });
        DB::statement("ALTER TABLE planillas ADD CONSTRAINT planillas_quincena CHECK (total >= 0 AND (
            (EXTRACT(DAY FROM desde) = 1 AND hasta = desde + 14)
            OR (EXTRACT(DAY FROM desde) = 16 AND hasta = (date_trunc('month', desde) + interval '1 month - 1 day')::date)))");
        // Por DNI: si el trabajador se registra después, igual se reconoce.
        Schema::create('planilla_trabajadores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('planilla_id')->constrained('planillas')->cascadeOnDelete();
            $table->unsignedSmallInteger('orden');
            $table->string('dni', 12);
            $table->string('nombre', 200);
            $table->date('ingreso')->nullable();
            $table->string('categoria', 100);
            $table->decimal('monto', 14, 2);
            $table->unique(['planilla_id', 'dni']);
        });
        DB::statement('ALTER TABLE planilla_trabajadores ADD CONSTRAINT planilla_trabajadores_monto CHECK (monto >= 0)');
    }

    public function down(): void
    {
        if (DB::table('planillas')->exists()) {
            throw new RuntimeException('Ya hay planillas subidas: al deshacer se perderían.');
        }
        Schema::dropIfExists('planilla_trabajadores');
        Schema::dropIfExists('planillas');
    }
};
