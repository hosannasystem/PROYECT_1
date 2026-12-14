<?php

use App\Models\Area;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Áreas de cada empresa, en dos listas separadas por `tipo`
 * (corporativo / proyecto). No se borran: se desactivan.
 * `del_sistema`: «Gerente general», que no se renombra ni desactiva.
 * Las empresas que ya existen reciben las áreas iniciales.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('areas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->string('tipo', 20);
            $table->string('nombre', 100);
            $table->boolean('activo')->default(true);
            $table->boolean('del_sistema')->default(false);
            $table->timestamps();

            $table->unique(['empresa_id', 'tipo', 'nombre']);
        });

        foreach (DB::table('empresas')->pluck('id') as $empresaId) {
            Area::crearIniciales($empresaId);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('areas');
    }
};
