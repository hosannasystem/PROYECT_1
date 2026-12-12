<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Empresas del sistema multi-empresa. Solo las crea el Super Admin.
 * No se borran: se desactivan con `activo` (decisión del negocio).
 * Provincia y departamento no se guardan: salen del código del distrito.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('empresas', function (Blueprint $table) {
            $table->id();
            $table->string('razon_social', 150);
            $table->char('ruc', 11)->unique();
            $table->string('direccion', 200);
            $table->char('distrito_id', 6);
            $table->string('correo', 150);
            $table->string('telefono', 15);
            $table->string('logo_path')->nullable();
            $table->boolean('activo')->default(true);
            $table->timestamps();

            $table->foreign('distrito_id')->references('id')->on('distritos');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('empresas');
    }
};
