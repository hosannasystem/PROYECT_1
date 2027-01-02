<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Requerimientos de personal: cuántas personas de cada cargo se necesitan,
 * para una obra o para la oficina central (proyecto_id null).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('requerimientos_personal', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas');
            $table->foreignId('proyecto_id')->nullable()->constrained('proyectos');
            $table->smallInteger('anio');
            $table->integer('correlativo');
            $table->date('fecha');
            $table->foreignId('empleado_id')->nullable()->index()->constrained('empleados');
            $table->foreignId('user_id')->nullable()->constrained('users'); // lo pidió el gerente
            $table->string('solicitante_nombre', 200);
            $table->string('area_nombre', 100);
            $table->string('estado', 15)->default('pendiente');
            $table->foreignId('decidido_empleado_id')->nullable()->constrained('empleados'); // quien reemplaza al gerente
            $table->foreignId('decidido_user_id')->nullable()->constrained('users');
            $table->string('decidido_nombre', 200)->nullable();
            $table->string('decidido_cargo', 100)->nullable();
            $table->boolean('en_reemplazo')->default(false);
            $table->timestamp('decidido_en')->nullable();
            $table->timestamp('anulado_en')->nullable();
            $table->string('motivo', 300)->nullable(); // del rechazo o de la anulación
            $table->timestamps();
            $table->unique(['empresa_id', 'anio', 'correlativo']);
            $table->index(['empresa_id', 'estado']);
        });
        DB::statement("ALTER TABLE requerimientos_personal
            ADD CONSTRAINT requerimientos_personal_estado_ok CHECK (estado IN ('pendiente', 'aprobado', 'rechazado', 'anulado')),
            ADD CONSTRAINT requerimientos_personal_solicitante_ok CHECK (num_nonnulls(empleado_id, user_id) = 1),
            ADD CONSTRAINT requerimientos_personal_decision_ok CHECK (
                (decidido_en IS NULL OR (decidido_nombre IS NOT NULL AND num_nonnulls(decidido_empleado_id, decidido_user_id) = 1))
                AND (estado <> 'pendiente' OR decidido_en IS NULL) AND (estado NOT IN ('aprobado', 'rechazado') OR decidido_en IS NOT NULL)),
            ADD CONSTRAINT requerimientos_personal_motivo_ok CHECK ((estado IN ('rechazado', 'anulado')) = (motivo IS NOT NULL) AND (estado = 'anulado') = (anulado_en IS NOT NULL))");

        Schema::create('requerimiento_personal_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('requerimiento_personal_id')->constrained('requerimientos_personal')->cascadeOnDelete();
            $table->smallInteger('item');
            $table->string('cargo', 100);
            $table->smallInteger('cantidad');
            $table->smallInteger('tiempo');
            $table->string('tiempo_unidad', 10);
            $table->smallInteger('experiencia')->nullable(); // null = sin experiencia
            $table->string('experiencia_unidad', 10)->nullable();
            $table->string('regimen', 20);
            $table->string('observacion', 300)->nullable();
            $table->foreignId('fase_proyecto_id')->nullable()->constrained('fases_proyecto');
            $table->date('fecha_inicio');
            $table->timestamps();
            $table->unique(['requerimiento_personal_id', 'item']);
        });
        DB::statement("ALTER TABLE requerimiento_personal_items
            ADD CONSTRAINT requerimiento_personal_items_ok CHECK (cantidad BETWEEN 1 AND 999 AND tiempo BETWEEN 1 AND 999
                AND tiempo_unidad IN ('dias', 'meses', 'anios') AND (experiencia IS NULL) = (experiencia_unidad IS NULL)
                AND (experiencia IS NULL OR (experiencia BETWEEN 1 AND 600 AND experiencia_unidad IN ('meses', 'anios')))
                AND regimen IN ('regimen_comun', 'construccion_civil'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('requerimiento_personal_items');
        Schema::dropIfExists('requerimientos_personal');
    }
};
