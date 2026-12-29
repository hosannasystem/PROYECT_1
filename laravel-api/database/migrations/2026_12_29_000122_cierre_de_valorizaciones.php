<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Ajustes con motivo, cierre por Control de proyecto y conformidad del residente. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('valorizaciones', function (Blueprint $table) {
            foreach (['cerrado', 'conforme', 'observado'] as $c) {
                $table->foreignId("{$c}_por")->nullable()->constrained('empleados')->nullOnDelete();
                $table->string("{$c}_nombre", 200)->nullable();
                $table->timestampTz("{$c}_en")->nullable();
            }
            $table->string('observacion', 500)->nullable();
            $table->unsignedInteger('cambios')->default(0); // para no dar conformidad a algo distinto de lo que se veía
        });
        DB::statement('ALTER TABLE valorizaciones ADD CONSTRAINT valorizaciones_cierre CHECK (conforme_en IS NULL OR cerrado_en IS NOT NULL)');

        // Lo que Control de proyecto decide valorizar en lugar de lo que sale de los reportes.
        Schema::create('valorizacion_ajustes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('valorizacion_id')->constrained('valorizaciones')->cascadeOnDelete();
            $table->foreignId('presupuesto_partida_id')->constrained('presupuesto_partidas')->restrictOnDelete();
            $table->decimal('metrado', 14, 4);
            $table->string('motivo', 500);
            $table->foreignId('ajustado_por')->nullable()->constrained('empleados')->nullOnDelete();
            $table->string('ajustado_nombre', 200);
            $table->timestamps();
            $table->unique(['valorizacion_id', 'presupuesto_partida_id']);
        });
        DB::statement('ALTER TABLE valorizacion_ajustes ADD CONSTRAINT valorizacion_ajustes_metrado CHECK (metrado >= 0)');

        // Los metrados de una valorización cerrada, fijos: propuesto (según reportes) y metrado (lo que se valoriza).
        Schema::create('valorizacion_metrados', function (Blueprint $table) {
            $table->foreignId('valorizacion_id')->constrained('valorizaciones')->cascadeOnDelete();
            $table->foreignId('presupuesto_partida_id')->constrained('presupuesto_partidas')->restrictOnDelete();
            $table->decimal('propuesto', 14, 4);
            $table->decimal('metrado', 14, 4);
            $table->primary(['valorizacion_id', 'presupuesto_partida_id']);
        });
    }

    public function down(): void
    {
        if (DB::table('valorizacion_ajustes')->exists() || DB::table('valorizaciones')->whereNotNull('cerrado_en')->exists()) {
            throw new RuntimeException('Ya hay ajustes o valorizaciones cerradas: al deshacer se perderían.');
        }
        Schema::dropIfExists('valorizacion_metrados');
        Schema::dropIfExists('valorizacion_ajustes');
        DB::statement('ALTER TABLE valorizaciones DROP CONSTRAINT IF EXISTS valorizaciones_cierre');
        Schema::table('valorizaciones', function (Blueprint $table) {
            foreach (['cerrado', 'conforme', 'observado'] as $c) {
                $table->dropConstrainedForeignId("{$c}_por");
                $table->dropColumn(["{$c}_nombre", "{$c}_en"]);
            }
            $table->dropColumn(['observacion', 'cambios']);
        });
    }
};
