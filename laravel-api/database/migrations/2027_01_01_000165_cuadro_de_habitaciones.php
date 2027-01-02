<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** «Cuadro de habitaciones»: el número de cada habitación de un pedido de hospedaje y quién duerme en ella; lo escribe el hotel. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pedido_hospedaje_cuartos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('pedido_hospedaje_id')->constrained('pedidos_hospedaje')->cascadeOnDelete();
            $t->string('tipo', 12);
            $t->string('numero', 10);
            $t->unique(['pedido_hospedaje_id', 'numero']);
            $t->index('numero');
            $t->foreign(['pedido_hospedaje_id', 'tipo'])->references(['pedido_hospedaje_id', 'tipo'])->on('pedido_hospedaje_habitaciones')->cascadeOnDelete();
        });
        DB::statement("ALTER TABLE pedido_hospedaje_cuartos ADD CONSTRAINT pedido_hospedaje_cuartos_ok CHECK (numero <> '')");
        Schema::table('pedido_hospedaje_personas', fn (Blueprint $t) => $t->foreignId('cuarto_id')->nullable()->index()->constrained('pedido_hospedaje_cuartos')->nullOnDelete());
        Schema::table('pedidos_hospedaje', fn (Blueprint $t) => $t->timestamp('cuadro_en')->nullable()); // cuándo lo guardó el hotel
    }

    public function down(): void
    {
        Schema::table('pedidos_hospedaje', fn (Blueprint $t) => $t->dropColumn('cuadro_en'));
        Schema::table('pedido_hospedaje_personas', fn (Blueprint $t) => $t->dropConstrainedForeignId('cuarto_id'));
        Schema::dropIfExists('pedido_hospedaje_cuartos');
    }
};
