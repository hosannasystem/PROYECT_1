<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Conformidad de almacén (Bloque F, hojas del logístico, almacenero,
 * proveedor, administrador y gerente).
 *
 * - `almacenes.correo_guias`: correo al que el logístico manda la guía
 *   (lo configura el gerente por almacén).
 * - `envios_almacen`: el logístico manda al almacén (de proyecto, sede
 *   central o tránsito) los productos de una orden ENVIADA, con su guía
 *   (serie, número, fecha). El PDF de la guía viaja por correo y NO se
 *   guarda (solo su nombre). Estados: borrador → en_ruta → anulado.
 * - `envio_almacen_items`: cada producto enviado (cantidad) y lo que el
 *   responsable del almacén registra al recibirlo: cantidad recibida,
 *   fecha, estado del material, ubicación, comentario y OK / FALTANTE.
 *   Estado del producto: por_enviar → en_ruta → conforme | observado
 *   → reingreso_en_ruta → conforme | observado …
 * - `reingresos_almacen`: lo que el proveedor vuelve a mandar de un
 *   producto observado (puede haber varios, uno abierto a la vez).
 * - `movimientos_almacen`: entradas al stock (más adelante, salidas).
 */
return new class extends Migration
{
    public function up(): void
    {
        // 1) Correo de guías de cada almacén.
        Schema::table('almacenes', function (Blueprint $table) {
            $table->string('correo_guias', 150)->nullable();
        });
        DB::statement("ALTER TABLE almacenes ADD CONSTRAINT almacenes_correo_guias_valido
            CHECK (correo_guias IS NULL OR (correo_guias = LOWER(BTRIM(correo_guias)) AND correo_guias LIKE '%_@_%'))");

        // 2) Envíos a almacén (uno por guía del logístico).
        Schema::create('envios_almacen', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->foreignId('orden_id')->constrained('ordenes')->restrictOnDelete();
            $table->foreignId('requerimiento_id')->constrained('requerimientos')->restrictOnDelete();
            $table->foreignId('proveedor_id')->constrained('proveedores')->restrictOnDelete();
            $table->foreignId('almacen_id')->constrained('almacenes')->restrictOnDelete();
            $table->foreignId('empleado_id')->constrained('empleados')->restrictOnDelete(); // logístico
            // Guía (se digita a mano; obligatoria para pasar a «en ruta»)
            $table->string('guia_serie', 10)->nullable();
            $table->string('guia_numero', 20)->nullable();
            $table->date('guia_fecha')->nullable();
            $table->string('estado', 10)->default('borrador');
            $table->timestamp('enviado_en')->nullable();
            $table->string('archivo', 200)->nullable(); // nombre del PDF enviado (no se guarda)
            $table->string('correo_destino', 150)->nullable();
            $table->timestamp('correo_enviado_en')->nullable();
            $table->string('correo_error', 300)->nullable();
            $table->string('motivo_anulacion', 300)->nullable();
            $table->timestamp('anulado_en')->nullable();
            $table->timestamps();

            $table->index(['empresa_id', 'estado']);
            $table->index('orden_id');
            $table->index(['almacen_id', 'estado']);
        });
        DB::statement("ALTER TABLE envios_almacen ADD CONSTRAINT envios_almacen_valores_validos
            CHECK (estado IN ('borrador', 'en_ruta', 'anulado')
                AND (guia_serie IS NULL OR (guia_serie = UPPER(BTRIM(guia_serie)) AND guia_serie <> ''))
                AND (guia_numero IS NULL OR (guia_numero = BTRIM(guia_numero) AND guia_numero <> '')))");
        DB::statement("ALTER TABLE envios_almacen ADD CONSTRAINT envios_almacen_guia_completa
            CHECK ((guia_serie IS NULL AND guia_numero IS NULL AND guia_fecha IS NULL)
                OR (guia_serie IS NOT NULL AND guia_numero IS NOT NULL AND guia_fecha IS NOT NULL))");
        // En ruta = guía completa y fecha de envío; anulado = motivo y fecha.
        DB::statement("ALTER TABLE envios_almacen ADD CONSTRAINT envios_almacen_estado_completo
            CHECK ((estado = 'borrador' OR (enviado_en IS NOT NULL AND guia_serie IS NOT NULL))
                AND (estado <> 'anulado' OR (anulado_en IS NOT NULL AND motivo_anulacion IS NOT NULL AND motivo_anulacion <> '')))");
        // La misma guía no se repite en la empresa (sin contar anulados).
        DB::statement("CREATE UNIQUE INDEX envios_almacen_guia_unica ON envios_almacen
            (empresa_id, guia_serie, guia_numero) WHERE estado <> 'anulado' AND guia_serie IS NOT NULL");

        // 3) Productos de cada envío y su recepción en almacén.
        Schema::create('envio_almacen_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('envio_almacen_id')->constrained('envios_almacen')->cascadeOnDelete();
            $table->unsignedSmallInteger('item');
            $table->foreignId('orden_item_id')->constrained('orden_items')->restrictOnDelete();
            $table->foreignId('requerimiento_item_id')->constrained('requerimiento_items')->restrictOnDelete();
            $table->foreignId('material_id')->nullable()->constrained('materiales')->restrictOnDelete();
            $table->string('descripcion', 300);
            $table->foreignId('unidad_medida_id')->constrained('unidades_medida')->restrictOnDelete();
            $table->decimal('cantidad', 14, 3); // lo que manda el proveedor (marca el logístico)
            $table->string('estado', 20)->default('por_enviar');
            // Recepción (la llena el responsable del almacén)
            $table->decimal('cantidad_recibida', 14, 3)->nullable();
            $table->date('fecha_ingreso')->nullable();
            $table->string('estado_material', 10)->nullable();
            $table->string('ubicacion', 50)->nullable();
            $table->string('comentario', 300)->nullable(); // lo ven el logístico y el proveedor
            $table->string('resultado', 10)->nullable();    // ok | faltante
            $table->timestamp('recibido_en')->nullable();
            $table->foreignId('recibido_por')->nullable()->constrained('empleados')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['envio_almacen_id', 'item']);
            $table->unique(['envio_almacen_id', 'orden_item_id']);
            $table->index('orden_item_id');
            $table->index('requerimiento_item_id');
        });
        DB::statement("ALTER TABLE envio_almacen_items ADD CONSTRAINT envio_almacen_items_valores_validos
            CHECK (cantidad > 0
                AND estado IN ('por_enviar', 'en_ruta', 'conforme', 'observado', 'reingreso_en_ruta', 'anulado')
                AND (cantidad_recibida IS NULL OR cantidad_recibida >= 0)
                AND (estado_material IS NULL OR estado_material IN ('nuevo', 'vencido', 'malogrado'))
                AND (resultado IS NULL OR resultado IN ('ok', 'faltante'))
                AND (ubicacion IS NULL OR (ubicacion = UPPER(BTRIM(ubicacion)) AND ubicacion <> ''))
                AND (comentario IS NULL OR (comentario = UPPER(BTRIM(comentario)) AND comentario <> '')))");
        // Recepción: todo junto o nada; recibido ⇔ conforme / observado / reingreso en ruta.
        DB::statement("ALTER TABLE envio_almacen_items ADD CONSTRAINT envio_almacen_items_recepcion_completa
            CHECK ((recibido_en IS NULL AND cantidad_recibida IS NULL AND fecha_ingreso IS NULL AND estado_material IS NULL
                    AND resultado IS NULL AND recibido_por IS NULL AND ubicacion IS NULL AND comentario IS NULL
                    AND estado IN ('por_enviar', 'en_ruta', 'anulado'))
                OR (recibido_en IS NOT NULL AND cantidad_recibida IS NOT NULL AND fecha_ingreso IS NOT NULL
                    AND estado_material IS NOT NULL AND resultado IS NOT NULL AND recibido_por IS NOT NULL
                    AND estado IN ('conforme', 'observado', 'reingreso_en_ruta')))");

        // 4) Reingresos del proveedor.
        Schema::create('reingresos_almacen', function (Blueprint $table) {
            $table->id();
            $table->foreignId('envio_almacen_item_id')->constrained('envio_almacen_items')->restrictOnDelete();
            $table->unsignedSmallInteger('numero'); // 1, 2, 3… por producto
            $table->foreignId('proveedor_id')->constrained('proveedores')->restrictOnDelete();
            // Lo llena el proveedor
            $table->date('fecha_compromiso')->nullable();
            $table->string('guia', 30)->nullable();
            $table->decimal('cantidad', 14, 3)->nullable(); // lo que vuelve a mandar
            $table->string('comentario_proveedor', 300)->nullable();
            $table->string('estado', 10)->default('borrador');
            $table->timestamp('enviado_en')->nullable();
            $table->string('archivo', 200)->nullable(); // nombre del PDF de la guía (no se guarda)
            $table->jsonb('correo_destinos')->nullable();
            $table->timestamp('correo_enviado_en')->nullable();
            $table->string('correo_error', 300)->nullable();
            // Lo llena el responsable del almacén
            $table->decimal('cantidad_recibida', 14, 3)->nullable();
            $table->date('fecha_reingreso')->nullable();
            $table->string('estado_material', 10)->nullable();
            $table->string('ubicacion', 50)->nullable();
            $table->string('comentario', 300)->nullable();
            $table->string('resultado', 10)->nullable();
            $table->timestamp('recibido_en')->nullable();
            $table->foreignId('recibido_por')->nullable()->constrained('empleados')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['envio_almacen_item_id', 'numero']);
            $table->index('proveedor_id');
        });
        DB::statement("ALTER TABLE reingresos_almacen ADD CONSTRAINT reingresos_almacen_valores_validos
            CHECK (numero >= 1 AND estado IN ('borrador', 'en_ruta', 'recibido')
                AND (cantidad IS NULL OR cantidad > 0)
                AND (cantidad_recibida IS NULL OR cantidad_recibida >= 0)
                AND (guia IS NULL OR (guia = UPPER(BTRIM(guia)) AND guia <> ''))
                AND (comentario_proveedor IS NULL OR (comentario_proveedor = UPPER(BTRIM(comentario_proveedor)) AND comentario_proveedor <> ''))
                AND (estado_material IS NULL OR estado_material IN ('nuevo', 'vencido', 'malogrado'))
                AND (resultado IS NULL OR resultado IN ('ok', 'faltante'))
                AND (ubicacion IS NULL OR (ubicacion = UPPER(BTRIM(ubicacion)) AND ubicacion <> ''))
                AND (comentario IS NULL OR (comentario = UPPER(BTRIM(comentario)) AND comentario <> '')))");
        // Enviado = guía, cantidad y fecha; recibido = datos del almacén completos.
        DB::statement("ALTER TABLE reingresos_almacen ADD CONSTRAINT reingresos_almacen_estado_completo
            CHECK ((estado = 'borrador' OR (enviado_en IS NOT NULL AND guia IS NOT NULL AND cantidad IS NOT NULL))
                AND ((estado = 'recibido') = (recibido_en IS NOT NULL))
                AND ((recibido_en IS NULL AND cantidad_recibida IS NULL AND fecha_reingreso IS NULL AND estado_material IS NULL
                        AND resultado IS NULL AND recibido_por IS NULL AND ubicacion IS NULL AND comentario IS NULL)
                    OR (recibido_en IS NOT NULL AND cantidad_recibida IS NOT NULL AND fecha_reingreso IS NOT NULL
                        AND estado_material IS NOT NULL AND resultado IS NOT NULL AND recibido_por IS NOT NULL)))");
        // Un solo reingreso abierto por producto.
        DB::statement("CREATE UNIQUE INDEX reingresos_almacen_uno_abierto ON reingresos_almacen
            (envio_almacen_item_id) WHERE estado <> 'recibido'");

        // 5) Movimientos de almacén (stock = entradas − salidas).
        Schema::create('movimientos_almacen', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->foreignId('almacen_id')->constrained('almacenes')->restrictOnDelete();
            $table->string('tipo', 10);   // entrada | salida
            $table->string('origen', 20); // recepcion | reingreso (más adelante: vales, inventario…)
            $table->foreignId('envio_almacen_item_id')->nullable()->constrained('envio_almacen_items')->restrictOnDelete();
            $table->foreignId('reingreso_almacen_id')->nullable()->constrained('reingresos_almacen')->restrictOnDelete();
            $table->foreignId('material_id')->nullable()->constrained('materiales')->restrictOnDelete();
            $table->string('descripcion', 300);
            $table->foreignId('unidad_medida_id')->constrained('unidades_medida')->restrictOnDelete();
            $table->decimal('cantidad', 14, 3);
            $table->date('fecha');
            $table->string('estado_material', 10)->nullable();
            $table->string('ubicacion', 50)->nullable();
            $table->foreignId('empleado_id')->constrained('empleados')->restrictOnDelete();
            $table->timestamps();

            $table->index(['almacen_id', 'material_id']);
            $table->index(['empresa_id', 'fecha']);
        });
        DB::statement("ALTER TABLE movimientos_almacen ADD CONSTRAINT movimientos_almacen_valores_validos
            CHECK (cantidad > 0 AND tipo IN ('entrada', 'salida')
                AND origen IN ('recepcion', 'reingreso')
                AND (origen <> 'recepcion' OR (envio_almacen_item_id IS NOT NULL AND reingreso_almacen_id IS NULL AND tipo = 'entrada'))
                AND (origen <> 'reingreso' OR (reingreso_almacen_id IS NOT NULL AND envio_almacen_item_id IS NULL AND tipo = 'entrada'))
                AND (estado_material IS NULL OR estado_material IN ('nuevo', 'vencido', 'malogrado'))
                AND descripcion = BTRIM(descripcion) AND descripcion <> '')");
        // Una recepción o un reingreso entran al stock una sola vez.
        DB::statement('CREATE UNIQUE INDEX movimientos_almacen_recepcion_unica ON movimientos_almacen (envio_almacen_item_id) WHERE envio_almacen_item_id IS NOT NULL');
        DB::statement('CREATE UNIQUE INDEX movimientos_almacen_reingreso_unico ON movimientos_almacen (reingreso_almacen_id) WHERE reingreso_almacen_id IS NOT NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('movimientos_almacen');
        Schema::dropIfExists('reingresos_almacen');
        Schema::dropIfExists('envio_almacen_items');
        Schema::dropIfExists('envios_almacen');
        DB::statement('ALTER TABLE almacenes DROP CONSTRAINT IF EXISTS almacenes_correo_guias_valido');
        Schema::table('almacenes', function (Blueprint $table) {
            $table->dropColumn('correo_guias');
        });
    }
};
