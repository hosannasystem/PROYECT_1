<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Órdenes (Bloque E2, fase 5): cuándo el proveedor abrió por primera vez la
 * orden en su portal (para que el logístico sepa que ya la vio).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ordenes', function (Blueprint $table) {
            $table->timestamp('vista_proveedor_en')->nullable()->after('whatsapp_en');
        });
    }

    public function down(): void
    {
        Schema::table('ordenes', function (Blueprint $table) {
            $table->dropColumn('vista_proveedor_en');
        });
    }
};
