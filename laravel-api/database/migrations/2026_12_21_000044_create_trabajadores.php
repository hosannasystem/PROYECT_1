<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Vales, fase 5: TRABAJADORES DE OBRA (obreros) de cada proyecto, que
 * registra el área «Recursos humanos» (módulo nuevo recursos_humanos).
 * Lista simple por ahora (código N01, nombre, DNI y cargo opcionales,
 * activo); el módulo de Recursos Humanos la ampliará. Los adicionales usan
 * la lista de su proyecto: aquí solo hay proyectos principales.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trabajadores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas');
            $table->foreignId('proyecto_id')->constrained('proyectos');
            $table->string('codigo', 10);
            $table->string('nombre_completo', 200);
            $table->string('dni', 8)->nullable();
            $table->string('cargo', 100)->nullable();
            $table->boolean('activo')->default(true);
            $table->foreignId('actualizado_por')->nullable()->constrained('empleados')->nullOnDelete();
            $table->string('actualizado_nombre', 200)->nullable();
            $table->timestamps();
            $table->unique(['proyecto_id', 'codigo'], 'trabajadores_codigo_unico');
        });
        DB::statement("ALTER TABLE trabajadores ADD CONSTRAINT trabajadores_codigo_ok CHECK (codigo <> '' AND codigo = UPPER(codigo))");
        DB::statement("ALTER TABLE trabajadores ADD CONSTRAINT trabajadores_nombre_ok CHECK (btrim(nombre_completo) <> '')");
        DB::statement("ALTER TABLE trabajadores ADD CONSTRAINT trabajadores_dni_ok CHECK (dni IS NULL OR dni ~ '^[0-9]{8}$')");
        DB::statement('CREATE UNIQUE INDEX trabajadores_dni_unico ON trabajadores (proyecto_id, dni) WHERE dni IS NOT NULL');

        // El área inicial «Recursos humanos» ya trae el módulo (el gerente puede quitarlo en «Áreas»).
        DB::statement("UPDATE areas SET modulos = modulos || '[\"recursos_humanos\"]'::jsonb
            WHERE tipo = 'proyecto' AND nombre = 'Recursos humanos' AND NOT (modulos::jsonb @> '[\"recursos_humanos\"]'::jsonb)");
    }

    public function down(): void
    {
        Schema::dropIfExists('trabajadores');
        DB::statement("UPDATE areas SET modulos = (modulos::jsonb - 'recursos_humanos') WHERE modulos::jsonb @> '[\"recursos_humanos\"]'::jsonb");
    }
};
