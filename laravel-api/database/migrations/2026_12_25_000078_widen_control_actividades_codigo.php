<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** El código de una actividad de control puede ser el ítem del presupuesto (01.01.01.01): de 10 a 20 letras. */
return new class extends Migration
{
    public function up(): void
    {
        $this->largo(20);
    }

    /** Falla (sin perder nada) si ya hay códigos de más de 10 letras. */
    public function down(): void
    {
        $this->largo(10);
    }

    private function largo(int $n): void
    {
        foreach (['control_actividades', 'equipo_parte_actividades'] as $t) {
            Schema::table($t, fn (Blueprint $table) => $table->string('codigo', $n)->change());
        }
    }
};
