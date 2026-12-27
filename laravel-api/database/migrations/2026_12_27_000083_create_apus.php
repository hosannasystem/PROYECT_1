<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Hoja «APU» de Control de proyecto: el análisis de precio unitario de cada
 * partida del presupuesto (uno por partida) y sus recursos en 5 secciones.
 * El precio de la partida sale de su APU. La jornada (horas por día) es una
 * por presupuesto: cantidad por unidad = cuadrilla × jornada ÷ rendimiento.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('presupuestos', fn (Blueprint $table) => $table->decimal('jornada', 4, 2)->default(8)->after('moneda'));
        DB::statement('ALTER TABLE presupuestos ADD CONSTRAINT presupuestos_jornada_valida CHECK (jornada > 0 AND jornada <= 24)');

        Schema::create('apus', function (Blueprint $table) {
            $table->id();
            $table->foreignId('presupuesto_partida_id')->unique()->constrained('presupuesto_partidas')->cascadeOnDelete();
            $table->string('rendimiento_unidad', 30)->nullable(); // M2/DIA
            $table->decimal('rendimiento_mo', 16, 4)->nullable();
            $table->decimal('rendimiento_eq', 16, 4)->nullable();
            $table->decimal('precio', 16, 4)->default(0);         // suma de los parciales
            $table->foreignId('actualizado_por')->nullable()->constrained('empleados')->restrictOnDelete();
            $table->string('actualizado_nombre', 200)->nullable();
            $table->timestamps();
        });
        DB::statement('ALTER TABLE apus ADD CONSTRAINT apus_valores_validos
            CHECK (precio >= 0 AND (rendimiento_mo IS NULL OR rendimiento_mo > 0) AND (rendimiento_eq IS NULL OR rendimiento_eq > 0))');

        Schema::create('apu_recursos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('apu_id')->constrained('apus')->cascadeOnDelete();
            $table->unsignedInteger('orden');
            $table->string('tipo', 20);
            $table->string('descripcion', 300);
            $table->string('unidad', 20);
            $table->decimal('cuadrilla', 12, 4)->nullable();
            $table->decimal('cantidad', 20, 8);  // por unidad de partida (0.03 = 3 % en «%MO»)
            $table->decimal('precio', 18, 6);    // en «%MO», la mano de obra de la partida
            $table->decimal('parcial', 18, 6);
            $table->timestamps();
            $table->index(['apu_id', 'orden']);
        });
        DB::statement("ALTER TABLE apu_recursos ADD CONSTRAINT apu_recursos_valores_validos
            CHECK (tipo IN ('mano_obra', 'material', 'herramienta', 'equipo', 'subcontrato')
                AND descripcion = BTRIM(descripcion) AND descripcion <> '' AND unidad = BTRIM(unidad) AND unidad <> ''
                AND (cuadrilla IS NULL OR cuadrilla >= 0) AND cantidad >= 0 AND precio >= 0 AND parcial >= 0)");
    }

    public function down(): void
    {
        Schema::dropIfExists('apu_recursos');
        Schema::dropIfExists('apus');
        DB::statement('ALTER TABLE presupuestos DROP CONSTRAINT presupuestos_jornada_valida');
        Schema::table('presupuestos', fn (Blueprint $table) => $table->dropColumn('jornada'));
    }
};
