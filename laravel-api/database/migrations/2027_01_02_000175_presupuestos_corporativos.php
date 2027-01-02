<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Presupuestos corporativos: los pequeños de la oficina central (adecuar una
 * oficina…), con grupos y partidas. No son de ninguna obra.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('presupuestos_corporativos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas');
            $table->string('codigo', 20);
            $table->string('nombre', 200);
            $table->string('estado', 15)->default('borrador');
            $table->decimal('total', 14, 2)->default(0);
            $table->integer('version')->default(1); // sube en cada cambio: evita que dos se pisen
            $table->foreignId('empleado_id')->nullable()->constrained('empleados'); // lo creó el administrador corporativo
            $table->foreignId('user_id')->nullable()->constrained('users'); // lo creó el gerente
            $table->string('creado_nombre', 200);
            $table->string('creado_cargo', 100);
            $table->string('observacion', 300)->nullable(); // por qué volvió a borrador
            $table->string('aprobado_nombre', 200)->nullable();
            $table->string('aprobado_cargo', 100)->nullable();
            $table->timestamp('aprobado_en')->nullable();
            $table->jsonb('historial')->default('[]');
            $table->timestamps();
            $table->unique(['empresa_id', 'codigo']);
        });
        DB::statement("ALTER TABLE presupuestos_corporativos
            ADD CONSTRAINT presupuestos_corporativos_estado_ok CHECK (estado IN ('borrador', 'por_aprobar', 'aprobado')),
            ADD CONSTRAINT presupuestos_corporativos_autor_ok CHECK (num_nonnulls(empleado_id, user_id) = 1),
            ADD CONSTRAINT presupuestos_corporativos_aprobado_ok CHECK ((estado = 'aprobado') = (aprobado_en IS NOT NULL) AND (aprobado_en IS NULL) = (aprobado_nombre IS NULL)),
            ADD CONSTRAINT presupuestos_corporativos_valores_ok CHECK (total >= 0 AND codigo ~ '^[A-Z0-9][A-Z0-9-]*$' AND nombre = btrim(nombre) AND nombre <> '')");

        // Un grupo (sin grupo_id: 1, 2…) o una partida de un grupo (1.1, 1.2…).
        Schema::create('presupuesto_corporativo_partidas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('presupuesto_corporativo_id')->constrained('presupuestos_corporativos')->cascadeOnDelete();
            $table->foreignId('grupo_id')->nullable()->index()->constrained('presupuesto_corporativo_partidas')->cascadeOnDelete();
            $table->smallInteger('orden');
            $table->string('nombre', 200);
            $table->foreignId('unidad_medida_id')->nullable()->constrained('unidades_medida');
            $table->decimal('cantidad', 12, 3)->nullable(); // en borrador puede faltar
            $table->decimal('precio', 12, 2)->nullable(); // con IGV
            $table->decimal('total', 14, 2)->default(0);
            $table->timestamps();
            $table->index(['presupuesto_corporativo_id', 'grupo_id', 'orden']);
        });
        DB::statement("ALTER TABLE presupuesto_corporativo_partidas
            ADD CONSTRAINT presupuesto_corporativo_partidas_ok CHECK (nombre <> '' AND total >= 0 AND (cantidad IS NULL OR cantidad > 0) AND (precio IS NULL OR precio > 0)
                AND (grupo_id IS NOT NULL OR (unidad_medida_id IS NULL AND cantidad IS NULL AND precio IS NULL)))");
    }

    public function down(): void
    {
        Schema::dropIfExists('presupuesto_corporativo_partidas');
        Schema::dropIfExists('presupuestos_corporativos');
    }
};
