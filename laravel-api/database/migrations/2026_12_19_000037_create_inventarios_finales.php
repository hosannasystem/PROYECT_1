<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Inventario final (Almacén, paso 7), hoja «Inventario final» del usuario.
 *
 * - `responsables_almacen`: historial de quién estuvo a cargo de cada
 *   almacén (desde, hasta, motivo de salida: RENUNCIA, TÉRMINO DE
 *   PROYECTO…). Un solo tramo abierto por almacén. Empieza con el
 *   responsable actual de cada almacén.
 * - `inventarios_finales`: solo almacenes de obra. Tipo FINAL (al recibirse
 *   cierra el almacén) o TRANSFERENCIA (al recibirse pasa el almacén al
 *   nuevo almacenero). Lo elabora el responsable desde el stock actual; lo
 *   revisa el residente de obra (o el gerente si el proyecto no tiene) y lo
 *   recibe el administrador corporativo (en la transferencia también el
 *   nuevo almacenero). Se puede devolver con observación. Un solo
 *   inventario abierto por almacén.
 * - `inventario_final_items`: copia del stock (material + área + ubicación
 *   + código de inventario); el almacenero escribe estado y condición.
 * - `inventario_final_eventos`: historial (enviado, revisado, recibido,
 *   devuelto, anulado) con nombre, cargo y fecha-hora.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('responsables_almacen', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->foreignId('almacen_id')->constrained('almacenes')->restrictOnDelete();
            $table->foreignId('empleado_id')->constrained('empleados')->restrictOnDelete();
            $table->string('empleado_nombre', 200);
            $table->date('fecha_inicio');
            $table->date('fecha_fin')->nullable(); // null = sigue a cargo
            $table->string('motivo', 200)->nullable(); // motivo de salida
            $table->timestamps();

            $table->index(['almacen_id', 'fecha_inicio']);
        });
        DB::statement("ALTER TABLE responsables_almacen ADD CONSTRAINT responsables_almacen_valores_validos
            CHECK ((fecha_fin IS NULL OR fecha_fin >= fecha_inicio)
                AND (motivo IS NULL OR (motivo = UPPER(BTRIM(motivo)) AND motivo <> '')))");
        DB::statement('CREATE UNIQUE INDEX responsables_almacen_uno_abierto ON responsables_almacen (almacen_id) WHERE fecha_fin IS NULL');
        // El historial empieza con el responsable actual de cada almacén.
        DB::statement("INSERT INTO responsables_almacen (empresa_id, almacen_id, empleado_id, empleado_nombre, fecha_inicio, fecha_fin, created_at, updated_at)
            SELECT a.empresa_id, a.id, a.responsable_id, UPPER(BTRIM(e.nombre_completo)),
                (a.created_at AT TIME ZONE 'America/Lima')::date,
                CASE WHEN a.estado = 'cerrado' THEN GREATEST((a.updated_at AT TIME ZONE 'America/Lima')::date, (a.created_at AT TIME ZONE 'America/Lima')::date) END,
                NOW(), NOW()
            FROM almacenes a JOIN empleados e ON e.id = a.responsable_id
            WHERE a.responsable_id IS NOT NULL");

        Schema::create('inventarios_finales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->foreignId('almacen_id')->constrained('almacenes')->restrictOnDelete();
            $table->unsignedInteger('numero'); // 1, 2, 3… por almacén
            $table->string('tipo', 15); // final | transferencia
            $table->string('estado', 10)->default('borrador');
            $table->string('motivo', 200); // motivo de salida del responsable
            // Quien lo elabora: el responsable que sale.
            $table->foreignId('responsable_id')->constrained('empleados')->restrictOnDelete();
            $table->string('responsable_nombre', 200);
            $table->string('responsable_cargo', 200);
            // Solo en la transferencia: quien queda a cargo.
            $table->foreignId('nuevo_responsable_id')->nullable()->constrained('empleados')->restrictOnDelete();
            $table->string('nuevo_responsable_nombre', 200)->nullable();
            // Firmas (fecha y hora de cada paso).
            $table->timestamp('enviado_en')->nullable();
            $table->timestamp('revisado_en')->nullable();
            $table->string('revisado_por', 200)->nullable();
            $table->string('revisado_cargo', 200)->nullable();
            $table->foreignId('revisado_empleado_id')->nullable()->constrained('empleados')->restrictOnDelete();
            $table->foreignId('revisado_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('recibido_adm_en')->nullable();
            $table->string('recibido_adm_por', 200)->nullable();
            $table->string('recibido_adm_cargo', 200)->nullable();
            $table->foreignId('recibido_adm_empleado_id')->nullable()->constrained('empleados')->restrictOnDelete();
            $table->timestamp('recibido_nuevo_en')->nullable();
            $table->string('recibido_nuevo_cargo', 200)->nullable();
            $table->timestamp('recibido_en')->nullable(); // cuando todos recibieron
            // Última devolución.
            $table->text('observacion')->nullable();
            $table->timestamp('observado_en')->nullable();
            $table->string('observado_por', 200)->nullable();
            $table->timestamp('anulado_en')->nullable();
            $table->timestamps();

            $table->unique(['almacen_id', 'numero']);
        });
        DB::statement("ALTER TABLE inventarios_finales ADD CONSTRAINT inventarios_finales_valores_validos
            CHECK (numero > 0 AND tipo IN ('final', 'transferencia')
                AND estado IN ('borrador', 'observado', 'enviado', 'revisado', 'recibido', 'anulado')
                AND ((tipo = 'transferencia') = (nuevo_responsable_id IS NOT NULL))
                AND (nuevo_responsable_id IS NULL OR nuevo_responsable_id <> responsable_id)
                AND motivo = UPPER(BTRIM(motivo)) AND motivo <> ''
                AND ((estado = 'recibido') = (recibido_en IS NOT NULL))
                AND ((estado = 'anulado') = (anulado_en IS NOT NULL))
                AND (estado NOT IN ('enviado', 'revisado', 'recibido') OR enviado_en IS NOT NULL)
                AND (estado NOT IN ('revisado', 'recibido') OR revisado_en IS NOT NULL)
                AND (estado <> 'recibido' OR (recibido_adm_en IS NOT NULL AND (tipo = 'final' OR recibido_nuevo_en IS NOT NULL)))
                AND (tipo = 'transferencia' OR recibido_nuevo_en IS NULL)
                AND (estado <> 'observado' OR observacion IS NOT NULL))");
        DB::statement("CREATE UNIQUE INDEX inventarios_finales_uno_abierto ON inventarios_finales (almacen_id) WHERE estado IN ('borrador', 'observado', 'enviado', 'revisado')");

        Schema::create('inventario_final_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inventario_final_id')->constrained('inventarios_finales')->cascadeOnDelete();
            $table->unsignedInteger('item');
            $table->foreignId('material_id')->nullable()->constrained('materiales')->restrictOnDelete();
            $table->string('codigo', 50)->nullable(); // del catálogo
            $table->string('codigo_inventario', 50)->nullable();
            $table->string('descripcion', 300);
            $table->foreignId('unidad_medida_id')->constrained('unidades_medida')->restrictOnDelete();
            $table->foreignId('area_id')->nullable()->constrained('areas')->restrictOnDelete(); // null = inventario inicial
            $table->string('area_nombre', 200);
            $table->string('ubicacion', 50)->nullable();
            $table->decimal('cantidad', 14, 3);
            $table->string('estado_material', 10)->nullable(); // lo escribe el almacenero
            $table->string('condicion', 12)->nullable(); // lo escribe el almacenero
            $table->text('guias')->nullable();
            $table->timestamps();

            $table->unique(['inventario_final_id', 'item']);
        });
        DB::statement("ALTER TABLE inventario_final_items ADD CONSTRAINT inventario_final_items_valores_validos
            CHECK (item > 0 AND cantidad > 0
                AND (estado_material IS NULL OR estado_material IN ('nuevo', 'usado', 'seminuevo', 'vencido', 'malogrado'))
                AND (condicion IS NULL OR condicion IN ('operativo', 'inoperativo', 'malogrado'))
                AND descripcion = BTRIM(descripcion) AND descripcion <> '')");

        Schema::create('inventario_final_eventos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inventario_final_id')->constrained('inventarios_finales')->cascadeOnDelete();
            $table->string('accion', 12);
            $table->string('nombre', 200);
            $table->string('cargo', 200);
            $table->text('observacion')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
        DB::statement("ALTER TABLE inventario_final_eventos ADD CONSTRAINT inventario_final_eventos_valores_validos
            CHECK (accion IN ('enviado', 'revisado', 'recibido', 'devuelto', 'anulado'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('inventario_final_eventos');
        Schema::dropIfExists('inventario_final_items');
        Schema::dropIfExists('inventarios_finales');
        Schema::dropIfExists('responsables_almacen');
    }
};
