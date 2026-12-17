<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Envío de requerimientos a proveedores (Bloque E1 de Logística), según las
 * hojas del usuario.
 *
 * - `empresas.correo_envio*`: cuenta de correo desde la que el sistema manda
 *   el requerimiento al proveedor. La configura el gerente; la contraseña de
 *   aplicación se guarda cifrada.
 * - `requerimientos.estado`: el seguimiento lo calcula el sistema. Después de
 *   aprobado: aprobado (pendiente por enviar a proveedor) → enviado →
 *   observado (algún producto observado por el proveedor) → atendido (el
 *   proveedor dio OK a todos los productos). Desaparece «en_proceso» (los
 *   botones manuales de Logística): los que estaban así vuelven a aprobado.
 * - `requerimiento_envios`: a qué proveedor se envió el requerimiento (uno
 *   por requerimiento y proveedor), con el aviso por correo y WhatsApp.
 * - `requerimiento_item_asignaciones`: qué proveedor atiende cada producto y
 *   su respuesta (enviado, atendido, observado). Si el logístico cambia de
 *   proveedor, la asignación anterior queda «retirado» (historial).
 * - `requerimiento_comentarios`: comentarios del gerente y del
 *   administrador corporativo (varios por requerimiento).
 */
return new class extends Migration
{
    public function up(): void
    {
        // 1) Correo de envío de la empresa.
        Schema::table('empresas', function (Blueprint $table) {
            $table->string('correo_envio', 150)->nullable();
            $table->string('correo_envio_nombre', 100)->nullable();
            $table->text('correo_envio_clave')->nullable(); // cifrada con la APP_KEY
            $table->timestamp('correo_envio_probado_en')->nullable();
        });
        DB::statement("ALTER TABLE empresas ADD CONSTRAINT empresas_correo_envio_completo
            CHECK ((correo_envio IS NULL) = (correo_envio_clave IS NULL))");

        // 2) Nuevo seguimiento del requerimiento.
        DB::statement('ALTER TABLE requerimientos DROP CONSTRAINT requerimientos_estado_valido');
        DB::statement("UPDATE requerimientos SET estado = 'aprobado' WHERE estado = 'en_proceso'");
        DB::statement("ALTER TABLE requerimientos ADD CONSTRAINT requerimientos_estado_valido
            CHECK (estado IN ('pendiente', 'aprobado', 'enviado', 'observado', 'atendido', 'rechazado', 'anulado'))");
        Schema::table('requerimientos', function (Blueprint $table) {
            $table->dropConstrainedForeignId('en_proceso_por');
            $table->dropColumn('en_proceso_en');
            $table->timestamp('enviado_en')->nullable()->after('aprobado_en'); // primer envío a un proveedor
        });

        // 3) Envío a cada proveedor.
        Schema::create('requerimiento_envios', function (Blueprint $table) {
            $table->id();
            $table->foreignId('requerimiento_id')->constrained('requerimientos')->cascadeOnDelete();
            $table->foreignId('proveedor_id')->constrained('proveedores')->restrictOnDelete();
            $table->foreignId('empleado_id')->constrained('empleados')->restrictOnDelete(); // logístico que lo envió
            $table->timestamp('enviado_en');
            $table->timestamp('reenviado_en')->nullable(); // último envío con productos nuevos
            $table->timestamp('correo_enviado_en')->nullable();
            $table->string('correo_error', 300)->nullable(); // por qué no salió el último correo
            $table->timestamp('whatsapp_en')->nullable(); // última vez que se abrió WhatsApp
            $table->timestamps();

            $table->unique(['requerimiento_id', 'proveedor_id']);
            $table->index('proveedor_id');
        });

        // 4) Proveedor de cada producto y su respuesta.
        Schema::create('requerimiento_item_asignaciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('requerimiento_item_id')->constrained('requerimiento_items')->cascadeOnDelete();
            $table->foreignId('requerimiento_envio_id')->constrained('requerimiento_envios')->cascadeOnDelete();
            $table->foreignId('empleado_id')->constrained('empleados')->restrictOnDelete(); // logístico que lo asignó
            $table->string('estado', 12)->default('enviado'); // enviado | atendido | observado | retirado
            $table->timestamp('enviado_en');
            $table->timestamp('atendido_en')->nullable();
            $table->boolean('reingreso')->default(false); // atendido después de haberlo observado
            $table->string('comentario', 300)->nullable(); // observación del proveedor
            $table->timestamp('observado_en')->nullable();
            $table->timestamp('retirado_en')->nullable();
            $table->foreignId('retirado_por')->nullable()->constrained('empleados')->restrictOnDelete();
            $table->timestamps();

            $table->index('requerimiento_envio_id');
        });
        // Un producto tiene a lo más un proveedor vigente.
        DB::statement("CREATE UNIQUE INDEX requerimiento_item_asignaciones_vigente_unica
            ON requerimiento_item_asignaciones (requerimiento_item_id) WHERE estado <> 'retirado'");
        DB::statement("ALTER TABLE requerimiento_item_asignaciones ADD CONSTRAINT requerimiento_item_asignaciones_estado_valido
            CHECK (estado IN ('enviado', 'atendido', 'observado', 'retirado')
               AND (estado <> 'atendido' OR atendido_en IS NOT NULL)
               AND (estado <> 'observado' OR (comentario IS NOT NULL AND observado_en IS NOT NULL))
               AND ((estado = 'retirado') = (retirado_en IS NOT NULL))
               AND (NOT reingreso OR observado_en IS NOT NULL))");
        DB::statement("ALTER TABLE requerimiento_item_asignaciones ADD CONSTRAINT requerimiento_item_asignaciones_comentario_mayusculas
            CHECK (comentario IS NULL OR (comentario = UPPER(comentario) AND comentario = BTRIM(comentario) AND comentario <> ''))");

        // 5) Comentarios del gerente y del administrador corporativo.
        Schema::create('requerimiento_comentarios', function (Blueprint $table) {
            $table->id();
            $table->foreignId('requerimiento_id')->constrained('requerimientos')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->restrictOnDelete(); // gerente
            $table->foreignId('empleado_id')->nullable()->constrained('empleados')->restrictOnDelete(); // administrador corporativo
            $table->string('nombre', 200);
            $table->string('cargo', 100);
            $table->string('texto', 500);
            $table->timestamps();

            $table->index('requerimiento_id');
        });
        DB::statement('ALTER TABLE requerimiento_comentarios ADD CONSTRAINT requerimiento_comentarios_autor
            CHECK ((user_id IS NULL) <> (empleado_id IS NULL))');
        DB::statement("ALTER TABLE requerimiento_comentarios ADD CONSTRAINT requerimiento_comentarios_texto_mayusculas
            CHECK (texto = UPPER(texto) AND texto = BTRIM(texto) AND texto <> '')");
    }

    public function down(): void
    {
        Schema::dropIfExists('requerimiento_comentarios');
        Schema::dropIfExists('requerimiento_item_asignaciones');
        Schema::dropIfExists('requerimiento_envios');

        DB::statement('ALTER TABLE requerimientos DROP CONSTRAINT requerimientos_estado_valido');
        DB::statement("UPDATE requerimientos SET estado = 'en_proceso' WHERE estado IN ('enviado', 'observado')");
        DB::statement("ALTER TABLE requerimientos ADD CONSTRAINT requerimientos_estado_valido
            CHECK (estado IN ('pendiente', 'aprobado', 'en_proceso', 'atendido', 'rechazado', 'anulado'))");
        Schema::table('requerimientos', function (Blueprint $table) {
            $table->dropColumn('enviado_en');
            $table->timestamp('en_proceso_en')->nullable()->after('aprobado_en');
            $table->foreignId('en_proceso_por')->nullable()->after('en_proceso_en')->constrained('empleados')->restrictOnDelete();
        });

        DB::statement('ALTER TABLE empresas DROP CONSTRAINT IF EXISTS empresas_correo_envio_completo');
        Schema::table('empresas', function (Blueprint $table) {
            $table->dropColumn(['correo_envio', 'correo_envio_nombre', 'correo_envio_clave', 'correo_envio_probado_en']);
        });
    }
};
