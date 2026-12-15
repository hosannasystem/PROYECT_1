<?php

use App\Models\GrupoMaterial;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Grupos de material de cada empresa (CONSTRUCCIÓN, ÚTILES DE OFICINA...),
 * para ordenar y filtrar el catálogo de materiales. Nombre en MAYÚSCULAS,
 * sin repetirse dentro de la empresa. No se borran: se desactivan.
 * Las empresas que ya existen reciben los iniciales.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('grupos_material', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->string('nombre', 100);
            $table->boolean('activo')->default(true);
            $table->timestamps();

            $table->unique(['empresa_id', 'nombre']);
        });

        DB::statement("ALTER TABLE grupos_material ADD CONSTRAINT grupos_material_nombre_mayusculas
            CHECK (nombre = UPPER(nombre) AND nombre = BTRIM(nombre) AND nombre <> '')");

        foreach (DB::table('empresas')->pluck('id') as $empresaId) {
            GrupoMaterial::crearIniciales($empresaId);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('grupos_material');
    }
};
