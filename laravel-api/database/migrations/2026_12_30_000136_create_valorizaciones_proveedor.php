<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Valorización de equipos (a proveedores), fase 2B.
 *
 * - valorizaciones_proveedor: una por contrato y periodo. Mientras es borrador
 *   (o devuelta) se calcula al abrirla; al enviarla se guarda en «hoja» tal
 *   como se envió, y así queda aunque después cambien el contrato o los partes.
 * - valorizacion_proveedor_items: lo que digitó quien elabora, por equipo. Lo
 *   vacío sale del sistema.
 * - valorizacion_proveedor_pasos: quién la envió, aprobó o devolvió.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('valorizaciones_proveedor', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->foreignId('proyecto_id')->constrained('proyectos')->restrictOnDelete();
            $table->foreignId('contrato_alquiler_id')->constrained('contratos_alquiler')->restrictOnDelete();
            $table->unsignedInteger('numero');
            $table->date('fecha');
            $table->date('desde');
            $table->date('hasta');
            $table->decimal('adelanto', 14, 2)->default(0);
            $table->decimal('amortizacion', 14, 2)->default(0);
            // Lo cobrado antes de usar el sistema; solo en la primera del contrato.
            $table->decimal('anterior_adelanto', 14, 2)->default(0);
            $table->decimal('anterior_amortizacion', 14, 2)->default(0);
            $table->string('estado', 10)->default('borrador');
            $table->char('opcion', 1)->nullable(); // la del proyecto al enviarla
            $table->unsignedSmallInteger('paso')->default(0); // aprobaciones que ya tiene
            $table->jsonb('hoja')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->string('elaborado_nombre', 200);
            $table->timestampTz('aprobada_en')->nullable();
            $table->timestamps();
            $table->unique(['contrato_alquiler_id', 'numero']);
            $table->index(['proyecto_id', 'estado']);
        });
        DB::statement("ALTER TABLE valorizaciones_proveedor ADD CONSTRAINT valorizaciones_proveedor_ok CHECK (numero > 0 AND hasta >= desde AND adelanto >= 0 AND amortizacion >= 0 AND anterior_adelanto >= 0 AND anterior_amortizacion >= 0
            AND estado IN ('borrador', 'enviada', 'devuelta', 'aprobada') AND (estado NOT IN ('enviada', 'aprobada') OR (hoja IS NOT NULL AND opcion IS NOT NULL)))");
        // Una sin terminar por contrato: el acumulado de la siguiente sale de las aprobadas.
        DB::statement("CREATE UNIQUE INDEX valorizaciones_proveedor_una_abierta ON valorizaciones_proveedor (contrato_alquiler_id) WHERE estado <> 'aprobada'");

        Schema::create('valorizacion_proveedor_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('valorizacion_proveedor_id')->constrained('valorizaciones_proveedor')->cascadeOnDelete();
            $table->foreignId('contrato_alquiler_item_id')->constrained('contrato_alquiler_items')->restrictOnDelete();
            $table->decimal('dias_no_disponibles', 5, 2)->default(0);
            $table->decimal('calentamiento', 8, 2)->nullable();
            $table->decimal('mantenimiento', 8, 2)->nullable();
            $table->decimal('horas_pagadas', 8, 2)->nullable();
            $table->decimal('horas_minimas_pagar', 8, 2)->nullable();
            $table->decimal('anterior_horas', 12, 2)->default(0);
            $table->decimal('anterior_monto', 14, 2)->default(0);
            $table->string('observacion', 500)->nullable();
            $table->timestamps();
            $table->unique(['valorizacion_proveedor_id', 'contrato_alquiler_item_id']);
            $table->index('contrato_alquiler_item_id');
        });

        Schema::create('valorizacion_proveedor_pasos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('valorizacion_proveedor_id')->constrained('valorizaciones_proveedor')->cascadeOnDelete();
            $table->string('papel', 20);
            $table->string('accion', 10);
            $table->string('nombre', 200);
            $table->string('motivo', 500)->nullable();
            $table->timestampTz('created_at');
        });
        DB::statement("ALTER TABLE valorizacion_proveedor_pasos ADD CONSTRAINT valorizacion_proveedor_pasos_ok CHECK (accion IN ('envio', 'aprobo', 'devolvio') AND (accion <> 'devolvio' OR btrim(coalesce(motivo, '')) <> ''))");
    }

    public function down(): void
    {
        Schema::dropIfExists('valorizacion_proveedor_pasos');
        Schema::dropIfExists('valorizacion_proveedor_items');
        Schema::dropIfExists('valorizaciones_proveedor');
    }
};
