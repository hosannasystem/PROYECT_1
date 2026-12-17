<?php

use App\Models\CondicionPago;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Órdenes de compra y de servicio (Bloque E2 de Logística), según las hojas
 * del usuario.
 *
 * - `empresas.aprobacion_ordenes`: quién aprueba las órdenes, lo elige el
 *   gerente: gerente | administrador | ambos (primero el administrador y
 *   luego el gerente). Por defecto, el gerente. Administrador = de obra del
 *   proyecto (órdenes de proyecto) o corporativo (órdenes corporativas).
 * - `condiciones_pago`: lista del logístico (CONTADO, CRÉDITO A 30 DÍAS...).
 * - `terminos_orden`: términos y condiciones, una lista por tipo de orden;
 *   los escribe el logístico. Cada orden guarda su copia.
 * - `ordenes`: número = correlativo por tipo de orden y año (00001-2026).
 *   Se hace con los productos que el proveedor ya atendió (OK).
 *   Estados: borrador → por_aprobar → aprobada → enviada (al proveedor);
 *   por_aprobar → rechazada (vuelve al logístico, corrige y la manda otra
 *   vez); además anulada.
 * - `orden_items`: productos de la orden, con su precio. Un producto del
 *   requerimiento está a lo más en una orden vigente (no anulada).
 * - `orden_aprobaciones`: historial de decisiones (administrador y gerente)
 *   por cada vez que la orden se manda a aprobar (ronda).
 */
