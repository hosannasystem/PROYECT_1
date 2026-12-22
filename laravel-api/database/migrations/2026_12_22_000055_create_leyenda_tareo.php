<?php

use App\Models\RrhhLeyendaTareo;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Recursos Humanos, «Leyenda de tareo» (hoja «10. LEYENDA DE TAREO»), fase 1.
 *
 * - rrhh_leyenda_tareo: los ítems con que se marcará cada día del tareo
 *   (Selección, Inducción, Asistiendo, Permiso…): descripción, abreviatura
 *   (la escribe RRHH; sin repetir), código numérico (sin repetir) y las
 *   horas trabajadas que cuenta ese día para RÉGIMEN COMÚN y para RÉGIMEN
 *   DE CONSTRUCCIÓN CIVIL (de 0 a 24, con medias horas). Un ítem ya usado
 *   en un tareo no se borra: se desactiva.
 * - rrhh_configuracion: horas proyectadas al mes por régimen (240 / 300).
 *
 * Estas horas salen por defecto más adelante en el tareo, en Producción y
 * en las áreas que necesiten ver horas. Las empresas que ya existen reciben
 * los 9 ítems del modelo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rrhh_leyenda_tareo', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas');
            $table->unsignedSmallInteger('orden');
            $table->string('descripcion', 60);
            $table->string('abreviatura', 5);
            $table->integer('codigo');
            $table->decimal('horas_comun', 3, 1);
            $table->decimal('horas_rcc', 3, 1);
            $table->boolean('activo')->default(true);
            $table->timestamps();
            $table->index(['empresa_id', 'orden']);
        });
        // Se guardan en mayúsculas; sin repetir dentro de la empresa. Las
        // reglas de «sin repetir» se revisan al final de cada guardado
        // (DEFERRABLE): así se pueden intercambiar abreviaturas o códigos.
        DB::statement("ALTER TABLE rrhh_leyenda_tareo ADD CONSTRAINT rrhh_leyenda_textos_ok CHECK (btrim(descripcion) <> '' AND descripcion = upper(descripcion) AND btrim(abreviatura) <> '' AND abreviatura = upper(abreviatura))");
        DB::statement('ALTER TABLE rrhh_leyenda_tareo ADD CONSTRAINT rrhh_leyenda_codigo_ok CHECK (codigo BETWEEN 1 AND 999)');
        DB::statement('ALTER TABLE rrhh_leyenda_tareo ADD CONSTRAINT rrhh_leyenda_horas_ok CHECK (horas_comun BETWEEN 0 AND 24 AND horas_rcc BETWEEN 0 AND 24 AND horas_comun * 2 = floor(horas_comun * 2) AND horas_rcc * 2 = floor(horas_rcc * 2))');
        DB::statement('ALTER TABLE rrhh_leyenda_tareo ADD CONSTRAINT rrhh_leyenda_abreviatura_unica UNIQUE (empresa_id, abreviatura) DEFERRABLE INITIALLY DEFERRED');
        DB::statement('ALTER TABLE rrhh_leyenda_tareo ADD CONSTRAINT rrhh_leyenda_codigo_unico UNIQUE (empresa_id, codigo) DEFERRABLE INITIALLY DEFERRED');
        DB::statement('ALTER TABLE rrhh_leyenda_tareo ADD CONSTRAINT rrhh_leyenda_descripcion_unica UNIQUE (empresa_id, descripcion) DEFERRABLE INITIALLY DEFERRED');

        Schema::table('rrhh_configuracion', function (Blueprint $table) {
            $table->decimal('horas_mes_comun', 4, 1)->default(240);
            $table->decimal('horas_mes_rcc', 4, 1)->default(300);
        });
        DB::statement('ALTER TABLE rrhh_configuracion ADD CONSTRAINT rrhh_configuracion_horas_mes_ok CHECK (horas_mes_comun BETWEEN 0 AND 744 AND horas_mes_rcc BETWEEN 0 AND 744 AND horas_mes_comun * 2 = floor(horas_mes_comun * 2) AND horas_mes_rcc * 2 = floor(horas_mes_rcc * 2))');

        // Las empresas que ya existen reciben los 9 ítems del modelo.
        foreach (DB::table('empresas')->pluck('id') as $empresaId) {
            RrhhLeyendaTareo::crearIniciales($empresaId);
        }
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE rrhh_configuracion DROP CONSTRAINT IF EXISTS rrhh_configuracion_horas_mes_ok');
        Schema::table('rrhh_configuracion', function (Blueprint $table) {
            $table->dropColumn(['horas_mes_comun', 'horas_mes_rcc']);
        });
        Schema::dropIfExists('rrhh_leyenda_tareo');
    }
};
