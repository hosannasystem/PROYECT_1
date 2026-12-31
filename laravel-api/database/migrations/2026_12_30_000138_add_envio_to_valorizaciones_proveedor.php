<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Correo de la valorización aprobada al proveedor: cuándo, a qué correo, quién lo mandó y por qué falló la última vez. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('valorizaciones_proveedor', function (Blueprint $table) {
            $table->timestamp('correo_enviado_en')->nullable();
            $table->string('correo_destino', 150)->nullable();
            $table->string('correo_enviado_por', 200)->nullable();
            $table->string('correo_error', 300)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('valorizaciones_proveedor', fn (Blueprint $table) => $table->dropColumn(['correo_enviado_en', 'correo_destino', 'correo_enviado_por', 'correo_error']));
    }
};
