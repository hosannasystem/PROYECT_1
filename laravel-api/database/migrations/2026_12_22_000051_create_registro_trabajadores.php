<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * RRHH «Ficha e ingreso del trabajador», fase 5: registro del trabajador con
 * un link y aprobación de Recursos Humanos.
 *
 * - `enlaces_trabajador`: links que crea Recursos Humanos, uno por proyecto
 *   (principal). No vencen: RRHH los desactiva o los elimina.
 * - `cuentas_trabajador`: UNA cuenta por empresa y DNI. Se crea «pendiente»
 *   al registrarse; RRHH la aprueba (entonces el trabajador pasa a la lista
 *   de ese proyecto y se crea su ficha) o la rechaza. Con la cuenta aprobada
 *   el trabajador entrará con su DNI y su clave (fase 6).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('enlaces_trabajador', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->cascadeOnDelete();
            $table->foreignId('proyecto_id')->constrained('proyectos')->cascadeOnDelete();
            $table->string('nombre', 100)->nullable();
            $table->string('token', 64)->unique();
            $table->boolean('activo')->default(true);
            $table->foreignId('cuenta_empleado_id')->nullable()->constrained('cuentas_empleado')->nullOnDelete();
            $table->string('creado_nombre', 200)->nullable();
            $table->timestamps();
            $table->index(['empresa_id', 'proyecto_id']);
        });

        Schema::create('cuentas_trabajador', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->cascadeOnDelete();
            $table->string('numero_documento', 8);
            $table->string('apellido_paterno', 60);
            $table->string('apellido_materno', 60)->nullable();
            $table->string('nombres', 80);
            $table->string('celular', 20)->nullable();
            $table->string('correo', 150)->nullable();
            $table->string('password');
            $table->string('estado', 12)->default('pendiente');
            // El link y el proyecto con que se registró (al aprobar entra a esa lista).
            $table->foreignId('enlace_trabajador_id')->nullable()->constrained('enlaces_trabajador')->nullOnDelete();
            $table->foreignId('proyecto_id')->nullable()->constrained('proyectos')->nullOnDelete();
            $table->timestamp('registrado_en')->nullable();
            $table->foreignId('revisado_por')->nullable()->constrained('empleados')->nullOnDelete();
            $table->string('revisado_nombre', 200)->nullable();
            $table->timestamp('revisado_en')->nullable();
            $table->string('motivo_rechazo', 300)->nullable();
            $table->timestamps();
            $table->unique(['empresa_id', 'numero_documento']);
            $table->index(['empresa_id', 'estado']);
        });

        DB::statement("ALTER TABLE cuentas_trabajador ADD CONSTRAINT cuentas_trabajador_dni_ok CHECK (numero_documento ~ '^[0-9]{8}$')");
        DB::statement("ALTER TABLE cuentas_trabajador ADD CONSTRAINT cuentas_trabajador_estado_ok CHECK (estado IN ('pendiente', 'aprobado', 'rechazado', 'inactivo'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('cuentas_trabajador');
        Schema::dropIfExists('enlaces_trabajador');
    }
};