return new class extends Migration
{
    public function up(): void
    {
        // 1) Quién aprueba las órdenes (configuración del gerente).
        Schema::table('empresas', function (Blueprint $table) {
            $table->string('aprobacion_ordenes', 15)->default('gerente');
        });
        DB::statement("ALTER TABLE empresas ADD CONSTRAINT empresas_aprobacion_ordenes_valida
            CHECK (aprobacion_ordenes IN ('gerente', 'administrador', 'ambos'))");

        // 2) Condiciones de pago.
        Schema::create('condiciones_pago', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->string('nombre', 100);
            $table->boolean('activo')->default(true);
            $table->timestamps();

            $table->unique(['empresa_id', 'nombre']);
        });
        DB::statement("ALTER TABLE condiciones_pago ADD CONSTRAINT condiciones_pago_nombre_mayusculas
            CHECK (nombre = UPPER(nombre) AND nombre = BTRIM(nombre) AND nombre <> '')");

        // 3) Términos y condiciones por tipo de orden.
        Schema::create('terminos_orden', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->foreignId('tipo_orden_id')->constrained('tipos_orden')->restrictOnDelete();
            $table->unsignedSmallInteger('item');
            $table->string('texto', 500);
            $table->timestamps();

            $table->unique(['tipo_orden_id', 'item']);
            $table->index('empresa_id');
        });
        DB::statement('ALTER TABLE terminos_orden ADD CONSTRAINT terminos_orden_item_valido CHECK (item >= 1)');
        DB::statement("ALTER TABLE terminos_orden ADD CONSTRAINT terminos_orden_texto_mayusculas
            CHECK (texto = UPPER(texto) AND texto = BTRIM(texto) AND texto <> '')");

        // 4) Órdenes.
        Schema::create('ordenes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->foreignId('tipo_orden_id')->constrained('tipos_orden')->restrictOnDelete();
            $table->unsignedInteger('correlativo');
            $table->unsignedSmallInteger('anio');
            $table->date('fecha'); // fecha de elaboración (hora de Perú)
            $table->foreignId('requerimiento_id')->constrained('requerimientos')->restrictOnDelete();
            $table->foreignId('requerimiento_envio_id')->constrained('requerimiento_envios')->restrictOnDelete();
            $table->foreignId('proveedor_id')->constrained('proveedores')->restrictOnDelete();
            $table->foreignId('proyecto_id')->nullable()->constrained('proyectos')->restrictOnDelete(); // null = corporativa
            $table->foreignId('moneda_id')->constrained('monedas')->restrictOnDelete();
            $table->foreignId('condicion_pago_id')->constrained('condiciones_pago')->restrictOnDelete();
            $table->string('condicion_pago', 100); // copia del nombre
            // Los precios de la orden incluyen IGV (como el modelo del usuario) o no.
            $table->boolean('incluye_igv')->default(true);
            $table->decimal('subtotal', 14, 2)->default(0);
            $table->decimal('igv', 14, 2)->default(0);
            $table->decimal('total', 14, 2)->default(0);
            $table->jsonb('terminos')->default('[]'); // copia de los términos del tipo de orden
            $table->string('estado', 15)->default('borrador');
            // Elaborado por (logístico).
            $table->foreignId('empleado_id')->constrained('empleados')->restrictOnDelete();
            $table->string('elaborado_nombre', 200);
            $table->string('elaborado_cargo', 100);
            // Aprobación: copia de la configuración al mandarla a aprobar.
            $table->string('modo_aprobacion', 15)->nullable();
            $table->unsignedSmallInteger('ronda')->default(0); // veces que se mandó a aprobar
            $table->timestamp('enviada_aprobacion_en')->nullable();
            $table->timestamp('aprobada_en')->nullable();
            $table->timestamp('rechazada_en')->nullable();
            $table->string('motivo_rechazo', 300)->nullable(); // último rechazo
            // Envío al proveedor.
            $table->timestamp('enviada_proveedor_en')->nullable();
            $table->timestamp('correo_enviado_en')->nullable();
            $table->string('correo_error', 300)->nullable();
            $table->timestamp('whatsapp_en')->nullable();
            // Anulación.
            $table->string('motivo_anulacion', 300)->nullable();
            $table->timestamp('anulada_en')->nullable();
            $table->timestamps();

            $table->unique(['empresa_id', 'tipo_orden_id', 'anio', 'correlativo']);
            $table->index(['empresa_id', 'estado']);
            $table->index('requerimiento_id');
            $table->index('proveedor_id');
        });
        DB::statement("ALTER TABLE ordenes ADD CONSTRAINT ordenes_valores_validos
            CHECK (correlativo >= 1 AND anio BETWEEN 2000 AND 2999
               AND estado IN ('borrador', 'por_aprobar', 'rechazada', 'aprobada', 'enviada', 'anulada')
               AND (modo_aprobacion IS NULL OR modo_aprobacion IN ('gerente', 'administrador', 'ambos'))
               AND subtotal >= 0 AND igv >= 0 AND total = subtotal + igv
               AND jsonb_typeof(terminos) = 'array')");
        DB::statement("ALTER TABLE ordenes ADD CONSTRAINT ordenes_estado_completo
            CHECK ((estado NOT IN ('por_aprobar', 'aprobada', 'enviada') OR (modo_aprobacion IS NOT NULL AND enviada_aprobacion_en IS NOT NULL AND ronda >= 1))
               AND ((estado IN ('aprobada', 'enviada')) = (aprobada_en IS NOT NULL) OR estado = 'anulada')
               AND (estado <> 'rechazada' OR (motivo_rechazo IS NOT NULL AND rechazada_en IS NOT NULL))
               AND ((estado = 'enviada') = (enviada_proveedor_en IS NOT NULL) OR estado = 'anulada')
               AND ((estado = 'anulada') = (anulada_en IS NOT NULL))
               AND ((estado = 'anulada') = (motivo_anulacion IS NOT NULL)))");
        foreach (['motivo_rechazo', 'motivo_anulacion', 'condicion_pago'] as $col) {
            DB::statement("ALTER TABLE ordenes ADD CONSTRAINT ordenes_{$col}_mayusculas
                CHECK ({$col} IS NULL OR ({$col} = UPPER({$col}) AND {$col} = BTRIM({$col}) AND {$col} <> ''))");
        }

        Schema::create('orden_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('orden_id')->constrained('ordenes')->cascadeOnDelete();
            $table->unsignedSmallInteger('item');
            $table->foreignId('requerimiento_item_id')->constrained('requerimiento_items')->restrictOnDelete();
            $table->foreignId('requerimiento_item_asignacion_id')->constrained('requerimiento_item_asignaciones')->restrictOnDelete();
            $table->foreignId('material_id')->nullable()->constrained('materiales')->restrictOnDelete();
            $table->string('descripcion', 300);
            $table->foreignId('unidad_medida_id')->constrained('unidades_medida')->restrictOnDelete();
            $table->decimal('cantidad', 14, 3);
            $table->decimal('precio', 14, 4); // precio unitario (con o sin IGV según la orden)
            $table->decimal('total', 14, 2);  // cantidad × precio
            // De dónde salió el precio sugerido (lista de precios aprobada); null = lo escribió el logístico.
            $table->foreignId('cotizacion_precio_envio_id')->nullable()->constrained('cotizacion_precio_envios')->restrictOnDelete();
            $table->boolean('vigente')->default(true); // false cuando la orden se anula
            $table->timestamps();

            $table->unique(['orden_id', 'item']);
        });
        DB::statement('ALTER TABLE orden_items ADD CONSTRAINT orden_items_valores_validos
            CHECK (item >= 1 AND cantidad > 0 AND precio > 0 AND total >= 0)');
        // Un producto del requerimiento está a lo más en una orden vigente.
        DB::statement('CREATE UNIQUE INDEX orden_items_producto_vigente ON orden_items (requerimiento_item_id) WHERE vigente');

        Schema::create('orden_aprobaciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('orden_id')->constrained('ordenes')->cascadeOnDelete();
            $table->unsignedSmallInteger('ronda');
            $table->string('quien', 15);    // administrador | gerente
            $table->string('decision', 12); // aprobado | rechazado
            $table->string('motivo', 300)->nullable();
            $table->foreignId('empleado_id')->nullable()->constrained('empleados')->restrictOnDelete(); // administrador
            $table->foreignId('user_id')->nullable()->constrained('users')->restrictOnDelete();         // gerente
            $table->string('nombre', 200);
            $table->string('cargo', 100);
            $table->timestamp('decidido_en');
            $table->timestamps();

            $table->unique(['orden_id', 'ronda', 'quien']);
        });
        DB::statement("ALTER TABLE orden_aprobaciones ADD CONSTRAINT orden_aprobaciones_valores_validos
            CHECK (ronda >= 1 AND quien IN ('administrador', 'gerente') AND decision IN ('aprobado', 'rechazado')
               AND ((quien = 'administrador') = (empleado_id IS NOT NULL))
               AND ((quien = 'gerente') = (user_id IS NOT NULL))
               AND ((decision = 'rechazado') = (motivo IS NOT NULL)))");
        DB::statement("ALTER TABLE orden_aprobaciones ADD CONSTRAINT orden_aprobaciones_motivo_mayusculas
            CHECK (motivo IS NULL OR (motivo = UPPER(motivo) AND motivo = BTRIM(motivo) AND motivo <> ''))");

        // Las empresas que ya existen reciben las condiciones de pago iniciales.
        foreach (DB::table('empresas')->pluck('id') as $empresaId) {
            CondicionPago::crearIniciales($empresaId);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('orden_aprobaciones');
        Schema::dropIfExists('orden_items');
        Schema::dropIfExists('ordenes');
        Schema::dropIfExists('terminos_orden');
        Schema::dropIfExists('condiciones_pago');
        DB::statement('ALTER TABLE empresas DROP CONSTRAINT IF EXISTS empresas_aprobacion_ordenes_valida');
        Schema::table('empresas', function (Blueprint $table) {
            $table->dropColumn('aprobacion_ordenes');
        });
    }
};
