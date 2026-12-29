<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Reprogramar: cada versión del cronograma, desde la 2, dice por qué se hizo. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cronogramas', fn (Blueprint $table) => $table->string('motivo', 500)->nullable());
        DB::statement('ALTER TABLE cronogramas ADD CONSTRAINT cronogramas_motivo CHECK ((version = 1) = (motivo IS NULL))');
    }

    public function down(): void
    {
        if (DB::table('cronogramas')->where('version', '>', 1)->exists()) {
            throw new RuntimeException('Ya hay cronogramas reprogramados: se perdería su motivo.');
        }
        DB::statement('ALTER TABLE cronogramas DROP CONSTRAINT cronogramas_motivo');
        Schema::table('cronogramas', fn (Blueprint $table) => $table->dropColumn('motivo'));
    }
};
