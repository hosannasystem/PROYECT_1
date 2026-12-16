<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Proveedores de cada empresa (Bloque B de Logística).
 *
 * - `enlaces_proveedor`: los links que crea el logístico. No vencen; el
 *   logístico los desactiva o los elimina cuando quiere. Con un link el
 *   proveedor llena sus datos y crea su clave.
 * - `proveedores`: datos generales (hoja «Datos generales») y, a la vez,
 *   la cuenta con la que el proveedor entra (RUC + clave). Una cuenta por
 *   empresa: el mismo RUC en dos empresas son dos registros. Nace
 *   «pendiente» y el logístico lo aprueba.
 * - `proveedor_cuentas_bancarias`: hoja «Datos bancarios» (banco,
 *   nomenclatura, número, CCI, moneda).
 *
 * Textos en MAYÚSCULAS (menos el correo, en minúsculas).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('enlaces_proveedor', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->string('token', 64)->unique();
            // Para que el logístico reconozca el link (ej. «FERRETERÍAS»).
            $table->string('nombre', 100)->nullable();
            $table->boolean('activo')->default(true);
            $table->foreignId('cuenta_empleado_id')->nullable()->constrained('cuentas_empleado')->nullOnDelete();
            $table->timestamps();

            $table->index('empresa_id');
        });

        Schema::create('proveedores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            // Si el link se elimina, el proveedor queda (sin link).
            $table->foreignId('enlace_proveedor_id')->nullable()->constrained('enlaces_proveedor')->nullOnDelete();
            $table->char('ruc', 11);
            $table->string('razon_social', 200);
            $table->string('direccion', 200);
            $table->string('distrito', 100);
            $table->string('provincia', 100);
            $table->string('departamento', 100);
            $table->string('celular', 15);
            $table->string('correo', 150);
            $table->date('fecha_inicio_actividad')->nullable();
            // Actividad económica según SUNAT: hasta 3, cada una con su CIIU.
            foreach ([1, 2, 3] as $n) {
                $table->string("actividad_{$n}", 150)->nullable();
                $table->string("ciiu_{$n}", 10)->nullable();
            }
            $table->string('comentario', 500)->nullable();
            $table->string('estado', 15)->default('pendiente');
            $table->timestamp('aprobado_en')->nullable();
            // Si un proveedor aprobado cambia sus cuentas, vuelve a pendiente: cuándo fue.
            $table->timestamp('cuentas_cambiadas_en')->nullable();
            $table->string('password');
            $table->rememberToken();
            // created_at = «Fecha de creación de proveedor».
            $table->timestamps();

            $table->unique(['empresa_id', 'ruc']);
            $table->index('ruc');
        });

        Schema::create('proveedor_cuentas_bancarias', function (Blueprint $table) {
            $table->id();
            $table->foreignId('proveedor_id')->constrained('proveedores')->cascadeOnDelete();
            $table->string('banco', 100);
            $table->string('nomenclatura', 15);
            $table->string('numero_cuenta', 30);
            $table->string('cci', 20)->nullable();
            $table->foreignId('moneda_id')->constrained('monedas')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['proveedor_id', 'banco', 'numero_cuenta']);
        });

        // Aunque falle el programa: reglas fijas en la base de datos.
        DB::statement("ALTER TABLE enlaces_proveedor ADD CONSTRAINT enlaces_proveedor_nombre_mayusculas
            CHECK (nombre IS NULL OR (nombre = UPPER(nombre) AND nombre = BTRIM(nombre) AND nombre <> ''))");

        DB::statement("ALTER TABLE proveedores ADD CONSTRAINT proveedores_ruc_valido
            CHECK (ruc ~ '^(10|15|16|17|20)[0-9]{9}$')");
        DB::statement("ALTER TABLE proveedores ADD CONSTRAINT proveedores_estado_valido
            CHECK (estado IN ('pendiente', 'aprobado', 'inactivo'))");
        DB::statement("ALTER TABLE proveedores ADD CONSTRAINT proveedores_celular_valido
            CHECK (celular ~ '^[0-9]{6,15}$')");
        DB::statement("ALTER TABLE proveedores ADD CONSTRAINT proveedores_correo_minusculas
            CHECK (correo = LOWER(BTRIM(correo)) AND correo LIKE '%_@_%')");
        foreach (['ciiu_1', 'ciiu_2', 'ciiu_3'] as $col) {
            DB::statement("ALTER TABLE proveedores ADD CONSTRAINT proveedores_{$col}_valido
                CHECK ({$col} IS NULL OR {$col} ~ '^[0-9]{1,10}$')");
        }
        $obligatorios = ['razon_social', 'direccion', 'distrito', 'provincia', 'departamento'];
        $opcionales = ['actividad_1', 'actividad_2', 'actividad_3', 'comentario'];
        foreach ([...$obligatorios, ...$opcionales] as $col) {
            DB::statement("ALTER TABLE proveedores ADD CONSTRAINT proveedores_{$col}_mayusculas
                CHECK ({$col} IS NULL OR ({$col} = UPPER({$col}) AND {$col} = BTRIM({$col}) AND {$col} <> ''))");
        }

        DB::statement("ALTER TABLE proveedor_cuentas_bancarias ADD CONSTRAINT proveedor_cuentas_bancarias_banco_mayusculas
            CHECK (banco = UPPER(banco) AND banco = BTRIM(banco) AND banco <> '')");
        DB::statement("ALTER TABLE proveedor_cuentas_bancarias ADD CONSTRAINT proveedor_cuentas_bancarias_nomenclatura_valida
            CHECK (nomenclatura IN ('AHORROS', 'CORRIENTE', 'DETRACCIÓN'))");
        DB::statement("ALTER TABLE proveedor_cuentas_bancarias ADD CONSTRAINT proveedor_cuentas_bancarias_numeros_validos
            CHECK (numero_cuenta ~ '^[0-9][0-9-]*$' AND (cci IS NULL OR cci ~ '^[0-9]+$'))");
    }

    public function down(): void
    {
        DB::table('personal_access_tokens')->where('tokenable_type', 'App\\Models\\Proveedor')->delete();
        Schema::dropIfExists('proveedor_cuentas_bancarias');
        Schema::dropIfExists('proveedores');
        Schema::dropIfExists('enlaces_proveedor');
    }
};
