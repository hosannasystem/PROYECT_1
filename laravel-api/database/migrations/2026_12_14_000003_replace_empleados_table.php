<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Reemplaza la tabla `empleados` de ejemplo de la plantilla (DNI único en
 * todo el sistema, sin empresa ni proyecto) por la del negocio:
 * - empresa_id + proyecto_id (vacío = corporativo / oficina central; con
 *   valor = ese proyecto o adicional);
 * - el código del empleado es su DNI (no se guarda aparte);
 * - historia: no se borran. Si alguien vuelve a una obra después de
 *   salir, se crea un registro nuevo; por eso el DNI solo no puede
 *   repetirse entre los ACTIVOS de un mismo lugar.
 * - user_id: el gerente, que aparece como «Gerente general» en corporativo.
 * - password: para cuando los empleados entren al sistema (más adelante).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('personal_access_tokens')->where('tokenable_type', 'App\\Models\\Empleado')->delete();
        Schema::dropIfExists('empleados');

        Schema::create('empleados', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->foreignId('proyecto_id')->nullable()->constrained('proyectos')->restrictOnDelete();
            $table->foreignId('area_id')->constrained('areas')->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->unique()->constrained('users')->restrictOnDelete();
            $table->string('dni', 12);
            $table->string('nombre_completo', 200);
            $table->string('profesion', 150)->nullable();
            $table->date('fecha_ingreso');
            $table->date('fecha_salida')->nullable();
            $table->boolean('activo')->default(true);
            $table->string('email', 150)->nullable();
            $table->string('password')->nullable();
            $table->rememberToken();
            $table->timestamps();

            $table->index(['empresa_id', 'proyecto_id']);
            $table->index('dni');
        });

        // Un mismo DNI no puede estar dos veces ACTIVO en el mismo lugar.
        DB::statement('CREATE UNIQUE INDEX empleados_activo_corporativo_dni ON empleados (empresa_id, dni) WHERE proyecto_id IS NULL AND activo');
        DB::statement('CREATE UNIQUE INDEX empleados_activo_proyecto_dni ON empleados (proyecto_id, dni) WHERE proyecto_id IS NOT NULL AND activo');
    }

    public function down(): void
    {
        Schema::dropIfExists('empleados');

        // Vuelve la tabla de ejemplo de la plantilla.
        Schema::create('empleados', function (Blueprint $table) {
            $table->id();
            $table->string('dni', 15)->unique();
            $table->string('nombre_completo');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('cargo')->nullable();
            $table->boolean('activo')->default(true);
            $table->rememberToken();
            $table->timestamps();
        });
    }
};
