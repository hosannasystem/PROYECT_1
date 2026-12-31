<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Otras consideraciones de cada equipo valorizado: [{ tipo, descripcion, cantidad }]. Tipos en ValorizacionProveedorItem. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('valorizacion_proveedor_items', fn (Blueprint $table) => $table->jsonb('consideraciones')->nullable());
    }

    public function down(): void
    {
        Schema::table('valorizacion_proveedor_items', fn (Blueprint $table) => $table->dropColumn('consideraciones'));
    }
};
