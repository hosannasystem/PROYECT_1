<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cuentas con las que los empleados entran al sistema (correo + clave).
 * Una cuenta por persona: si alguien trabaja en dos lugares (ej. un
 * proyecto y su adicional) tiene dos registros de empleado con el mismo
 * correo, unidos a la MISMA cuenta.
 * El correo no se repite en todo el sistema (con él se identifica al
 * entrar, sin elegir empresa).
 * La clave ya no vive en `empleados` (esas columnas de la plantilla nunca
 * se usaron).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cuentas_empleado', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->string('email', 150)->unique();
            $table->string('password');
            $table->boolean('debe_cambiar_password')->default(true);
            $table->rememberToken();
            $table->timestamps();
        });

        // Ningún empleado tenía sesión (el ingreso estaba apagado), pero por
        // las dudas no quedan tokens que apunten al modelo viejo.
        DB::table('personal_access_tokens')->where('tokenable_type', 'App\\Models\\Empleado')->delete();

        Schema::table('empleados', function (Blueprint $table) {
            $table->foreignId('cuenta_empleado_id')->nullable()->after('user_id')->constrained('cuentas_empleado')->restrictOnDelete();
            $table->dropColumn(['password', 'remember_token']);
        });
    }

    public function down(): void
    {
        Schema::table('empleados', function (Blueprint $table) {
            $table->dropConstrainedForeignId('cuenta_empleado_id');
            $table->string('password')->nullable();
            $table->rememberToken();
        });

        DB::table('personal_access_tokens')->where('tokenable_type', 'App\\Models\\CuentaEmpleado')->delete();
        Schema::dropIfExists('cuentas_empleado');
    }
};
