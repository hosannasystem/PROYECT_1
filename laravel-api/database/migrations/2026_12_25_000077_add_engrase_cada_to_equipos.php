<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Cada cuántas horas (pesado) o km (liviano) toca engrasar el equipo. Vacío = sin aviso. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('equipos', fn (Blueprint $table) => $table->decimal('engrase_cada', 9, 2)->nullable());
        DB::statement('ALTER TABLE equipos ADD CONSTRAINT equipos_engrase_cada_ok CHECK (engrase_cada > 0)');
    }

    public function down(): void
    {
        Schema::table('equipos', fn (Blueprint $table) => $table->dropColumn('engrase_cada'));
    }
};
