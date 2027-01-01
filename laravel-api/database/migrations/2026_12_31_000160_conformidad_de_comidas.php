<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** «Conformidad» de cada comida de cada día de un pedido de alimentación: platos conformes, comentario y si se valoriza. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pedido_alimentacion_dias', function (Blueprint $t) {
            $t->unsignedSmallInteger('conforme')->nullable(); // null: todavía sin conformidad
            $t->string('comentario', 200)->nullable();
            $t->boolean('valorizar')->default(true); // false: no se paga nada de esa comida
            $t->string('conforme_nombre', 200)->nullable();
            $t->timestamp('conforme_en')->nullable();
        });
        DB::statement('ALTER TABLE pedido_alimentacion_dias ADD CONSTRAINT pedido_alimentacion_dias_conforme_ok CHECK (num_nonnulls(conforme, conforme_nombre, conforme_en) IN (0, 3)
            AND (conforme IS NULL OR conforme BETWEEN 0 AND cantidad) AND (conforme IS NOT NULL OR (comentario IS NULL AND valorizar)) AND (valorizar OR comentario IS NOT NULL))');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE pedido_alimentacion_dias DROP CONSTRAINT IF EXISTS pedido_alimentacion_dias_conforme_ok');
        Schema::table('pedido_alimentacion_dias', fn (Blueprint $t) => $t->dropColumn(['conforme', 'comentario', 'valorizar', 'conforme_nombre', 'conforme_en']));
    }
};
