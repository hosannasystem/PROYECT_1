<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Módulo de Equipos, fase 8: hoja de parada de equipo y sus soluciones.
 *
 * - equipo_paradas: número correlativo por proyecto. Se abre cuando el equipo
 *   se para (inicio); mientras no tenga fin, el equipo está PARADO, y solo
 *   puede tener una así. Se aprueba igual que el parte diario (mismas columnas).
 *   «dia» es el día del turno en que se paró (de noche, el día en que empezó).
 * - equipo_parada_items: qué tiene el equipo, cómo sale y cómo vuelve (texto
 *   libre), y la solución que anota el área de equipos.
 * - equipo_parada_accesorios: copia de los accesorios del equipo y cuáles salen.
 * - equipo_parada_aprobaciones: quién la aprobó o la devolvió.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('equipo_paradas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->foreignId('proyecto_id')->constrained('proyectos')->restrictOnDelete();
            $table->unsignedInteger('numero');
            $table->foreignId('equipo_id')->constrained('equipos')->restrictOnDelete();
            $table->foreignId('equipo_asignacion_id')->constrained('equipo_asignaciones')->restrictOnDelete();
            $table->string('tipo', 10); // pesado | liviano
            $table->string('equipo_nombre', 200);
            $table->string('equipo_codigo', 60);
            $table->string('operador', 200);
            $table->date('fecha'); // día en que se registró
            $table->date('dia');
            $table->timestamp('inicio');
            $table->timestamp('fin')->nullable();
            foreach (['mecanica', 'seguridad', 'combustible', 'otro'] as $motivo) {
                $table->boolean("motivo_$motivo")->default(false);
            }
            $table->string('motivo_detalle', 200)->nullable(); // cuál, si es otro
            $table->string('comentario', 1000)->nullable();
            $table->string('realizado_nombre', 200)->nullable();
            $table->string('realizado_cargo', 200)->nullable();
            $table->timestamp('realizado_en')->nullable();
            $table->string('digitado_nombre', 200)->nullable();
            $table->timestamp('digitado_en')->nullable();
            $table->string('aceptado_nombre', 200)->nullable();
            $table->boolean('observado')->default(false);
            $table->char('opcion', 1)->nullable();
            $table->unsignedSmallInteger('paso')->default(0);
            $table->timestamp('aprobado_en')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
            $table->unique(['proyecto_id', 'numero']);
            $table->index(['proyecto_id', 'fecha']);
            $table->index(['equipo_id', 'inicio']);
            $table->index(['equipo_asignacion_id', 'dia']);
        });
        DB::statement("ALTER TABLE equipo_paradas ADD CONSTRAINT equipo_paradas_ok CHECK (
            tipo IN ('pesado', 'liviano') AND numero > 0 AND (fin IS NULL OR fin > inicio)
            AND (motivo_mecanica OR motivo_seguridad OR motivo_combustible OR motivo_otro) AND motivo_otro = (motivo_detalle IS NOT NULL)
            AND (realizado_en IS NULL) = (realizado_nombre IS NULL)
            AND ((realizado_en IS NULL AND digitado_en IS NULL) OR fin IS NOT NULL)
            AND (digitado_en IS NULL OR digitado_nombre IS NOT NULL)
            AND (paso > 0) = (opcion IS NOT NULL) AND (paso = 0 OR realizado_en IS NOT NULL)
            AND (aprobado_en IS NULL OR paso > 0) AND NOT (observado AND realizado_en IS NOT NULL))");
        DB::statement('CREATE UNIQUE INDEX equipo_paradas_una_abierta ON equipo_paradas (equipo_id) WHERE fin IS NULL');
        DB::statement('CREATE INDEX equipo_paradas_por_aprobar ON equipo_paradas (proyecto_id) WHERE realizado_en IS NOT NULL AND aprobado_en IS NULL');

        Schema::create('equipo_parada_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('equipo_parada_id')->constrained('equipo_paradas')->cascadeOnDelete();
            $table->unsignedSmallInteger('orden');
            $table->string('descripcion', 200);
            $table->string('salida', 120)->nullable();
            $table->string('entrada', 120)->nullable();
            $table->string('solucion', 500)->nullable();
            $table->string('solucion_nombre', 200)->nullable();
            $table->timestamp('solucion_en')->nullable();
            $table->timestamps();
            $table->index(['equipo_parada_id', 'orden']);
        });
        DB::statement('ALTER TABLE equipo_parada_items ADD CONSTRAINT equipo_parada_items_ok CHECK ((solucion IS NULL) = (solucion_nombre IS NULL) AND (solucion IS NULL) = (solucion_en IS NULL))');

        Schema::create('equipo_parada_accesorios', function (Blueprint $table) {
            $table->id();
            $table->foreignId('equipo_parada_id')->constrained('equipo_paradas')->cascadeOnDelete();
            $table->unsignedSmallInteger('orden');
            $table->string('descripcion', 120);
            $table->unsignedSmallInteger('cantidad');
            $table->boolean('sale')->default(false);
            $table->timestamps();
            $table->index(['equipo_parada_id', 'orden']);
        });

        Schema::create('equipo_parada_aprobaciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('equipo_parada_id')->constrained('equipo_paradas')->cascadeOnDelete();
            $table->string('rol', 12);
            $table->string('decision', 10);
            $table->string('nombre', 200);
            $table->foreignId('cuenta_empleado_id')->nullable()->constrained('cuentas_empleado')->nullOnDelete();
            $table->string('motivo', 500)->nullable();
            $table->boolean('anulada')->default(false);
            $table->timestamps();
            $table->index(['equipo_parada_id', 'id']);
        });
        DB::statement("ALTER TABLE equipo_parada_aprobaciones ADD CONSTRAINT equipo_parada_aprobaciones_ok CHECK (
            rol IN ('produccion', 'residente', 'controlador') AND decision IN ('aprobado', 'observado')
            AND (decision = 'observado') = (motivo IS NOT NULL))");
        DB::statement("CREATE UNIQUE INDEX equipo_parada_aprobaciones_una ON equipo_parada_aprobaciones (equipo_parada_id, rol) WHERE decision = 'aprobado' AND NOT anulada");
    }

    public function down(): void
    {
        foreach (['equipo_parada_aprobaciones', 'equipo_parada_accesorios', 'equipo_parada_items', 'equipo_paradas'] as $tabla) {
            Schema::dropIfExists($tabla);
        }
    }
};
