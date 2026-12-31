<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Glosa que escribe Logística en «Programar pagos». Vacía: sale la de la orden (Orden::glosa). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('comprobantes', fn (Blueprint $t) => $t->string('glosa', 200)->nullable());
    }

    public function down(): void
    {
        Schema::table('comprobantes', fn (Blueprint $t) => $t->dropColumn('glosa'));
    }
};
