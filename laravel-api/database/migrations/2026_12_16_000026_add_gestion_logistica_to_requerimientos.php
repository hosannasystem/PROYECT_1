<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Quién de Logística pasó el requerimiento a «En proceso» y a «Atendido»
 * (las fechas ya estaban: en_proceso_en, atendido_en).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('requerimientos', function (Blueprint $table) {
            $table->foreignId('en_proceso_por')->nullable()->after('en_proceso_en')->constrained('empleados')->restrictOnDelete();
            $table->foreignId('atendido_por')->nullable()->after('atendido_en')->constrained('empleados')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('requerimientos', function (Blueprint $table) {
            $table->dropConstrainedForeignId('en_proceso_por');
            $table->dropConstrainedForeignId('atendido_por');
        });
    }
};
