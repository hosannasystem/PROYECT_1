<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Catálogo de materiales de cada empresa (hoja «1.1 Crear catálogo»).
 * Dos niveles: código + descripción principal (AN, ANDAMIO ACROS) y,
 * opcional, subcódigo + descripción específica (ME1, MESA DE ANDAMIO).
 * Lo que no se repite en la empresa es código + subcódigo (sin subcódigo
 * cuenta como uno más). Unidad y grupo salen de sus listas; la marca es
 * texto libre. Todo en MAYÚSCULAS. Se puede borrar mientras no se haya
 * usado; después, solo desactivar. Empieza vacío.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('materiales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->string('codigo', 20);
            $table->string('descripcion', 200);
            $table->string('subcodigo', 20)->nullable();
            $table->string('descripcion_especifica', 200)->nullable();
            $table->foreignId('unidad_medida_id')->constrained('unidades_medida')->restrictOnDelete();
            $table->string('marca', 100)->nullable();
            $table->foreignId('grupo_material_id')->constrained('grupos_material')->restrictOnDelete();
            $table->boolean('activo')->default(true);
            $table->timestamps();

            $table->index(['empresa_id', 'grupo_material_id']);
        });

        // Código + subcódigo únicos en la empresa; «sin subcódigo» cuenta como un valor más.
        DB::statement('CREATE UNIQUE INDEX materiales_empresa_id_codigo_subcodigo_unique
            ON materiales (empresa_id, codigo, subcodigo) NULLS NOT DISTINCT');

        // Aunque falle el programa: reglas fijas en la base de datos.
        DB::statement("ALTER TABLE materiales ADD CONSTRAINT materiales_codigo_valido
            CHECK (codigo ~ '^[A-Z0-9][A-Z0-9._/-]*$' AND (subcodigo IS NULL OR subcodigo ~ '^[A-Z0-9][A-Z0-9._/-]*$'))");
        foreach (['descripcion', 'descripcion_especifica', 'marca'] as $col) {
            DB::statement("ALTER TABLE materiales ADD CONSTRAINT materiales_{$col}_mayusculas
                CHECK ({$col} IS NULL OR ({$col} = UPPER({$col}) AND {$col} = BTRIM({$col}) AND {$col} <> ''))");
        }
        DB::statement('ALTER TABLE materiales ADD CONSTRAINT materiales_subcodigo_con_descripcion
            CHECK ((subcodigo IS NULL) = (descripcion_especifica IS NULL))');
    }

    public function down(): void
    {
        Schema::dropIfExists('materiales');
    }
};
