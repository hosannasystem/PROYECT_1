<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * «Complementar datos de material»: cómo se compra en el mercado un insumo del
 * APU que está en otra unidad (galón → balde, kg → varilla, pie² → pieza). Es
 * para toda la partida y no cambia el APU.
 *
 * - `apu_complementos`: lo que se comprará. Se une al insumo por su nombre y
 *   unidad (`clave`), porque los recursos del APU se vuelven a escribir cada
 *   vez que se guarda.
 * - `equivalencias_compra`: lo ya usado en la empresa (1 unidad de compra =
 *   tantas unidades del APU), para no escribirlo otra vez.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('apu_complementos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('presupuesto_partida_id')->constrained('presupuesto_partidas')->cascadeOnDelete();
            $table->string('clave', 330);           // insumo|unidad, sin tildes y en mayúsculas
            $table->string('insumo', 300);
            $table->string('unidad', 20);           // la del APU
            $table->unsignedInteger('orden');
            $table->string('descripcion', 300);     // ESMALTE COLOR VERDE
            $table->string('unidad_compra', 20);    // BALDE
            $table->decimal('equivale', 16, 6);     // 1 BALDE = 5 GALON
            $table->decimal('cantidad', 16, 4);
            $table->decimal('precio', 16, 4);       // de cada unidad de compra
            $table->decimal('parcial', 18, 2);
            $table->foreignId('actualizado_por')->constrained('empleados')->restrictOnDelete();
            $table->string('actualizado_nombre', 200);
            $table->timestamps();
            $table->index(['presupuesto_partida_id', 'clave', 'orden']);
        });
        DB::statement("ALTER TABLE apu_complementos ADD CONSTRAINT apu_complementos_valores_validos
            CHECK (equivale > 0 AND cantidad > 0 AND precio >= 0 AND parcial >= 0 AND descripcion = BTRIM(descripcion) AND descripcion <> ''
                AND unidad_compra = BTRIM(unidad_compra) AND unidad_compra <> '')");

        Schema::create('equivalencias_compra', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->cascadeOnDelete();
            $table->string('unidad_clave', 20);     // unidad del APU, normalizada
            $table->string('insumo_clave', 300);    // el último insumo con que se usó
            $table->string('clave', 330);           // descripción|unidad de compra, normalizadas
            $table->string('descripcion', 300);
            $table->string('unidad_compra', 20);
            $table->decimal('equivale', 16, 6);
            $table->decimal('precio', 16, 4);       // el último
            $table->timestamps();
            $table->unique(['empresa_id', 'unidad_clave', 'clave']);
        });
        DB::statement('ALTER TABLE equivalencias_compra ADD CONSTRAINT equivalencias_compra_valores_validos CHECK (equivale > 0 AND precio >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('equivalencias_compra');
        Schema::dropIfExists('apu_complementos');
    }
};
