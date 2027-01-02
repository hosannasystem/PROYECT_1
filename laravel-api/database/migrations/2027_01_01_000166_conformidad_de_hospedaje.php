<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** «Conformidad» de un pedido de hospedaje: cada noche y tipo de habitación, cuántas estuvieron conformes y si se valoriza. Sin fila: todavía sin conformidad. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pedido_hospedaje_noches', function (Blueprint $t) {
            $t->id();
            $t->foreignId('pedido_hospedaje_id')->constrained('pedidos_hospedaje')->cascadeOnDelete();
            $t->date('fecha');
            $t->string('tipo', 12);
            $t->unsignedSmallInteger('cantidad'); // las pedidas de ese tipo
            $t->unsignedSmallInteger('conforme');
            $t->string('comentario', 200)->nullable();
            $t->boolean('valorizar'); // false: no se paga nada de ese tipo esa noche
            $t->string('conforme_nombre', 200);
            $t->timestamp('conforme_en');
            $t->unique(['pedido_hospedaje_id', 'fecha', 'tipo']);
            $t->foreign(['pedido_hospedaje_id', 'tipo'])->references(['pedido_hospedaje_id', 'tipo'])->on('pedido_hospedaje_habitaciones');
        });
        DB::statement('ALTER TABLE pedido_hospedaje_noches ADD CONSTRAINT pedido_hospedaje_noches_ok CHECK (conforme <= cantidad AND (valorizar OR comentario IS NOT NULL))');
    }

    public function down(): void
    {
        Schema::dropIfExists('pedido_hospedaje_noches');
    }
};
