<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** «Pedido de alimentación»: los platos que un área de la obra pide a un proveedor, día por día. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pedidos_alimentacion', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $t->foreignId('proyecto_id')->constrained('proyectos')->restrictOnDelete();
            $t->foreignId('area_id')->constrained('areas')->restrictOnDelete();
            $t->foreignId('empleado_id')->constrained('empleados')->restrictOnDelete(); // quien lo solicitó
            $t->foreignId('proveedor_id')->constrained('proveedores')->restrictOnDelete();
            $t->foreignId('requerimiento_id')->nullable()->constrained('requerimientos')->restrictOnDelete(); // su referencia
            $t->foreignId('fase_proyecto_id')->constrained('fases_proyecto')->restrictOnDelete();
            $t->unsignedSmallInteger('anio');
            $t->unsignedInteger('correlativo');
            $t->date('desde');
            $t->date('hasta');
            $t->string('obs_desayuno', 300)->nullable();
            $t->string('obs_almuerzo', 300)->nullable();
            $t->string('obs_cena', 300)->nullable();
            // Copia: el pedido dice lo mismo aunque luego cambien de área o de nombre.
            $t->string('solicitante_nombre', 200);
            $t->string('area_nombre', 100);
            $t->string('actualizado_nombre', 200)->nullable();
            $t->timestamp('anulado_en')->nullable();
            $t->string('anulado_motivo', 300)->nullable();
            $t->string('anulado_nombre', 200)->nullable();
            $t->timestamps();
            $t->unique(['proyecto_id', 'anio', 'correlativo']);
            $t->index(['empresa_id', 'desde']);
            $t->index(['area_id', 'proyecto_id', 'desde']);
            $t->index('proveedor_id');
        });
        DB::statement('ALTER TABLE pedidos_alimentacion ADD CONSTRAINT pedidos_alimentacion_ok CHECK (correlativo > 0 AND hasta >= desde AND num_nonnulls(anulado_en, anulado_motivo, anulado_nombre) IN (0, 3))');

        Schema::create('pedido_alimentacion_dias', function (Blueprint $t) {
            $t->id();
            $t->foreignId('pedido_alimentacion_id')->constrained('pedidos_alimentacion')->cascadeOnDelete();
            $t->date('fecha');
            $t->string('comida', 10);
            $t->unsignedSmallInteger('cantidad'); // platos
            $t->unique(['pedido_alimentacion_id', 'fecha', 'comida']);
        });
        DB::statement("ALTER TABLE pedido_alimentacion_dias ADD CONSTRAINT pedido_alimentacion_dias_ok CHECK (comida IN ('desayuno', 'almuerzo', 'cena') AND cantidad > 0)");
    }

    public function down(): void
    {
        Schema::dropIfExists('pedido_alimentacion_dias');
        Schema::dropIfExists('pedidos_alimentacion');
    }
};
