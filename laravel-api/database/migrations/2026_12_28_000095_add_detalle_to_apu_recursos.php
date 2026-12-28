<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Material «solo detalle»: se agregó al APU sin precio, para decir con qué se
 * hará el trabajo (ESMALTE VERDE, 3 BALDE). No suma al precio y su cantidad no
 * se multiplica por el metrado. Distinto de un material con precio 0 escrito.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('apu_recursos', fn (Blueprint $table) => $table->boolean('detalle')->default(false));
        DB::statement("ALTER TABLE apu_recursos ADD CONSTRAINT apu_recursos_detalle_valido CHECK (NOT detalle OR (tipo = 'material' AND precio = 0 AND parcial = 0))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE apu_recursos DROP CONSTRAINT apu_recursos_detalle_valido');
        Schema::table('apu_recursos', fn (Blueprint $table) => $table->dropColumn('detalle'));
    }
};
