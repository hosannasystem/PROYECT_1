<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Módulo de Equipos, fase 7: ayuda del controlador y aprobación del parte.
 *
 * El parte pasa por: sin terminar → (por aceptar, si lo llenó el controlador)
 * → por aprobar → aprobado. Quien aprueba puede devolverlo al operador con un
 * motivo (observado): se corrige y las aprobaciones empiezan de nuevo.
 *
 * - digitado_*: el controlador que lo llenó; digitado_en = lo dejó completo.
 * - opcion y paso: opción A, B o C con que se aprueba (se fija con la primera
 *   aprobación) y cuántos ya aprobaron.
 * - version: sube con cada cambio; nadie guarda ni aprueba algo que no vio.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('equipo_partes', function (Blueprint $table) {
            $table->string('digitado_nombre', 200)->nullable();
            $table->timestamp('digitado_en')->nullable();
            $table->string('aceptado_nombre', 200)->nullable(); // jefe de equipos que aceptó por el operador
            $table->boolean('observado')->default(false);
            $table->char('opcion', 1)->nullable();
            $table->unsignedSmallInteger('paso')->default(0);
            $table->timestamp('aprobado_en')->nullable();
            $table->unsignedInteger('version')->default(1);
        });
        DB::statement('ALTER TABLE equipo_partes ADD CONSTRAINT equipo_partes_aprobacion_ok CHECK (
            (digitado_en IS NULL OR digitado_nombre IS NOT NULL)
            AND (paso > 0) = (opcion IS NOT NULL) AND (paso = 0 OR realizado_en IS NOT NULL)
            AND (aprobado_en IS NULL OR paso > 0) AND NOT (observado AND realizado_en IS NOT NULL))');
        DB::statement('CREATE INDEX equipo_partes_por_aprobar ON equipo_partes (proyecto_id) WHERE realizado_en IS NOT NULL AND aprobado_en IS NULL');

        Schema::create('equipo_parte_aprobaciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('equipo_parte_id')->constrained('equipo_partes')->cascadeOnDelete();
            $table->string('rol', 12); // produccion | residente | controlador
            $table->string('decision', 10); // aprobado | observado
            $table->string('nombre', 200);
            $table->foreignId('cuenta_empleado_id')->nullable()->constrained('cuentas_empleado')->nullOnDelete();
            $table->string('motivo', 500)->nullable();
            $table->boolean('anulada')->default(false); // aprobó y luego otro lo devolvió
            $table->timestamps();
            $table->index(['equipo_parte_id', 'id']);
        });
        DB::statement("ALTER TABLE equipo_parte_aprobaciones ADD CONSTRAINT equipo_parte_aprobaciones_ok CHECK (
            rol IN ('produccion', 'residente', 'controlador') AND decision IN ('aprobado', 'observado')
            AND (decision = 'observado') = (motivo IS NOT NULL))");
        DB::statement("CREATE UNIQUE INDEX equipo_parte_aprobaciones_una ON equipo_parte_aprobaciones (equipo_parte_id, rol) WHERE decision = 'aprobado' AND NOT anulada");
    }

    public function down(): void
    {
        Schema::dropIfExists('equipo_parte_aprobaciones');
        DB::statement('DROP INDEX IF EXISTS equipo_partes_por_aprobar');
        DB::statement('ALTER TABLE equipo_partes DROP CONSTRAINT IF EXISTS equipo_partes_aprobacion_ok');
        Schema::table('equipo_partes', fn (Blueprint $table) => $table->dropColumn(['digitado_nombre', 'digitado_en', 'aceptado_nombre', 'observado', 'opcion', 'paso', 'aprobado_en', 'version']));
    }
};
