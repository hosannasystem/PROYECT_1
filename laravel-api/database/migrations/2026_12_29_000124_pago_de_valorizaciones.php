<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Cuánto se paga de cada valorización: adelantos, deductivos, reajustes y retención. Todo sin IGV. */
return new class extends Migration
{
    private const ESCRITOS = ['descuento_directo', 'descuento_materiales'];

    private const FIJOS = ['amortizacion_directo', 'amortizacion_materiales'];

    public function up(): void
    {
        // Lo que dice el contrato de cada obra. Sin fila: retención de siempre y sin adelantos.
        Schema::create('contratos_pago', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->foreignId('proyecto_id')->unique()->constrained('proyectos')->restrictOnDelete();
            $table->decimal('retencion', 5, 2);
            $table->decimal('adelanto_directo', 16, 2)->default(0);
            $table->decimal('adelanto_materiales', 16, 2)->default(0);
            $table->foreignId('actualizado_por')->nullable()->constrained('empleados')->nullOnDelete();
            $table->string('actualizado_nombre', 200);
            $table->timestamps();
        });
        DB::statement('ALTER TABLE contratos_pago ADD CONSTRAINT contratos_pago_valores CHECK (retencion BETWEEN 0 AND 100 AND adelanto_directo >= 0 AND adelanto_materiales >= 0)');
        Schema::table('valorizaciones', function (Blueprint $table) {
            foreach (self::ESCRITOS as $c) {
                $table->decimal($c, 16, 2)->nullable(); // null = el que propone el sistema
            }
            $table->decimal('deductivos', 16, 2)->default(0);
            $table->string('deductivos_motivo', 500)->nullable();
            $table->decimal('reajustes', 16, 2)->default(0);
            $table->string('reajustes_motivo', 500)->nullable();
            foreach (self::FIJOS as $c) {
                $table->decimal($c, 16, 2)->nullable(); // null = todavía no está cerrada
            }
            $table->decimal('retencion_porcentaje', 5, 2)->nullable();
        });
        DB::statement('ALTER TABLE valorizaciones ADD CONSTRAINT valorizaciones_pago CHECK (deductivos >= 0 AND COALESCE(descuento_directo, 0) >= 0 AND COALESCE(descuento_materiales, 0) >= 0)');
    }

    public function down(): void
    {
        if (DB::table('contratos_pago')->exists() || DB::table('valorizaciones')->where(fn ($q) => $q->whereNotNull('retencion_porcentaje')->orWhere('deductivos', '>', 0)->orWhere('reajustes', '<>', 0)
            ->orWhereNotNull('descuento_directo')->orWhereNotNull('descuento_materiales'))->exists()) {
            throw new RuntimeException('Ya hay datos de pago de valorizaciones: al deshacer se perderían.');
        }
        DB::statement('ALTER TABLE valorizaciones DROP CONSTRAINT IF EXISTS valorizaciones_pago');
        Schema::table('valorizaciones', fn (Blueprint $table) => $table->dropColumn([...self::ESCRITOS, ...self::FIJOS, 'deductivos', 'deductivos_motivo', 'reajustes', 'reajustes_motivo', 'retencion_porcentaje']));
        Schema::dropIfExists('contratos_pago');
    }
};
