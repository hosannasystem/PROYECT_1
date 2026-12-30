<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Contratos de alquiler de equipos (el presupuesto de la valorización a
 * proveedores): los digitan el administrador corporativo y el gerente. Una
 * línea por equipo, con las horas máquina contratadas y su tarifa sin IGV.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contratos_alquiler', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->foreignId('proyecto_id')->constrained('proyectos')->restrictOnDelete();
            $table->string('numero', 60);
            $table->string('proveedor', 200);
            $table->string('proveedor_ruc', 11)->nullable();
            $table->string('descripcion', 200);
            $table->date('desde');
            $table->date('hasta');
            $table->foreignId('moneda_id')->constrained('monedas')->restrictOnDelete();
            $table->decimal('igv', 5, 2); // en %
            $table->decimal('adelanto', 14, 2)->default(0); // sin IGV
            $table->unsignedInteger('version')->default(1);
            $table->string('creado_nombre', 200);
            $table->string('actualizado_nombre', 200);
            $table->timestamps();
            $table->unique(['empresa_id', 'numero']);
            $table->index('proyecto_id');
        });
        DB::statement("ALTER TABLE contratos_alquiler ADD CONSTRAINT contratos_alquiler_ok CHECK (btrim(numero) <> '' AND numero = upper(numero) AND btrim(proveedor) <> '' AND hasta >= desde AND igv >= 0 AND igv <= 100 AND adelanto >= 0)");

        Schema::create('contrato_alquiler_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contrato_alquiler_id')->constrained('contratos_alquiler')->cascadeOnDelete();
            $table->unsignedSmallInteger('orden');
            $table->foreignId('equipo_id')->constrained('equipos')->restrictOnDelete();
            $table->string('concepto', 200);
            $table->decimal('cantidad', 12, 2); // horas máquina
            $table->decimal('precio', 12, 2);   // por hora, sin IGV
            $table->decimal('horas_minimas', 8, 2)->nullable(); // al mes
            $table->timestamps();
            $table->unique(['contrato_alquiler_id', 'equipo_id']);
            $table->index('equipo_id');
        });
        DB::statement("ALTER TABLE contrato_alquiler_items ADD CONSTRAINT contrato_alquiler_items_ok CHECK (btrim(concepto) <> '' AND cantidad > 0 AND precio > 0 AND (horas_minimas IS NULL OR horas_minimas > 0))");
    }

    public function down(): void
    {
        Schema::dropIfExists('contrato_alquiler_items');
        Schema::dropIfExists('contratos_alquiler');
    }
};
