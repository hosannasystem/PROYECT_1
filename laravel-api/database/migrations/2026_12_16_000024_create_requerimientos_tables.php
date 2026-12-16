<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Requerimientos (Bloque C de Logística), según el modelo del usuario.
 *
 * - `areas.codigo`: código numérico del área (0001, 0002...), único en la
 *   empresa y editable por el gerente. Va en el número del requerimiento.
 * - `tipos_requerimiento.clase`: cómo se llena el detalle. material
 *   (del catálogo o a mano), servicio (solo a mano) o restringido
 *   (ALIMENTACIÓN, HOSPEDAJE: deshabilitados hasta que existan sus módulos).
 *   Se llena según el tipo de orden; el gerente la puede cambiar.
 * - `flujos_aprobacion` + `flujo_aprobacion_niveles`: quién aprueba, en
 *   orden (1 a 3 niveles). Lo configura el gerente: uno para los
 *   corporativos, uno general para los de proyecto y, si hace falta, uno
 *   distinto para un proyecto. Cada nivel es un área; el área «Gerente
 *   general» significa el gerente.
 * - `reemplazos_aprobacion`: el gerente designa a un empleado que aprueba
 *   por un área (y proyecto) entre dos fechas. El titular también puede.
 * - `requerimientos`: cabecera. Número = correlativo por área y año +
 *   código del área + año. Se guarda una copia de los datos que salen en
 *   el formato (código del área, nombres) para que no cambien después.
 * - `requerimiento_items`: detalle (del catálogo o escrito a mano).
 * - `requerimiento_aprobaciones`: un registro por nivel, copiado del flujo
 *   al crear el requerimiento; guarda quién aprobó o rechazó y cuándo.
 */
