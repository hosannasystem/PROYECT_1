<?php

use App\Models\RrhhCategoria;
use App\Models\RrhhRooster;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Recursos Humanos, Bloque D «TAREO» (hoja «11. TAREO»), fase 1.
 *
 * Configuración que usa el tareo:
 * - rrhh_categorias: categorías de construcción civil (OPERARIO, OFICIAL,
 *   PEÓN…), las edita RRHH.
 * - rrhh_roosters: régimen de días (14x7, 5x2…): días de trabajo, días
 *   libres, día de salida y de retorno. Sirve para proponer los «DL».
 * - rrhh_turnos: horario de trabajo de cada PROYECTO (turno DÍA: ingreso,
 *   refrigerio, almuerzo, salida). Con él se calculan las horas del día
 *   cuando cambian la hora de entrada o de salida.
 * - rrhh_feriados y rrhh_configuracion.plazo_justificacion: el trabajador
 *   justifica una falta dentro de N días hábiles (lunes a sábado, sin
 *   feriados), contados desde el día siguiente.
 * - enlaces_trabajador.regimen: el link de registro ya lleva el régimen; el
 *   trabajador que entra por él queda con ese régimen.
 * - trabajadores: régimen, tipo (empleado / obrero), categoría, turno,
 *   rooster y el día en que empezó su ciclo de rooster. El régimen se copia
 *   de la ficha (si la tenía).
 *
 * El tareo:
 * - tareos: UNO por proyecto + mes + régimen. Estados: abierto (RRHH lo
 *   llena) → enviado (al Residente) → cerrado (aprobado; ya nadie edita)
 *   o devuelto (con motivo; RRHH corrige y vuelve a enviar).
 * - tareo_trabajadores: los trabajadores de ese tareo, con copia de sus
 *   datos (código, nombre, DNI, cargo, categoría, tipo) que quedan fijos al
 *   cerrar.
 * - tareo_dias: una casilla por trabajador y día: ítem de la leyenda,
 *   horas (de la leyenda, o calculadas por entrada/salida, o corregidas a
 *   mano), motivo (descanso médico, permiso, falta) y si quedó BLOQUEADA
 *   (falta declarada improcedente).
 * - tareo_justificaciones + tareo_justificacion_mensajes: el trabajador
 *   justifica una falta; conversación corta con RRHH hasta que la acepta o
 *   la declara improcedente.
 * - tareo_comentarios: comentario de Producción y del Residente por
 *   trabajador del tareo.
 *
 * Además: módulo de área nuevo «Planillas» (el área que hace las boletas y
 * paga; solo ve el tareo cerrado). Lo marca el gerente en «Áreas».
 */
