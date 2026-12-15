<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tipos de compra de cada empresa (ACTIVOS FIJOS, MERCADERÍAS, BIENES
 * INMUEBLES...). Es una lista: más adelante otras pantallas la usarán
 * (por ejemplo, para clasificar las compras).
 * Nombre en MAYÚSCULAS y código numérico (escrito a mano), ambos únicos
 * dentro de la empresa. No se borran: se desactivan.
 * Las empresas que ya existen reciben los tres iniciales.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tipos_compra', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->string('nombre', 100);
            $table->unsignedInteger('codigo');
            $table->boolean('activo')->default(true);
            $table->timestamps();

            $table->unique(['empresa_id', 'nombre']);
            $table->unique(['empresa_id', 'codigo']);
        });

        // Aunque falle el programa: reglas fijas en la base de datos.
        DB::statement("ALTER TABLE tipos_compra ADD CONSTRAINT tipos_compra_nombre_mayusculas
            CHECK (nombre = UPPER(nombre) AND nombre = BTRIM(nombre) AND nombre <> '')");
        DB::statement('ALTER TABLE tipos_compra ADD CONSTRAINT tipos_compra_codigo_valido CHECK (codigo >= 0)');

        $ahora = now();
        $iniciales = ['ACTIVOS FIJOS' => 1, 'MERCADERÍAS' => 2, 'BIENES INMUEBLES' => 3];
        foreach (DB::table('empresas')->pluck('id') as $empresaId) {
            foreach ($iniciales as $nombre => $codigo) {
                DB::table('tipos_compra')->insert([
                    'empresa_id' => $empresaId, 'nombre' => $nombre, 'codigo' => $codigo,
                    'activo' => true, 'created_at' => $ahora, 'updated_at' => $ahora,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tipos_compra');
    }
};
