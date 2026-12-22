<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * RRHH «Ficha e ingreso del trabajador», fase 8: requisitos y conformidad.
 *
 * - `ficha_requisitos`: qué requisitos (Configuración de RRHH) ya entregó el
 *   trabajador EN FÍSICO. Una fila = recibido (quién lo marcó y cuándo).
 * - En `fichas_trabajador`, la revisión de Recursos Humanos:
 *   `revision_estado` pendiente | observado | conforme, `revision_observacion`
 *   (lo que debe corregir, o el motivo por el que se quitó la conformidad),
 *   quién y cuándo. Con «conforme» la ficha queda cerrada para el trabajador.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ficha_requisitos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ficha_trabajador_id')->constrained('fichas_trabajador')->cascadeOnDelete();
            // Sin borrar en cascada: un requisito ya marcado no se borra, se desactiva.
            $table->foreignId('rrhh_requisito_id')->constrained('rrhh_requisitos')->restrictOnDelete();
            $table->foreignId('recibido_por')->nullable()->constrained('empleados')->nullOnDelete();
            $table->string('recibido_nombre', 200)->nullable();
            $table->timestamp('recibido_en');
            $table->timestamps();
            $table->unique(['ficha_trabajador_id', 'rrhh_requisito_id']);
        });

        Schema::table('fichas_trabajador', function (Blueprint $table) {
            $table->string('revision_estado', 12)->default('pendiente');
            $table->string('revision_observacion', 500)->nullable();
            $table->string('revision_nombre', 200)->nullable();
            $table->timestamp('revision_en')->nullable();
        });
        DB::statement("ALTER TABLE fichas_trabajador ADD CONSTRAINT fichas_trabajador_revision_ok CHECK (revision_estado IN ('pendiente', 'observado', 'conforme'))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE fichas_trabajador DROP CONSTRAINT IF EXISTS fichas_trabajador_revision_ok');
        Schema::table('fichas_trabajador', function (Blueprint $table) {
            $table->dropColumn(['revision_estado', 'revision_observacion', 'revision_nombre', 'revision_en']);
        });
        Schema::dropIfExists('ficha_requisitos');
    }
};
