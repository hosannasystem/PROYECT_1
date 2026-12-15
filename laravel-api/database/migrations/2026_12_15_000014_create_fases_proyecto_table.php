<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fases de proyecto de cada empresa (ESTUDIO, EJECUCIÓN, LIQUIDACIÓN...).
 * Es una lista: más adelante otras pantallas la usarán (por ejemplo, la
 * fase en que está un proyecto). No es el «estado» del proyecto.
 * Nombre en MAYÚSCULAS y código numérico (escrito a mano), ambos únicos
 * dentro de la empresa. No se borran: se desactivan.
 * Las empresas que ya existen reciben las cinco iniciales.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fases_proyecto', function (Blueprint $table) {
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
        DB::statement("ALTER TABLE fases_proyecto ADD CONSTRAINT fases_proyecto_nombre_mayusculas
            CHECK (nombre = UPPER(nombre) AND nombre = BTRIM(nombre) AND nombre <> '')");
        DB::statement('ALTER TABLE fases_proyecto ADD CONSTRAINT fases_proyecto_codigo_valido CHECK (codigo >= 0)');

        $ahora = now();
        $iniciales = ['ESTUDIO' => 1, 'EJECUCIÓN' => 2, 'LIQUIDACIÓN' => 3, 'OBSERVACIÓN' => 4, 'REVISIÓN' => 5];
        foreach (DB::table('empresas')->pluck('id') as $empresaId) {
            foreach ($iniciales as $nombre => $codigo) {
                DB::table('fases_proyecto')->insert([
                    'empresa_id' => $empresaId, 'nombre' => $nombre, 'codigo' => $codigo,
                    'activo' => true, 'created_at' => $ahora, 'updated_at' => $ahora,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('fases_proyecto');
    }
};
