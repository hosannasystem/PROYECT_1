<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Comprobantes de los proveedores (Bloque E3, hoja «5. Mis comprobantes /
 * 5.1 Registrar comprobante»).
 *
 * El proveedor registra el comprobante (factura, boleta…) de una orden que
 * Logística le envió: tipo, serie, número, fecha de emisión y monto; la
 * detracción (tasa, detracción y corriente en soles, que suman el monto, y
 * el código de la cuenta de detracciones), y la guía (opcional). Al ENVIAR
 * adjunta el PDF y el XML: viajan por correo a los «Correos de recepción» y
 * NO se guardan en el servidor (solo sus nombres, para saber qué se mandó).
 *
 * - Número: correlativo por empresa y año (00001-2026).
 * - Estados: borrador (se puede editar) → enviado (ya no) → anulado (con
 *   motivo; el proveedor registra otro).
 * - Una orden puede tener varios comprobantes; la suma de los no anulados
 *   no pasa el total de la orden (lo revisa el sistema).
 * - El mismo comprobante (tipo + serie + número) no se registra dos veces
 *   para el proveedor mientras no esté anulado.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('comprobantes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->unsignedInteger('correlativo');
            $table->unsignedSmallInteger('anio');
            $table->foreignId('orden_id')->constrained('ordenes')->restrictOnDelete();
            $table->foreignId('proveedor_id')->constrained('proveedores')->restrictOnDelete();
            // Comprobante
            $table->foreignId('tipo_comprobante_id')->constrained('tipos_comprobante')->restrictOnDelete();
            $table->string('tipo_comprobante', 100); // copia del nombre
            $table->string('serie', 10);
            $table->string('numero', 20);
            $table->date('fecha_emision');
            $table->foreignId('moneda_id')->constrained('monedas')->restrictOnDelete(); // la de la orden
            $table->decimal('monto', 14, 2);
            // Detracción (opcional): detracción + corriente = monto
            $table->decimal('detraccion_tasa', 5, 2)->nullable();
            $table->decimal('detraccion', 14, 2)->nullable();
            $table->decimal('corriente', 14, 2)->nullable();
            $table->string('detraccion_cuenta', 30)->nullable();
            // Guía (opcional)
            $table->string('guia_serie', 10)->nullable();
            $table->string('guia_numero', 20)->nullable();
            $table->date('guia_fecha')->nullable();
            // Estado y envío
            $table->string('estado', 10)->default('borrador');
            $table->timestamp('enviado_en')->nullable();
            $table->jsonb('archivos')->nullable(); // nombres de los archivos enviados (no se guardan)
            $table->jsonb('correo_destinos')->nullable(); // a quién le llegó el correo
            $table->timestamp('correo_enviado_en')->nullable();
            $table->string('correo_error', 300)->nullable();
            $table->string('motivo_anulacion', 300)->nullable();
            $table->timestamp('anulado_en')->nullable();
            $table->timestamps();

            $table->unique(['empresa_id', 'anio', 'correlativo']);
            $table->index(['empresa_id', 'estado']);
            $table->index('orden_id');
            $table->index('proveedor_id');
        });

        DB::statement("ALTER TABLE comprobantes ADD CONSTRAINT comprobantes_valores_validos
            CHECK (correlativo >= 1 AND anio BETWEEN 2000 AND 2999 AND monto > 0
                AND estado IN ('borrador', 'enviado', 'anulado'))");
        DB::statement("ALTER TABLE comprobantes ADD CONSTRAINT comprobantes_textos_mayusculas
            CHECK (serie = UPPER(serie) AND serie = BTRIM(serie) AND serie <> ''
                AND numero = BTRIM(numero) AND numero <> ''
                AND (guia_serie IS NULL OR (guia_serie = UPPER(guia_serie) AND guia_serie = BTRIM(guia_serie) AND guia_serie <> ''))
                AND (guia_numero IS NULL OR (guia_numero = BTRIM(guia_numero) AND guia_numero <> ''))
                AND (detraccion_cuenta IS NULL OR (detraccion_cuenta = UPPER(detraccion_cuenta) AND detraccion_cuenta = BTRIM(detraccion_cuenta) AND detraccion_cuenta <> '')))");
        // Detracción: todo o nada; detracción + corriente = monto; tasa entre 0 y 100.
        DB::statement("ALTER TABLE comprobantes ADD CONSTRAINT comprobantes_detraccion_completa
            CHECK ((detraccion IS NULL AND corriente IS NULL AND detraccion_tasa IS NULL AND detraccion_cuenta IS NULL)
                OR (detraccion IS NOT NULL AND corriente IS NOT NULL AND detraccion_cuenta IS NOT NULL
                    AND detraccion > 0 AND corriente >= 0 AND detraccion + corriente = monto
                    AND (detraccion_tasa IS NULL OR (detraccion_tasa > 0 AND detraccion_tasa <= 100))))");
        // Guía: los tres datos juntos o ninguno.
        DB::statement("ALTER TABLE comprobantes ADD CONSTRAINT comprobantes_guia_completa
            CHECK ((guia_serie IS NULL AND guia_numero IS NULL AND guia_fecha IS NULL)
                OR (guia_serie IS NOT NULL AND guia_numero IS NOT NULL AND guia_fecha IS NOT NULL))");
        DB::statement("ALTER TABLE comprobantes ADD CONSTRAINT comprobantes_estado_completo
            CHECK ((estado = 'borrador' OR enviado_en IS NOT NULL)
                AND (estado <> 'anulado' OR (anulado_en IS NOT NULL AND motivo_anulacion IS NOT NULL AND motivo_anulacion <> '')))");
        // El mismo comprobante del proveedor, una sola vez (sin contar anulados).
        DB::statement("CREATE UNIQUE INDEX comprobantes_unico_vigente ON comprobantes
            (empresa_id, proveedor_id, tipo_comprobante_id, serie, numero) WHERE estado <> 'anulado'");
    }

    public function down(): void
    {
        Schema::dropIfExists('comprobantes');
    }
};
