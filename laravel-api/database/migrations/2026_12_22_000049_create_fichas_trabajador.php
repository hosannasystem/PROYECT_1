<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Recursos Humanos, «Ficha e ingreso del trabajador», fase 1: FICHA DEL
 * TRABAJADOR (formato «Registro de datos del colaborador» y los datos que
 * piden el formato pensionario y las declaraciones juradas de domicilio y de
 * renta de quinta categoría).
 *
 * - UNA ficha por empresa y número de documento: el mismo trabajador llena
 *   una sola vez aunque esté en la lista de varios proyectos (se une sola a
 *   los registros de «trabajadores» con ese DNI).
 * - Las listas del formato (estudios, cursos, idiomas, software, experiencia,
 *   referencias, máquinas, familiares) van en columnas jsonb: solo se
 *   muestran y se imprimen; el modelo FichaTrabajador las revisa y limpia.
 * - codigo_trabajador, regimen, fecha_inicio_laboral y remuneracion los
 *   pone Recursos Humanos (opcionales: si están vacíos salen en blanco en
 *   el PDF para llenarlos a mano).
 * - Los PDF NO se guardan: se arman al momento con estos datos.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fichas_trabajador', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas');

            // I. Datos generales
            $table->string('apellido_paterno', 60);
            $table->string('apellido_materno', 60)->nullable();
            $table->string('nombres', 80);
            $table->string('codigo_trabajador', 20)->nullable();
            $table->char('sexo', 1)->nullable();
            $table->date('fecha_nacimiento')->nullable();
            $table->char('nacimiento_distrito_id', 6)->nullable();
            $table->string('nacionalidad', 40)->nullable();
            $table->string('tipo_documento', 12)->default('dni');
            $table->string('numero_documento', 15);
            $table->char('ubigeo_dni', 6)->nullable();
            $table->string('correo', 150)->nullable();
            $table->string('licencia_categoria', 15)->nullable();
            $table->string('licencia_numero', 20)->nullable();

            // Domicilio actual
            $table->string('domicilio_direccion', 200)->nullable();
            $table->char('domicilio_distrito_id', 6)->nullable();
            $table->string('telefono_domicilio', 20)->nullable();
            $table->string('telefono_celular', 20)->nullable();
            $table->string('telefono_emergencia', 20)->nullable();
            $table->string('estado_civil', 12)->nullable();

            // Sistema de pensiones (el que tiene hoy)
            $table->string('sistema_pension', 3)->nullable();
            $table->string('afp_nombre', 12)->nullable();
            $table->string('cuspp', 15)->nullable();
            $table->date('fecha_afiliacion')->nullable();

            // Cuentas bancarias
            $table->string('cuenta_sueldo_numero', 30)->nullable();
            $table->string('cuenta_sueldo_banco', 60)->nullable();
            $table->string('cuenta_cts_numero', 30)->nullable();
            $table->string('cuenta_cts_banco', 60)->nullable();

            // II. Grado de instrucción (el último)
            $table->string('nivel_educativo', 25)->nullable();
            $table->string('educacion_centro', 150)->nullable();
            $table->smallInteger('educacion_desde')->nullable();
            $table->smallInteger('educacion_hasta')->nullable();
            $table->string('educacion_certificado', 40)->nullable();

            // Listas del formato
            $table->jsonb('profesiones')->default('[]');
            $table->jsonb('cursos')->default('[]');
            $table->jsonb('idiomas')->default('[]');
            $table->jsonb('software')->default('[]');
            $table->jsonb('experiencias')->default('[]');
            $table->jsonb('referencias_laborales')->default('[]');
            $table->jsonb('referencias_personales')->default('[]');
            $table->jsonb('maquinas')->default('[]');
            $table->jsonb('familiares')->default('[]');

            // V. Personal de comunidad y viajes
            $table->boolean('comunidad_pertenece')->nullable();
            $table->string('comunidad_nombre', 120)->nullable();
            $table->boolean('disponible_viajar')->nullable();

            // Formato pensionario
            $table->string('pension_elige', 3)->nullable();
            $table->boolean('estado_cuenta_por_correo')->nullable();

            // Declaraciones juradas
            $table->boolean('quinta_ingresos')->nullable();
            $table->string('lugar_firma', 60)->nullable();

            // Lo pone Recursos Humanos
            $table->string('regimen', 20)->nullable();
            $table->date('fecha_inicio_laboral')->nullable();
            $table->decimal('remuneracion', 12, 2)->nullable();

            $table->foreignId('actualizado_por')->nullable()->constrained('empleados')->nullOnDelete();
            $table->string('actualizado_nombre', 200)->nullable();
            $table->timestamps();

            $table->foreign('nacimiento_distrito_id')->references('id')->on('distritos');
            $table->foreign('domicilio_distrito_id')->references('id')->on('distritos');
            $table->unique(['empresa_id', 'numero_documento'], 'fichas_trabajador_documento_unico');
        });

        $reglas = [
            'sexo_ok' => "sexo IS NULL OR sexo IN ('M','F')",
            'documento_ok' => "tipo_documento IN ('dni','ce','pasaporte','otro') AND (tipo_documento <> 'dni' OR numero_documento ~ '^[0-9]{8}$')",
            'estado_civil_ok' => "estado_civil IS NULL OR estado_civil IN ('soltero','casado','conviviente')",
            'pension_ok' => "sistema_pension IS NULL OR sistema_pension IN ('afp','snp')",
            'afp_ok' => "afp_nombre IS NULL OR afp_nombre IN ('integra','prima','profuturo','habitat')",
            'nivel_ok' => "nivel_educativo IS NULL OR nivel_educativo IN ('secundaria_incompleta','secundaria_completa','superior_incompleta','superior_completa','posgrado')",
            'elige_ok' => "pension_elige IS NULL OR pension_elige IN ('snp','spp')",
            'regimen_ok' => "regimen IS NULL OR regimen IN ('construccion_civil','regimen_comun')",
            'remuneracion_ok' => 'remuneracion IS NULL OR remuneracion >= 0',
            'nombre_ok' => "btrim(apellido_paterno) <> '' AND btrim(nombres) <> ''",
        ];
        foreach ($reglas as $nombre => $regla) {
            DB::statement("ALTER TABLE fichas_trabajador ADD CONSTRAINT fichas_trabajador_$nombre CHECK ($regla)");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('fichas_trabajador');
    }
};
