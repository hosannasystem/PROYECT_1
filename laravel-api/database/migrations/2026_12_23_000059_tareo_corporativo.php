<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tareo CORPORATIVO (oficina central): un tareo sin proyecto, uno por
 * empresa y mes, siempre de régimen común.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tareos', function (Blueprint $table) {
            $table->foreignId('proyecto_id')->nullable()->change();
        });
        DB::statement('CREATE UNIQUE INDEX tareos_corporativo_unico ON tareos (empresa_id, anio, mes) WHERE proyecto_id IS NULL');
        DB::statement("ALTER TABLE tareos ADD CONSTRAINT tareos_corporativo_ok CHECK (proyecto_id IS NOT NULL OR regimen = 'regimen_comun')");
    }

    public function down(): void
    {
        DB::table('tareos')->whereNull('proyecto_id')->delete();
        DB::statement('ALTER TABLE tareos DROP CONSTRAINT IF EXISTS tareos_corporativo_ok');
        DB::statement('DROP INDEX IF EXISTS tareos_corporativo_unico');
        Schema::table('tareos', function (Blueprint $table) {
            $table->foreignId('proyecto_id')->nullable(false)->change();
        });
    }
};
