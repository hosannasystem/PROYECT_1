<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** En cuánto pasaba la orden el presupuesto corporativo cuando se aprobó (App\Services\ControlCorporativo::excede). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orden_aprobaciones', fn (Blueprint $table) => $table->jsonb('pasa_presupuesto')->nullable());
    }

    public function down(): void
    {
        Schema::table('orden_aprobaciones', fn (Blueprint $table) => $table->dropColumn('pasa_presupuesto'));
    }
};