return new class extends Migration
{
    private const REGIMENES = "('regimen_comun','construccion_civil')";

    public function up(): void
    {
        Schema::create('rrhh_categorias', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas');
            $table->unsignedSmallInteger('orden');
            $table->string('nombre', 40);
            $table->boolean('activo')->default(true);
            $table->timestamps();
            $table->unique(['empresa_id', 'nombre']);
        });
        DB::statement("ALTER TABLE rrhh_categorias ADD CONSTRAINT rrhh_categorias_nombre_ok CHECK (btrim(nombre) <> '' AND nombre = upper(nombre))");

        Schema::create('rrhh_roosters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas');
            $table->unsignedSmallInteger('orden');
            $table->string('nombre', 20);
            $table->unsignedSmallInteger('dias_trabajo');
            $table->unsignedSmallInteger('dias_libres');
            // Día de la semana (1 = lunes … 7 = domingo); solo informativo.
            $table->unsignedSmallInteger('dia_salida')->nullable();
            $table->unsignedSmallInteger('dia_retorno')->nullable();
            $table->boolean('activo')->default(true);
            $table->timestamps();
            $table->unique(['empresa_id', 'nombre']);
        });
        DB::statement("ALTER TABLE rrhh_roosters ADD CONSTRAINT rrhh_roosters_ok CHECK (btrim(nombre) <> '' AND nombre = upper(nombre)
            AND dias_trabajo BETWEEN 1 AND 90 AND dias_libres BETWEEN 0 AND 90
            AND (dia_salida IS NULL OR dia_salida BETWEEN 1 AND 7) AND (dia_retorno IS NULL OR dia_retorno BETWEEN 1 AND 7))");

        Schema::create('rrhh_turnos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas');
            $table->foreignId('proyecto_id')->constrained('proyectos')->cascadeOnDelete();
            $table->unsignedSmallInteger('orden');
            $table->string('nombre', 30);
            $table->time('ingreso');
            $table->time('salida');
            $table->time('refrigerio_inicio')->nullable();
            $table->time('refrigerio_fin')->nullable();
            $table->time('almuerzo_inicio')->nullable();
            $table->time('almuerzo_fin')->nullable();
            $table->boolean('activo')->default(true);
            $table->timestamps();
            $table->unique(['proyecto_id', 'nombre']);
        });
        DB::statement("ALTER TABLE rrhh_turnos ADD CONSTRAINT rrhh_turnos_ok CHECK (btrim(nombre) <> '' AND nombre = upper(nombre) AND ingreso <> salida
            AND ((refrigerio_inicio IS NULL) = (refrigerio_fin IS NULL)) AND ((almuerzo_inicio IS NULL) = (almuerzo_fin IS NULL)))");

        Schema::create('rrhh_feriados', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas');
            $table->date('fecha');
            $table->string('descripcion', 100);
            $table->timestamps();
            $table->unique(['empresa_id', 'fecha']);
        });

        Schema::table('rrhh_configuracion', function (Blueprint $table) {
            $table->unsignedSmallInteger('plazo_justificacion')->default(3);
        });
        DB::statement('ALTER TABLE rrhh_configuracion ADD CONSTRAINT rrhh_configuracion_plazo_ok CHECK (plazo_justificacion BETWEEN 1 AND 30)');

        Schema::table('enlaces_trabajador', function (Blueprint $table) {
            $table->string('regimen', 20)->nullable();
        });
        DB::statement('ALTER TABLE enlaces_trabajador ADD CONSTRAINT enlaces_trabajador_regimen_ok CHECK (regimen IS NULL OR regimen IN '.self::REGIMENES.')');

        Schema::table('trabajadores', function (Blueprint $table) {
            $table->string('regimen', 20)->nullable();
            $table->string('tipo_trabajador', 10)->nullable();
            $table->foreignId('rrhh_categoria_id')->nullable()->constrained('rrhh_categorias');
            $table->foreignId('rrhh_turno_id')->nullable()->constrained('rrhh_turnos')->nullOnDelete();
            $table->foreignId('rrhh_rooster_id')->nullable()->constrained('rrhh_roosters');
            $table->date('rooster_inicio')->nullable();
        });
        DB::statement('ALTER TABLE trabajadores ADD CONSTRAINT trabajadores_regimen_ok CHECK (regimen IS NULL OR regimen IN '.self::REGIMENES.')');
        DB::statement("ALTER TABLE trabajadores ADD CONSTRAINT trabajadores_tipo_ok CHECK (tipo_trabajador IS NULL OR tipo_trabajador IN ('empleado','obrero'))");
        // El régimen que RRHH ya puso en la ficha pasa a la lista de cada proyecto (mismo DNI).
        DB::statement('UPDATE trabajadores t SET regimen = f.regimen FROM fichas_trabajador f
            WHERE f.empresa_id = t.empresa_id AND f.numero_documento = t.dni AND f.regimen IS NOT NULL AND t.regimen IS NULL');

        Schema::create('tareos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas');
            $table->foreignId('proyecto_id')->constrained('proyectos');
            $table->unsignedSmallInteger('anio');
            $table->unsignedSmallInteger('mes');
            $table->string('regimen', 20);
            $table->string('estado', 10)->default('abierto');
            // Horas proyectadas al mes: se copian de la configuración al cerrar.
            $table->decimal('horas_mes', 4, 1)->nullable();
            $table->foreignId('creado_por')->nullable()->constrained('empleados')->nullOnDelete();
            $table->string('creado_nombre', 200)->nullable();
            $table->foreignId('elaborado_por')->nullable()->constrained('empleados')->nullOnDelete();
            $table->string('elaborado_nombre', 200)->nullable();
            $table->string('elaborado_cargo', 120)->nullable();
            $table->timestamp('elaborado_en')->nullable();
            $table->foreignId('aprobado_por')->nullable()->constrained('empleados')->nullOnDelete();
            $table->string('aprobado_nombre', 200)->nullable();
            $table->string('aprobado_cargo', 120)->nullable();
            $table->timestamp('aprobado_en')->nullable();
            $table->string('devuelto_nombre', 200)->nullable();
            $table->timestamp('devuelto_en')->nullable();
            $table->string('motivo_devolucion', 500)->nullable();
            $table->timestamps();
            $table->unique(['proyecto_id', 'anio', 'mes', 'regimen']);
        });
        DB::statement('ALTER TABLE tareos ADD CONSTRAINT tareos_ok CHECK (mes BETWEEN 1 AND 12 AND anio BETWEEN 2000 AND 2100
            AND regimen IN '.self::REGIMENES." AND estado IN ('abierto','enviado','devuelto','cerrado'))");

        Schema::create('tareo_trabajadores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tareo_id')->constrained('tareos')->cascadeOnDelete();
            $table->foreignId('trabajador_id')->constrained('trabajadores');
            $table->unsignedSmallInteger('orden')->default(0);
            $table->string('codigo', 10);
            $table->string('nombre_completo', 200);
            $table->string('dni', 8)->nullable();
            $table->string('cargo', 100)->nullable();
            $table->string('categoria', 40)->nullable();
            $table->string('tipo_trabajador', 10)->nullable();
            $table->timestamps();
            $table->unique(['tareo_id', 'trabajador_id']);
        });

        Schema::create('tareo_dias', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tareo_trabajador_id')->constrained('tareo_trabajadores')->cascadeOnDelete();
            $table->date('fecha');
            $table->foreignId('rrhh_leyenda_tareo_id')->constrained('rrhh_leyenda_tareo');
            $table->decimal('horas', 4, 2);
            $table->time('hora_entrada')->nullable();
            $table->time('hora_salida')->nullable();
            $table->boolean('horas_manual')->default(false);
            $table->string('motivo', 500)->nullable();
            $table->boolean('bloqueado')->default(false);
            $table->foreignId('registrado_por')->nullable()->constrained('empleados')->nullOnDelete();
            $table->string('registrado_nombre', 200)->nullable();
            $table->timestamps();
            $table->unique(['tareo_trabajador_id', 'fecha']);
        });
        DB::statement('ALTER TABLE tareo_dias ADD CONSTRAINT tareo_dias_horas_ok CHECK (horas BETWEEN 0 AND 24)');

        Schema::create('tareo_justificaciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tareo_dia_id')->unique()->constrained('tareo_dias')->cascadeOnDelete();
            $table->string('estado', 12)->default('abierta');
            $table->string('respondido_nombre', 200)->nullable();
            $table->timestamp('respondido_en')->nullable();
            $table->timestamps();
        });
        DB::statement("ALTER TABLE tareo_justificaciones ADD CONSTRAINT tareo_justificaciones_estado_ok CHECK (estado IN ('abierta','aceptada','improcedente'))");

        Schema::create('tareo_justificacion_mensajes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tareo_justificacion_id')->constrained('tareo_justificaciones')->cascadeOnDelete();
            $table->string('autor', 12);
            $table->string('autor_nombre', 200)->nullable();
            $table->string('texto', 1000);
            $table->timestamps();
        });
        DB::statement("ALTER TABLE tareo_justificacion_mensajes ADD CONSTRAINT tareo_justificacion_mensajes_ok CHECK (autor IN ('trabajador','rrhh') AND btrim(texto) <> '')");

        Schema::create('tareo_comentarios', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tareo_trabajador_id')->constrained('tareo_trabajadores')->cascadeOnDelete();
            $table->string('tipo', 12);
            $table->string('texto', 1000);
            $table->foreignId('autor_empleado_id')->nullable()->constrained('empleados')->nullOnDelete();
            $table->string('autor_nombre', 200)->nullable();
            $table->timestamps();
            $table->unique(['tareo_trabajador_id', 'tipo']);
        });
        DB::statement("ALTER TABLE tareo_comentarios ADD CONSTRAINT tareo_comentarios_ok CHECK (tipo IN ('produccion','residente') AND btrim(texto) <> '')");

        // Las empresas que ya existen reciben las categorías y los roosters del modelo.
        foreach (DB::table('empresas')->pluck('id') as $empresaId) {
            RrhhCategoria::crearIniciales($empresaId);
            RrhhRooster::crearIniciales($empresaId);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tareo_comentarios');
        Schema::dropIfExists('tareo_justificacion_mensajes');
        Schema::dropIfExists('tareo_justificaciones');
        Schema::dropIfExists('tareo_dias');
        Schema::dropIfExists('tareo_trabajadores');
        Schema::dropIfExists('tareos');
        DB::statement('ALTER TABLE trabajadores DROP CONSTRAINT IF EXISTS trabajadores_regimen_ok');
        DB::statement('ALTER TABLE trabajadores DROP CONSTRAINT IF EXISTS trabajadores_tipo_ok');
        Schema::table('trabajadores', function (Blueprint $table) {
            $table->dropConstrainedForeignId('rrhh_categoria_id');
            $table->dropConstrainedForeignId('rrhh_turno_id');
            $table->dropConstrainedForeignId('rrhh_rooster_id');
            $table->dropColumn(['regimen', 'tipo_trabajador', 'rooster_inicio']);
        });
        DB::statement('ALTER TABLE enlaces_trabajador DROP CONSTRAINT IF EXISTS enlaces_trabajador_regimen_ok');
        Schema::table('enlaces_trabajador', function (Blueprint $table) {
            $table->dropColumn('regimen');
        });
        DB::statement('ALTER TABLE rrhh_configuracion DROP CONSTRAINT IF EXISTS rrhh_configuracion_plazo_ok');
        Schema::table('rrhh_configuracion', function (Blueprint $table) {
            $table->dropColumn('plazo_justificacion');
        });
        Schema::dropIfExists('rrhh_feriados');
        Schema::dropIfExists('rrhh_turnos');
        Schema::dropIfExists('rrhh_roosters');
        Schema::dropIfExists('rrhh_categorias');
        DB::statement("UPDATE areas SET modulos = (modulos::jsonb - 'planillas') WHERE modulos::jsonb @> '[\"planillas\"]'::jsonb");
    }
};
