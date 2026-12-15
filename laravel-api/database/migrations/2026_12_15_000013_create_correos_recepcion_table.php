<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Correos de cada empresa que reciben las facturas y guías de los
 * proveedores. Más adelante, en Logística, el proveedor subirá el XML y
 * el PDF a HOSANNA SYSTEM y el sistema los enviará a estos correos (sin
 * guardar los archivos).
 * El correo va en minúsculas y no se repite dentro de la empresa.
 * `recibe`: facturas, guias o ambos. No se borran: se desactivan.
 * Todas las empresas empiezan con la lista vacía.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('correos_recepcion', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->string('correo', 150);
            $table->string('recibe', 10)->default('ambos');
            $table->boolean('activo')->default(true);
            $table->timestamps();

            $table->unique(['empresa_id', 'correo']);
        });

        // Aunque falle el programa: siempre en minúsculas y con forma de correo.
        DB::statement("ALTER TABLE correos_recepcion ADD CONSTRAINT correos_recepcion_correo_valido
            CHECK (correo = LOWER(correo) AND correo ~ '^[^@\\s]+@[^@\\s]+\\.[^@\\s]+$')");
        DB::statement("ALTER TABLE correos_recepcion ADD CONSTRAINT correos_recepcion_recibe_valido
            CHECK (recibe IN ('facturas', 'guias', 'ambos'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('correos_recepcion');
    }
};
