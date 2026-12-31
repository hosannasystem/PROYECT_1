<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * «Programar pagos»: días de crédito de cada condición de pago, la revisión
 * del comprobante por el administrador y la programación de su pago (una por
 * comprobante, con su propio número por año).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            Schema::table('condiciones_pago', fn (Blueprint $t) => $t->unsignedSmallInteger('dias')->default(0));
            // «CRÉDITO A 30 DÍAS» → 30; las demás, al contado.
            DB::statement("UPDATE condiciones_pago SET dias = LEAST(substring(nombre from '(\\d{1,3})\\s*D[IÍ]AS?')::int, 365) WHERE nombre ~ '\\d{1,3}\\s*D[IÍ]AS?'");
            DB::statement('ALTER TABLE condiciones_pago ADD CONSTRAINT condiciones_pago_dias CHECK (dias BETWEEN 0 AND 365)');

            Schema::table('comprobantes', function (Blueprint $t) {
                $t->string('revision', 10)->nullable();
                $t->string('revision_motivo', 300)->nullable();
                $t->timestamp('revisado_en')->nullable();
                $t->foreignId('revisado_por')->nullable()->constrained('empleados')->nullOnDelete();
                $t->string('revisado_nombre', 200)->nullable();
            });
            DB::statement("ALTER TABLE comprobantes ADD CONSTRAINT comprobantes_revision CHECK (
                (revision IS NULL AND revision_motivo IS NULL AND revisado_en IS NULL AND revisado_nombre IS NULL)
                OR (revision IN ('aprobada', 'rechazada') AND estado <> 'borrador' AND revisado_en IS NOT NULL AND revisado_nombre IS NOT NULL
                    AND (revision = 'rechazada') = (revision_motivo IS NOT NULL)))");

            Schema::create('programaciones_pago', function (Blueprint $t) {
                $t->id();
                $t->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
                $t->unsignedInteger('correlativo');
                $t->unsignedSmallInteger('anio');
                $t->foreignId('comprobante_id')->unique()->constrained('comprobantes')->restrictOnDelete();
                $t->date('fecha');
                $t->date('vencimiento'); // como era al programarlo
                $t->foreignId('programado_por')->nullable()->constrained('empleados')->nullOnDelete();
                $t->string('programado_nombre', 200);
                $t->timestamps();
                $t->unique(['empresa_id', 'anio', 'correlativo']);
                $t->index(['empresa_id', 'fecha']);
            });
        });
    }

    public function down(): void
    {
        DB::transaction(function () {
            Schema::dropIfExists('programaciones_pago');
            DB::statement('ALTER TABLE comprobantes DROP CONSTRAINT comprobantes_revision');
            Schema::table('comprobantes', function (Blueprint $t) {
                $t->dropConstrainedForeignId('revisado_por');
                $t->dropColumn(['revision', 'revision_motivo', 'revisado_en', 'revisado_nombre']);
            });
            DB::statement('ALTER TABLE condiciones_pago DROP CONSTRAINT condiciones_pago_dias');
            Schema::table('condiciones_pago', fn (Blueprint $t) => $t->dropColumn('dias'));
        });
    }
};
