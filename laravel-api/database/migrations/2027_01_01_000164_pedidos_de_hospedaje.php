<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** «Pedido de hospedaje»: las habitaciones que se piden a un hotel para el personal de una obra, quién duerme en ellas y quién hace el pedido. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('responsables_hospedaje', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $t->foreignId('proyecto_id')->unique()->constrained('proyectos')->restrictOnDelete(); // uno por obra
            $t->foreignId('empleado_id')->constrained('empleados')->restrictOnDelete();
            $t->string('actualizado_nombre', 200);
            $t->timestamps();
            $t->index('empleado_id');
        });

        Schema::create('pedidos_hospedaje', function (Blueprint $t) {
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
            $t->date('desde'); // primera noche
            $t->date('hasta'); // última noche
            $t->time('hora_salida')->nullable();
            $t->time('hora_entrada')->nullable();
            $t->string('condiciones', 500)->nullable();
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
            $t->index('proveedor_id');
        });
        DB::statement('ALTER TABLE pedidos_hospedaje ADD CONSTRAINT pedidos_hospedaje_ok CHECK (correlativo > 0 AND hasta >= desde AND num_nonnulls(anulado_en, anulado_motivo, anulado_nombre) IN (0, 3))');

        Schema::create('pedido_hospedaje_habitaciones', function (Blueprint $t) {
            $t->id();
            $t->foreignId('pedido_hospedaje_id')->constrained('pedidos_hospedaje')->cascadeOnDelete();
            $t->string('tipo', 12);
            $t->unsignedSmallInteger('cantidad'); // habitaciones, todas las noches del pedido
            $t->unique(['pedido_hospedaje_id', 'tipo']);
        });
        DB::statement("ALTER TABLE pedido_hospedaje_habitaciones ADD CONSTRAINT pedido_hospedaje_habitaciones_ok CHECK (tipo IN ('simple', 'matrimonial', 'doble') AND cantidad > 0)");

        Schema::create('pedido_hospedaje_personas', function (Blueprint $t) {
            $t->id();
            $t->foreignId('pedido_hospedaje_id')->constrained('pedidos_hospedaje')->cascadeOnDelete();
            $t->string('tipo', 12); // en qué tipo de habitación duerme
            $t->foreignId('trabajador_id')->nullable()->constrained('trabajadores')->restrictOnDelete();
            $t->foreignId('empleado_id')->nullable()->constrained('empleados')->restrictOnDelete();
            $t->string('nombre', 200);
            $t->string('dni', 12)->nullable();
            $t->unique(['pedido_hospedaje_id', 'trabajador_id']);
            $t->unique(['pedido_hospedaje_id', 'empleado_id']);
            $t->index('trabajador_id');
            $t->index('empleado_id');
            $t->foreign(['pedido_hospedaje_id', 'tipo'])->references(['pedido_hospedaje_id', 'tipo'])->on('pedido_hospedaje_habitaciones')->cascadeOnDelete();
        });
        DB::statement('ALTER TABLE pedido_hospedaje_personas ADD CONSTRAINT pedido_hospedaje_personas_ok CHECK (num_nonnulls(trabajador_id, empleado_id) = 1)');
    }

    public function down(): void
    {
        Schema::dropIfExists('pedido_hospedaje_personas');
        Schema::dropIfExists('pedido_hospedaje_habitaciones');
        Schema::dropIfExists('pedidos_hospedaje');
        Schema::dropIfExists('responsables_hospedaje');
    }
};