return new class extends Migration
{
    public function up(): void
    {
        // 1) Código de área: se numeran las que ya existen, por empresa y en orden de creación.
        Schema::table('areas', function (Blueprint $table) {
            $table->unsignedSmallInteger('codigo')->nullable()->after('nombre');
        });
        DB::statement('UPDATE areas SET codigo = n.fila FROM (
            SELECT id, ROW_NUMBER() OVER (PARTITION BY empresa_id ORDER BY id) AS fila FROM areas
        ) n WHERE n.id = areas.id');
        DB::statement('ALTER TABLE areas ALTER COLUMN codigo SET NOT NULL');
        Schema::table('areas', function (Blueprint $table) {
            $table->unique(['empresa_id', 'codigo']);
        });
        DB::statement('ALTER TABLE areas ADD CONSTRAINT areas_codigo_valido CHECK (codigo BETWEEN 1 AND 9999)');

        // 1b) Clase de cada tipo de requerimiento.
        Schema::table('tipos_requerimiento', function (Blueprint $table) {
            $table->string('clase', 12)->default('servicio')->after('tipo_orden_id');
        });
        DB::statement("UPDATE tipos_requerimiento t SET clase = 'material'
            FROM tipos_orden o WHERE o.id = t.tipo_orden_id AND o.abreviatura = 'OC'");
        DB::statement("UPDATE tipos_requerimiento SET clase = 'restringido'
            WHERE TRANSLATE(nombre, 'ÁÉÍÓÚ', 'AEIOU') IN ('ALIMENTACION', 'HOSPEDAJE')");
        DB::statement("ALTER TABLE tipos_requerimiento ADD CONSTRAINT tipos_requerimiento_clase_valida
            CHECK (clase IN ('material', 'servicio', 'restringido'))");

        // 2) Flujos de aprobación.
        Schema::create('flujos_aprobacion', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->string('ambito', 20); // corporativo | proyecto
            // Solo en ámbito proyecto: null = flujo general de todos los proyectos.
            $table->foreignId('proyecto_id')->nullable()->constrained('proyectos')->restrictOnDelete();
            $table->timestamps();
        });
        DB::statement("ALTER TABLE flujos_aprobacion ADD CONSTRAINT flujos_aprobacion_ambito_valido
            CHECK (ambito IN ('corporativo', 'proyecto') AND (ambito = 'proyecto' OR proyecto_id IS NULL))");
        // Un solo flujo por empresa+ámbito sin proyecto, y uno por proyecto.
        DB::statement('CREATE UNIQUE INDEX flujos_aprobacion_general_unico ON flujos_aprobacion (empresa_id, ambito) WHERE proyecto_id IS NULL');
        DB::statement('CREATE UNIQUE INDEX flujos_aprobacion_proyecto_unico ON flujos_aprobacion (proyecto_id) WHERE proyecto_id IS NOT NULL');

        Schema::create('flujo_aprobacion_niveles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('flujo_aprobacion_id')->constrained('flujos_aprobacion')->cascadeOnDelete();
            $table->unsignedSmallInteger('nivel');
            $table->foreignId('area_id')->constrained('areas')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['flujo_aprobacion_id', 'nivel']);
            $table->unique(['flujo_aprobacion_id', 'area_id']);
        });
        DB::statement('ALTER TABLE flujo_aprobacion_niveles ADD CONSTRAINT flujo_aprobacion_niveles_nivel_valido CHECK (nivel BETWEEN 1 AND 3)');

        // 3) Reemplazos por ausencia.
        Schema::create('reemplazos_aprobacion', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->foreignId('area_id')->constrained('areas')->restrictOnDelete();
            // Obligatorio si el área es de proyecto (a quién reemplaza: el residente de ESE proyecto).
            $table->foreignId('proyecto_id')->nullable()->constrained('proyectos')->restrictOnDelete();
            $table->foreignId('empleado_id')->constrained('empleados')->restrictOnDelete();
            $table->date('desde');
            $table->date('hasta');
            $table->string('motivo', 200)->nullable();
            $table->timestamps();

            $table->index(['empresa_id', 'area_id', 'desde', 'hasta']);
        });
        DB::statement('ALTER TABLE reemplazos_aprobacion ADD CONSTRAINT reemplazos_aprobacion_fechas_validas CHECK (hasta >= desde)');
        DB::statement("ALTER TABLE reemplazos_aprobacion ADD CONSTRAINT reemplazos_aprobacion_motivo_mayusculas
            CHECK (motivo IS NULL OR (motivo = UPPER(motivo) AND motivo = BTRIM(motivo) AND motivo <> ''))");

        // 4) Requerimientos.
        Schema::create('requerimientos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->foreignId('area_id')->constrained('areas')->restrictOnDelete();
            $table->foreignId('proyecto_id')->nullable()->constrained('proyectos')->restrictOnDelete(); // null = corporativo
            $table->foreignId('tipo_requerimiento_id')->constrained('tipos_requerimiento')->restrictOnDelete();
            $table->foreignId('empleado_id')->constrained('empleados')->restrictOnDelete(); // solicitante
            // Número: correlativo (por área y año) - código del área - año.
            $table->unsignedInteger('correlativo');
            $table->unsignedSmallInteger('codigo_area');
            $table->unsignedSmallInteger('anio');
            $table->date('fecha');
            $table->string('clase', 10); // material | servicio (copia de la clase del tipo)
            $table->string('estado', 20)->default('pendiente');
            $table->unsignedSmallInteger('nivel_actual')->nullable(); // nivel que falta aprobar
            // Copias para el formato (no cambian si luego se renombra algo).
            $table->string('solicitante_nombre', 200);
            $table->string('area_nombre', 100);
            $table->string('motivo_anulacion', 300)->nullable();
            $table->timestamp('anulado_en')->nullable();
            $table->timestamp('aprobado_en')->nullable();
            $table->timestamp('en_proceso_en')->nullable();
            $table->timestamp('atendido_en')->nullable();
            $table->timestamps(); // created_at = «Solicitado por» fecha y hora

            $table->unique(['empresa_id', 'area_id', 'anio', 'correlativo']);
            $table->index(['empresa_id', 'estado']);
            $table->index('empleado_id');
        });
        DB::statement("ALTER TABLE requerimientos ADD CONSTRAINT requerimientos_estado_valido
            CHECK (estado IN ('pendiente', 'aprobado', 'en_proceso', 'atendido', 'rechazado', 'anulado'))");
        DB::statement("ALTER TABLE requerimientos ADD CONSTRAINT requerimientos_clase_valida
            CHECK (clase IN ('material', 'servicio'))");
        DB::statement('ALTER TABLE requerimientos ADD CONSTRAINT requerimientos_numero_valido
            CHECK (correlativo >= 1 AND codigo_area BETWEEN 1 AND 9999 AND anio BETWEEN 2000 AND 2999)');
        DB::statement("ALTER TABLE requerimientos ADD CONSTRAINT requerimientos_nivel_valido
            CHECK ((estado = 'pendiente') = (nivel_actual IS NOT NULL) AND (nivel_actual IS NULL OR nivel_actual BETWEEN 1 AND 3))");
        DB::statement("ALTER TABLE requerimientos ADD CONSTRAINT requerimientos_motivo_anulacion_mayusculas
            CHECK (motivo_anulacion IS NULL OR (motivo_anulacion = UPPER(motivo_anulacion) AND motivo_anulacion = BTRIM(motivo_anulacion) AND motivo_anulacion <> ''))");

        Schema::create('requerimiento_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('requerimiento_id')->constrained('requerimientos')->cascadeOnDelete();
            $table->unsignedSmallInteger('item');
            // Del catálogo (material_id) o escrito a mano (material_id null).
            $table->foreignId('material_id')->nullable()->constrained('materiales')->restrictOnDelete();
            $table->string('descripcion', 300);
            $table->foreignId('unidad_medida_id')->constrained('unidades_medida')->restrictOnDelete();
            $table->decimal('cantidad', 14, 3);
            // Opción 1: escrito a mano. La opción 2 (elegir de la lista de
            // centros de costo del Residente) se agregará cuando exista esa lista.
            $table->string('centro_costo', 50)->nullable();
            $table->string('observaciones', 300)->nullable();
            $table->foreignId('fase_proyecto_id')->nullable()->constrained('fases_proyecto')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['requerimiento_id', 'item']);
        });
        DB::statement('ALTER TABLE requerimiento_items ADD CONSTRAINT requerimiento_items_valores_validos
            CHECK (item >= 1 AND cantidad > 0)');
        foreach (['descripcion', 'centro_costo', 'observaciones'] as $col) {
            DB::statement("ALTER TABLE requerimiento_items ADD CONSTRAINT requerimiento_items_{$col}_mayusculas
                CHECK ({$col} IS NULL OR ({$col} = UPPER({$col}) AND {$col} = BTRIM({$col}) AND {$col} <> ''))");
        }

        Schema::create('requerimiento_aprobaciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('requerimiento_id')->constrained('requerimientos')->cascadeOnDelete();
            $table->unsignedSmallInteger('nivel');
            $table->foreignId('area_id')->constrained('areas')->restrictOnDelete(); // quién debe aprobar
            $table->string('estado', 15)->default('pendiente');
            // Quién lo hizo: un empleado, o el gerente (user_id).
            $table->foreignId('empleado_id')->nullable()->constrained('empleados')->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('nombre', 200)->nullable();
            $table->string('cargo', 100)->nullable();
            $table->boolean('en_reemplazo')->default(false); // «en reemplazo de» el área de este nivel
            $table->string('motivo', 300)->nullable(); // motivo del rechazo
            $table->timestamp('decidido_en')->nullable();
            $table->timestamps();

            $table->unique(['requerimiento_id', 'nivel']);
        });
        DB::statement("ALTER TABLE requerimiento_aprobaciones ADD CONSTRAINT requerimiento_aprobaciones_estado_valido
            CHECK (estado IN ('pendiente', 'aprobado', 'rechazado') AND nivel BETWEEN 1 AND 3)");
        DB::statement("ALTER TABLE requerimiento_aprobaciones ADD CONSTRAINT requerimiento_aprobaciones_decision_completa
            CHECK ((estado = 'pendiente') = (decidido_en IS NULL)
               AND (estado = 'pendiente' OR (nombre IS NOT NULL AND (empleado_id IS NOT NULL OR user_id IS NOT NULL)))
               AND (estado = 'rechazado' OR motivo IS NULL))");
        DB::statement("ALTER TABLE requerimiento_aprobaciones ADD CONSTRAINT requerimiento_aprobaciones_motivo_mayusculas
            CHECK (motivo IS NULL OR (motivo = UPPER(motivo) AND motivo = BTRIM(motivo) AND motivo <> ''))");
    }

    public function down(): void
    {
        Schema::dropIfExists('requerimiento_aprobaciones');
        Schema::dropIfExists('requerimiento_items');
        Schema::dropIfExists('requerimientos');
        Schema::dropIfExists('reemplazos_aprobacion');
        Schema::dropIfExists('flujo_aprobacion_niveles');
        Schema::dropIfExists('flujos_aprobacion');
        DB::statement('ALTER TABLE tipos_requerimiento DROP CONSTRAINT IF EXISTS tipos_requerimiento_clase_valida');
        Schema::table('tipos_requerimiento', function (Blueprint $table) {
            $table->dropColumn('clase');
        });
        DB::statement('ALTER TABLE areas DROP CONSTRAINT IF EXISTS areas_codigo_valido');
        Schema::table('areas', function (Blueprint $table) {
            $table->dropUnique(['empresa_id', 'codigo']);
            $table->dropColumn('codigo');
        });
    }
};
