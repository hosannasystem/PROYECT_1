<?php

use App\Models\UnidadMedida;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Unidades de medida de cada empresa (UNIDAD/UND, BOLSA/BLS, MILLAR/MLL...),
 * para el catálogo de materiales. Nombre y abreviatura en MAYÚSCULAS, sin
 * repetirse dentro de la empresa. No se borran: se desactivan.
 * Las empresas que ya existen reciben las iniciales.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('unidades_medida', function (Blueprint $table) {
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
        DB::statement("ALTER TABLE unidades_medida ADD CONSTRAINT unidades_medida_nombre_mayusculas
            CHECK (nombre = UPPER(nombre) AND nombre = BTRIM(nombre) AND nombre <> '')");
        DB::statement("ALTER TABLE unidades_medida ADD CONSTRAINT unidades_medida_abreviatura_valida
            CHECK (abreviatura ~ '^[A-Z0-9]+$')");

        foreach (DB::table('empresas')->pluck('id') as $empresaId) {
            UnidadMedida::crearIniciales($empresaId);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('unidades_medida');
    }
};
