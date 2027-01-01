<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** «Rol de comidas»: qué dará el proveedor en cada comida de un pedido de alimentación, y su aprobación. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pedidos_alimentacion', function (Blueprint $t) {
            $t->string('rol_estado', 12)->default('por_llenar');
            $t->jsonb('rol_platos')->nullable(); // «2026-12-28|almuerzo» => ARROZ CON POLLO
            $t->timestamp('rol_enviado_en')->nullable();
            $t->string('rol_revisado_nombre', 200)->nullable();
            $t->timestamp('rol_revisado_en')->nullable();
            $t->string('rol_motivo', 300)->nullable(); // por qué se observó
        });
        DB::statement("ALTER TABLE pedidos_alimentacion ADD CONSTRAINT pedidos_alimentacion_rol_ok CHECK (rol_estado IN ('por_llenar', 'enviado', 'aprobado', 'observado')
            AND (rol_estado = 'por_llenar' OR rol_enviado_en IS NOT NULL) AND (rol_estado <> 'observado' OR rol_motivo IS NOT NULL) AND (rol_estado NOT IN ('aprobado', 'observado') OR num_nonnulls(rol_revisado_nombre, rol_revisado_en) = 2))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE pedidos_alimentacion DROP CONSTRAINT IF EXISTS pedidos_alimentacion_rol_ok');
        Schema::table('pedidos_alimentacion', fn (Blueprint $t) => $t->dropColumn(['rol_estado', 'rol_platos', 'rol_enviado_en', 'rol_revisado_nombre', 'rol_revisado_en', 'rol_motivo']));
    }
};
