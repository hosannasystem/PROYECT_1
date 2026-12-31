<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** A quién le vende la empresa y quién le presta (cajas y socios), y quién registra sus ingresos: clientes, ventas, préstamos y cobros. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clientes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $t->string('tipo', 10);
            $t->string('documento', 11);
            $t->string('razon_social', 200);
            $t->string('direccion', 200)->nullable();
            $t->string('contacto', 150)->nullable();
            $t->string('telefono', 15)->nullable();
            $t->string('correo', 150)->nullable();
            $t->boolean('activo')->default(true);
            $t->string('actualizado_nombre', 200);
            $t->timestamps();
            $t->unique(['empresa_id', 'documento']);
        });
        DB::statement("ALTER TABLE clientes ADD CONSTRAINT clientes_ok CHECK (tipo IN ('CLIENTE', 'CAJA', 'SOCIO') AND documento ~ '^([0-9]{8}|[0-9]{11})$' AND btrim(razon_social) <> '')");
        Schema::table('empresas', fn (Blueprint $t) => $t->string('ingresos_por', 25)->default('tesorero'));
        DB::statement("ALTER TABLE empresas ADD CONSTRAINT empresas_ingresos_por_valida CHECK (ingresos_por IN ('gerente', 'gerente_tesorero', 'tesorero', 'todos', 'gerente_administrador', 'administrador'))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE empresas DROP CONSTRAINT empresas_ingresos_por_valida');
        Schema::table('empresas', fn (Blueprint $t) => $t->dropColumn('ingresos_por'));
        Schema::dropIfExists('clientes');
    }
};
