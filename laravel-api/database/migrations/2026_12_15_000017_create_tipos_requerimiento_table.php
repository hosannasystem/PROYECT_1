<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tipos de requerimiento de cada empresa (SERVICIOS, MATERIALES...).
 * Nombre en MAYÚSCULAS y código numérico, ambos únicos dentro de la
 * empresa. Cada tipo dice qué tipo de orden genera (MATERIALES → COMPRA).
 * No se borran: se desactivan.
 * Las empresas que ya existen reciben los dos iniciales, si tienen el
 * tipo de orden correspondiente.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tipos_requerimiento', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->string('nombre', 100);
            $table->unsignedInteger('codigo');
            $table->foreignId('tipo_orden_id')->constrained('tipos_orden')->restrictOnDelete();
            $table->boolean('activo')->default(true);
            $table->timestamps();

            $table->unique(['empresa_id', 'nombre']);
            $table->unique(['empresa_id', 'codigo']);
        });

        // Aunque falle el programa: reglas fijas en la base de datos.
        DB::statement("ALTER TABLE tipos_requerimiento ADD CONSTRAINT tipos_requerimiento_nombre_mayusculas
            CHECK (nombre = UPPER(nombre) AND nombre = BTRIM(nombre) AND nombre <> '')");
        DB::statement('ALTER TABLE tipos_requerimiento ADD CONSTRAINT tipos_requerimiento_codigo_valido CHECK (codigo >= 0)');

        // nombre => [código, abreviatura del tipo de orden, nombre del tipo de orden]
        $iniciales = ['SERVICIOS' => [1, 'OS', 'SERVICIO'], 'MATERIALES' => [2, 'OC', 'COMPRA']];
        $ahora = now();
        foreach (DB::table('empresas')->pluck('id') as $empresaId) {
            foreach ($iniciales as $nombre => [$codigo, $abreviatura, $nombreOrden]) {
                $tipoOrdenId = DB::table('tipos_orden')->where('empresa_id', $empresaId)->where('abreviatura', $abreviatura)->value('id')
                    ?? DB::table('tipos_orden')->where('empresa_id', $empresaId)->where('nombre', $nombreOrden)->value('id');
                if ($tipoOrdenId === null) {
                    continue;
                }
                DB::table('tipos_requerimiento')->insert([
                    'empresa_id' => $empresaId, 'nombre' => $nombre, 'codigo' => $codigo,
                    'tipo_orden_id' => $tipoOrdenId, 'activo' => true,
                    'created_at' => $ahora, 'updated_at' => $ahora,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tipos_requerimiento');
    }
};
