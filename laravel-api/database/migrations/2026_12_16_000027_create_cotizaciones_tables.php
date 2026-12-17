<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cotizaciones y precios de proveedores (Bloque D de Logística), según las
 * hojas del usuario.
 *
 * - `proveedores.codigo`: código del proveedor (PRO001, PRO002...), único en
 *   la empresa y automático. Se numeran los que ya existen.
 * - `empresas.aprobacion_precios`: quién aprueba los precios, lo elige el
 *   gerente: gerente | administrador (corporativo) | ambos (primero el
 *   administrador corporativo y luego el gerente). Por defecto, el gerente.
 * - `cotizaciones`: la lista que arma el logístico (moneda + materiales).
 *   Número = correlativo por empresa y año (0001-2026).
 * - `cotizacion_items`: materiales de la lista (del catálogo o a mano).
 * - `cotizacion_proveedores`: a qué proveedores se envió la lista.
 * - `cotizacion_precios`: un registro por proveedor e ítem (lo que cotizó).
 * - `cotizacion_precio_envios`: cada envío de ese precio (1 = primer envío,
 *   2, 3... = actualizaciones con motivo). Es el historial de precios
 *   modificados y guarda la aprobación de cada envío.
 */
return new class extends Migration
{
    public function up(): void
    {
        // 1) Código del proveedor: los que ya existen, por empresa y en orden de registro.
        Schema::table('proveedores', function (Blueprint $table) {
            $table->unsignedInteger('codigo')->nullable()->after('empresa_id');
        });
        DB::statement('UPDATE proveedores SET codigo = n.fila FROM (
            SELECT id, ROW_NUMBER() OVER (PARTITION BY empresa_id ORDER BY id) AS fila FROM proveedores
        ) n WHERE n.id = proveedores.id');
        DB::statement('ALTER TABLE proveedores ALTER COLUMN codigo SET NOT NULL');
        Schema::table('proveedores', function (Blueprint $table) {
            $table->unique(['empresa_id', 'codigo']);
        });
        DB::statement('ALTER TABLE proveedores ADD CONSTRAINT proveedores_codigo_valido CHECK (codigo >= 1)');

        // 2) Quién aprueba los precios (configuración del gerente).
        Schema::table('empresas', function (Blueprint $table) {
            $table->string('aprobacion_precios', 15)->default('gerente');
        });
        DB::statement("ALTER TABLE empresas ADD CONSTRAINT empresas_aprobacion_precios_valida
            CHECK (aprobacion_precios IN ('gerente', 'administrador', 'ambos'))");

        // 3) Lista para cotizar.
        Schema::create('cotizaciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->unsignedInteger('correlativo');
            $table->unsignedSmallInteger('anio');
            $table->date('fecha');
            $table->foreignId('moneda_id')->constrained('monedas')->restrictOnDelete();
            $table->string('estado', 15)->default('borrador'); // borrador | enviada | anulada
            $table->foreignId('empleado_id')->constrained('empleados')->restrictOnDelete(); // logístico que la creó
            $table->timestamp('enviada_en')->nullable(); // primer envío a proveedores
            $table->string('motivo_anulacion', 300)->nullable();
            $table->timestamp('anulada_en')->nullable();
            $table->timestamps();

            $table->unique(['empresa_id', 'anio', 'correlativo']);
            $table->index(['empresa_id', 'estado']);
        });
        DB::statement("ALTER TABLE cotizaciones ADD CONSTRAINT cotizaciones_estado_valido
            CHECK (estado IN ('borrador', 'enviada', 'anulada'))");
        DB::statement('ALTER TABLE cotizaciones ADD CONSTRAINT cotizaciones_numero_valido
            CHECK (correlativo >= 1 AND anio BETWEEN 2000 AND 2999)');
        DB::statement("ALTER TABLE cotizaciones ADD CONSTRAINT cotizaciones_estado_completo
            CHECK ((estado = 'borrador' OR enviada_en IS NOT NULL OR estado = 'anulada')
               AND ((estado = 'anulada') = (anulada_en IS NOT NULL))
               AND (estado = 'anulada' OR motivo_anulacion IS NULL))");
        DB::statement("ALTER TABLE cotizaciones ADD CONSTRAINT cotizaciones_motivo_anulacion_mayusculas
            CHECK (motivo_anulacion IS NULL OR (motivo_anulacion = UPPER(motivo_anulacion) AND motivo_anulacion = BTRIM(motivo_anulacion) AND motivo_anulacion <> ''))");

        Schema::create('cotizacion_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cotizacion_id')->constrained('cotizaciones')->cascadeOnDelete();
            $table->unsignedSmallInteger('item');
            $table->foreignId('material_id')->nullable()->constrained('materiales')->restrictOnDelete(); // null = a mano
            $table->string('descripcion', 300);
            $table->foreignId('unidad_medida_id')->constrained('unidades_medida')->restrictOnDelete();
            $table->decimal('cantidad', 14, 3);
            $table->string('comentario', 300)->nullable(); // del logístico; el proveedor lo ve bloqueado
            $table->timestamps();

            $table->unique(['cotizacion_id', 'item']);
            $table->index('material_id');
        });
        DB::statement('ALTER TABLE cotizacion_items ADD CONSTRAINT cotizacion_items_valores_validos
            CHECK (item >= 1 AND cantidad > 0)');
        foreach (['descripcion', 'comentario'] as $col) {
            DB::statement("ALTER TABLE cotizacion_items ADD CONSTRAINT cotizacion_items_{$col}_mayusculas
                CHECK ({$col} IS NULL OR ({$col} = UPPER({$col}) AND {$col} = BTRIM({$col}) AND {$col} <> ''))");
        }

        Schema::create('cotizacion_proveedores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cotizacion_id')->constrained('cotizaciones')->cascadeOnDelete();
            $table->foreignId('proveedor_id')->constrained('proveedores')->restrictOnDelete();
            $table->timestamp('enviado_en')->nullable(); // null = elegido, aún no enviado
            $table->timestamps();

            $table->unique(['cotizacion_id', 'proveedor_id']);
            $table->index('proveedor_id');
        });

        // 4) Precio de un proveedor para un ítem, y sus envíos.
        Schema::create('cotizacion_precios', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cotizacion_proveedor_id')->constrained('cotizacion_proveedores')->cascadeOnDelete();
            $table->foreignId('cotizacion_item_id')->constrained('cotizacion_items')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['cotizacion_proveedor_id', 'cotizacion_item_id']);
            $table->index('cotizacion_item_id');
        });

        Schema::create('cotizacion_precio_envios', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cotizacion_precio_id')->constrained('cotizacion_precios')->cascadeOnDelete();
            $table->unsignedSmallInteger('envio'); // 1 = primer envío; 2, 3... = actualizaciones
            // Precio unitario: «precio incluido IGV» (incluye_igv) o «precio más IGV».
            $table->decimal('precio', 14, 4);
            $table->boolean('incluye_igv');
            $table->string('sugerencia', 200)->nullable(); // del proveedor (ej. MARCA BELLOTA)
            $table->string('motivo', 300)->nullable();     // obligatorio en las actualizaciones
            $table->timestamp('enviado_en');               // fecha de actualización (automática)
            $table->timestamp('editado_en')->nullable();   // corregido con «Editar» antes de aprobarse
            // enviado (falta aprobar) | aprobado | no_aceptado
            $table->string('estado', 15)->default('enviado');
            // Copia de la configuración al enviar: gerente | administrador | ambos.
            $table->string('modo_aprobacion', 15);
            // Decisión del administrador corporativo (un empleado).
            $table->string('admin_estado', 15)->nullable();
            $table->foreignId('admin_empleado_id')->nullable()->constrained('empleados')->restrictOnDelete();
            $table->string('admin_nombre', 200)->nullable();
            $table->timestamp('admin_en')->nullable();
            // Decisión del gerente (user).
            $table->string('gerente_estado', 15)->nullable();
            $table->foreignId('gerente_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('gerente_nombre', 200)->nullable();
            $table->timestamp('gerente_en')->nullable();
            $table->timestamp('decidido_en')->nullable(); // cuándo quedó aprobado o no aceptado
            $table->timestamps();

            $table->unique(['cotizacion_precio_id', 'envio']);
            $table->index('estado');
        });
        DB::statement("ALTER TABLE cotizacion_precio_envios ADD CONSTRAINT cotizacion_precio_envios_valores_validos
            CHECK (envio >= 1 AND precio > 0
               AND estado IN ('enviado', 'aprobado', 'no_aceptado')
               AND modo_aprobacion IN ('gerente', 'administrador', 'ambos')
               AND (admin_estado IS NULL OR admin_estado IN ('aprobado', 'no_aceptado'))
               AND (gerente_estado IS NULL OR gerente_estado IN ('aprobado', 'no_aceptado')))");
        // Las actualizaciones llevan motivo; el primer envío no.
        DB::statement("ALTER TABLE cotizacion_precio_envios ADD CONSTRAINT cotizacion_precio_envios_motivo
            CHECK ((envio = 1) = (motivo IS NULL))");
        DB::statement("ALTER TABLE cotizacion_precio_envios ADD CONSTRAINT cotizacion_precio_envios_decision_completa
            CHECK ((estado = 'enviado') = (decidido_en IS NULL)
               AND ((admin_estado IS NULL) = (admin_en IS NULL)) AND (admin_estado IS NULL OR (admin_nombre IS NOT NULL AND admin_empleado_id IS NOT NULL))
               AND ((gerente_estado IS NULL) = (gerente_en IS NULL)) AND (gerente_estado IS NULL OR (gerente_nombre IS NOT NULL AND gerente_user_id IS NOT NULL))
               AND (modo_aprobacion <> 'gerente' OR admin_estado IS NULL)
               AND (modo_aprobacion <> 'administrador' OR gerente_estado IS NULL))");
        // Solo un envío por aprobar a la vez por precio (mientras tanto se corrige con «Editar»).
        DB::statement("CREATE UNIQUE INDEX cotizacion_precio_envios_un_pendiente ON cotizacion_precio_envios (cotizacion_precio_id) WHERE estado = 'enviado'");
        foreach (['sugerencia', 'motivo'] as $col) {
            DB::statement("ALTER TABLE cotizacion_precio_envios ADD CONSTRAINT cotizacion_precio_envios_{$col}_mayusculas
                CHECK ({$col} IS NULL OR ({$col} = UPPER({$col}) AND {$col} = BTRIM({$col}) AND {$col} <> ''))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('cotizacion_precio_envios');
        Schema::dropIfExists('cotizacion_precios');
        Schema::dropIfExists('cotizacion_proveedores');
        Schema::dropIfExists('cotizacion_items');
        Schema::dropIfExists('cotizaciones');
        DB::statement('ALTER TABLE empresas DROP CONSTRAINT IF EXISTS empresas_aprobacion_precios_valida');
        Schema::table('empresas', function (Blueprint $table) {
            $table->dropColumn('aprobacion_precios');
        });
        DB::statement('ALTER TABLE proveedores DROP CONSTRAINT IF EXISTS proveedores_codigo_valido');
        Schema::table('proveedores', function (Blueprint $table) {
            $table->dropUnique(['empresa_id', 'codigo']);
            $table->dropColumn('codigo');
        });
    }
};
