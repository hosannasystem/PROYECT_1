<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tipos de orden de cada empresa (COMPRA, SERVICIO, MANTENIMIENTO...).
 * Nombre y abreviatura (OC, OS, OM: servirá para numerar las órdenes)
 * se guardan en MAYÚSCULAS y no se repiten dentro de la empresa.
 * No se borran: se desactivan, para no dañar las órdenes que los usen.
 * Las empresas que ya existen reciben los tres iniciales.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tipos_orden', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->string('nombre', 100);
            $table->string('abreviatura', 10);
            $table->boolean('activo')->default(true);
            $table->timestamps();

            $table->unique(['empresa_id', 'nombre']);
            $table->unique(['empresa_id', 'abreviatura']);
        });

        // Aunque falle el programa: siempre en mayúsculas y sin espacios.
        DB::statement("ALTER TABLE tipos_orden ADD CONSTRAINT tipos_orden_nombre_mayusculas
            CHECK (nombre = UPPER(nombre) AND nombre = BTRIM(nombre) AND nombre <> '')");
        DB::statement("ALTER TABLE tipos_orden ADD CONSTRAINT tipos_orden_abreviatura_valida
            CHECK (abreviatura ~ '^[A-Z0-9]+$')");

        $ahora = now();
        foreach (DB::table('empresas')->pluck('id') as $empresaId) {
            foreach ([['COMPRA', 'OC'], ['SERVICIO', 'OS'], ['MANTENIMIENTO', 'OM']] as [$nombre, $abreviatura]) {
                DB::table('tipos_orden')->insert([
                    'empresa_id' => $empresaId, 'nombre' => $nombre, 'abreviatura' => $abreviatura,
                    'activo' => true, 'created_at' => $ahora, 'updated_at' => $ahora,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tipos_orden');
    }
};
