<?php

use App\Models\RrhhLeyendaEstado;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Recursos Humanos, «Estado de personal» (paso 25), fase 1.
 *
 * - trabajadores.operador_tipo: quiénes lo usan (operadores de maquinaria
 *   pesada y conductores de equipo liviano). Vacío = no lo usa.
 * - rrhh_leyenda_estado: leyenda de la empresa (T Trabajando, S Sin frente de
 *   trabajo, SIN Sin equipo). Uno solo es «trabajando»: el estado por defecto.
 * - estados_personal: cada parada (inicio, fin, motivo). Sin fin = sigue
 *   parado. Quien no tiene una parada abierta está trabajando. Al terminar
 *   guarda los minutos y los días.
 * - estados_personal_cambios: qué corrigió o anuló RRHH, quién y cuándo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trabajadores', function (Blueprint $table) {
            $table->string('operador_tipo', 20)->nullable();
        });
        DB::statement("ALTER TABLE trabajadores ADD CONSTRAINT trabajadores_operador_tipo_ok CHECK (operador_tipo IN ('maquinaria_pesada', 'equipo_liviano'))");

        Schema::create('rrhh_leyenda_estado', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas');
            $table->unsignedSmallInteger('orden');
            $table->string('codigo', 5);
            $table->string('nombre', 60);
            $table->boolean('trabajando')->default(false);
            $table->boolean('activo')->default(true);
            $table->timestamps();
            $table->index(['empresa_id', 'orden']);
        });
        DB::statement("ALTER TABLE rrhh_leyenda_estado ADD CONSTRAINT rrhh_leyenda_estado_ok CHECK (btrim(codigo) <> '' AND codigo = upper(codigo) AND btrim(nombre) <> '' AND nombre = upper(nombre) AND (activo OR NOT trabajando))");
        // Se revisan al final del guardado: así se pueden intercambiar códigos o nombres.
        DB::statement('ALTER TABLE rrhh_leyenda_estado ADD CONSTRAINT rrhh_leyenda_estado_codigo_unico UNIQUE (empresa_id, codigo) DEFERRABLE INITIALLY DEFERRED');
        DB::statement('ALTER TABLE rrhh_leyenda_estado ADD CONSTRAINT rrhh_leyenda_estado_nombre_unico UNIQUE (empresa_id, nombre) DEFERRABLE INITIALLY DEFERRED');
        DB::statement('CREATE UNIQUE INDEX rrhh_leyenda_estado_un_trabajando ON rrhh_leyenda_estado (empresa_id) WHERE trabajando');

        Schema::create('estados_personal', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas');
            $table->foreignId('proyecto_id')->constrained('proyectos');
            $table->foreignId('trabajador_id')->constrained('trabajadores')->restrictOnDelete();
            $table->string('dni', 12);
            $table->string('nombre_completo', 200);
            $table->string('cargo', 120)->nullable();
            $table->string('operador_tipo', 20);
            $table->foreignId('rrhh_leyenda_estado_id')->constrained('rrhh_leyenda_estado')->restrictOnDelete();
            $table->timestamp('inicio');
            $table->timestamp('fin')->nullable();
            $table->string('motivo', 300);
            $table->boolean('varios_dias')->default(false);
            $table->unsignedInteger('minutos')->nullable();
            $table->unsignedSmallInteger('dias')->nullable();
            $table->boolean('cerrado_por_sistema')->default(false);
            $table->string('corregido_nombre', 200)->nullable();
            $table->timestamp('corregido_en')->nullable();
            $table->string('anulado_nombre', 200)->nullable();
            $table->timestamp('anulado_en')->nullable();
            $table->timestamps();
            $table->index(['proyecto_id', 'inicio']);
            $table->index(['empresa_id', 'dni', 'inicio']);
        });
        DB::statement("ALTER TABLE estados_personal ADD CONSTRAINT estados_personal_ok CHECK (btrim(motivo) <> ''
            AND operador_tipo IN ('maquinaria_pesada', 'equipo_liviano')
            AND (fin IS NULL OR fin > inicio)
            AND (fin IS NULL) = (minutos IS NULL) AND (fin IS NULL) = (dias IS NULL)
            AND (minutos IS NULL OR minutos >= 0) AND (dias IS NULL OR dias >= 1)
            AND (NOT cerrado_por_sistema OR fin IS NOT NULL)
            AND (anulado_en IS NULL) = (anulado_nombre IS NULL))");
        DB::statement('CREATE UNIQUE INDEX estados_personal_uno_abierto ON estados_personal (empresa_id, dni) WHERE fin IS NULL AND anulado_en IS NULL');

        Schema::create('estados_personal_cambios', function (Blueprint $table) {
            $table->id();
            $table->foreignId('estado_personal_id')->constrained('estados_personal')->cascadeOnDelete();
            $table->string('campo', 20);
            $table->text('antes')->nullable();
            $table->text('despues')->nullable();
            $table->string('nombre', 200);
            $table->timestamp('created_at')->nullable();
        });

        // Las empresas que ya existen reciben la leyenda de la hoja.
        foreach (DB::table('empresas')->pluck('id') as $empresaId) {
            RrhhLeyendaEstado::crearIniciales($empresaId);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('estados_personal_cambios');
        Schema::dropIfExists('estados_personal');
        Schema::dropIfExists('rrhh_leyenda_estado');
        DB::statement('ALTER TABLE trabajadores DROP CONSTRAINT IF EXISTS trabajadores_operador_tipo_ok');
        Schema::table('trabajadores', fn (Blueprint $table) => $table->dropColumn('operador_tipo'));
    }
};
