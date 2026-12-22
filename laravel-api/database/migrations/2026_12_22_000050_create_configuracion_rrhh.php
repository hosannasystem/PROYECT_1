<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Recursos Humanos, «Ficha e ingreso del trabajador», fase 2: CONFIGURACIÓN
 * DE RRHH (una por empresa; la edita Recursos Humanos, el gerente solo ve).
 *
 * - rrhh_configuracion: versión de los mensajes. Cada vez que RRHH cambia
 *   los mensajes sube la versión y los trabajadores deben volver a aceptar.
 * - rrhh_mensajes: lista numerada de mensajes de condiciones que el
 *   trabajador lee y acepta antes de seguir.
 * - rrhh_requisitos: lista de requisitos de ingreso (CV documentado, copia
 *   de DNI…) que RRHH marca después como conforme / observado.
 * - rrhh_formatos: código, versión y fecha de aprobación de cada formato
 *   impreso (ficha, inducción, sistema pensionario, declaraciones juradas,
 *   kardex de EPP).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rrhh_configuracion', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->unique()->constrained('empresas');
            $table->unsignedInteger('mensajes_version')->default(0);
            $table->timestamp('mensajes_cambiados_en')->nullable();
            $table->string('actualizado_nombre', 200)->nullable();
            $table->timestamps();
        });

        Schema::create('rrhh_mensajes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas');
            $table->unsignedSmallInteger('orden');
            $table->text('texto');
            $table->timestamps();
            $table->index(['empresa_id', 'orden']);
        });
        DB::statement("ALTER TABLE rrhh_mensajes ADD CONSTRAINT rrhh_mensajes_texto_ok CHECK (btrim(texto) <> '' AND length(texto) <= 2000)");

        Schema::create('rrhh_requisitos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas');
            $table->unsignedSmallInteger('orden');
            $table->string('nombre', 150);
            $table->boolean('activo')->default(true);
            $table->timestamps();
            $table->index(['empresa_id', 'orden']);
        });
        DB::statement("ALTER TABLE rrhh_requisitos ADD CONSTRAINT rrhh_requisitos_nombre_ok CHECK (btrim(nombre) <> '')");
        DB::statement('CREATE UNIQUE INDEX rrhh_requisitos_nombre_unico ON rrhh_requisitos (empresa_id, upper(nombre))');

        Schema::create('rrhh_formatos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas');
            $table->string('tipo', 20);
            $table->string('codigo', 20)->nullable();
            $table->string('version', 10)->default('1');
            $table->date('fecha_aprobacion')->nullable();
            $table->timestamps();
            $table->unique(['empresa_id', 'tipo']);
        });
        DB::statement("ALTER TABLE rrhh_formatos ADD CONSTRAINT rrhh_formatos_tipo_ok CHECK (tipo IN ('ficha','induccion','pensionario','domicilio','quinta','kardex_epp'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('rrhh_formatos');
        Schema::dropIfExists('rrhh_requisitos');
        Schema::dropIfExists('rrhh_mensajes');
        Schema::dropIfExists('rrhh_configuracion');
    }
};
