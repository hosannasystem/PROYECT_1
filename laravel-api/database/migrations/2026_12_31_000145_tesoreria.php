<?php

use App\Models\Area;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tesorería: puede reprogramar un pago (con comentario) y registra lo que
 * pagó: al proveedor y, aparte, su detracción. Las empresas que ya existen
 * reciben el área corporativa «Tesorería».
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            Schema::table('programaciones_pago', function (Blueprint $t) {
                $t->date('reprogramada_para')->nullable();
                $t->string('comentario', 300)->nullable();
                $t->timestamp('reprogramada_en')->nullable();
                $t->foreignId('reprogramada_por')->nullable()->constrained('empleados')->nullOnDelete();
                $t->string('reprogramada_nombre', 200)->nullable();
                $t->timestamp('pagado_en')->nullable(); // cuando ya no falta pagar nada
                $t->index(['empresa_id', 'pagado_en']);
            });
            DB::statement('ALTER TABLE programaciones_pago ADD CONSTRAINT programaciones_pago_reprogramada CHECK (num_nonnulls(reprogramada_para, comentario, reprogramada_en, reprogramada_nombre) IN (0, 4))');

            Schema::create('pagos_proveedor', function (Blueprint $t) {
                $t->id();
                $t->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
                $t->foreignId('comprobante_id')->constrained('comprobantes')->restrictOnDelete();
                $t->string('tipo', 12); // proveedor | detraccion
                $t->date('fecha');
                $t->decimal('monto', 14, 2);
                $t->string('banco', 100);
                $t->string('cuenta', 30)->nullable();
                $t->string('operacion', 40); // n.º de operación o de constancia
                $t->foreignId('registrado_por')->nullable()->constrained('empleados')->nullOnDelete();
                $t->string('registrado_nombre', 200);
                $t->timestamp('anulado_en')->nullable();
                $t->string('anulado_motivo', 300)->nullable();
                $t->string('anulado_nombre', 200)->nullable();
                $t->timestamps();
                $t->index(['empresa_id', 'fecha']);
            });
            DB::statement("ALTER TABLE pagos_proveedor ADD CONSTRAINT pagos_proveedor_ok CHECK (tipo IN ('proveedor', 'detraccion') AND monto >= 0 AND btrim(banco) <> '' AND btrim(operacion) <> '' AND num_nonnulls(anulado_en, anulado_motivo, anulado_nombre) IN (0, 3))");
            DB::statement('CREATE UNIQUE INDEX pagos_proveedor_uno_vigente ON pagos_proveedor (comprobante_id, tipo) WHERE anulado_en IS NULL');

            foreach (DB::table('empresas')->pluck('id') as $empresaId) {
                $area = Area::where('empresa_id', $empresaId)->where('tipo', Area::TIPO_CORPORATIVO)
                    ->whereRaw('lower(nombre) = ?', [mb_strtolower(Area::TESORERIA)])->first();
                if (! $area) {
                    $area = new Area(['nombre' => Area::TESORERIA, 'activo' => true]);
                    $area->empresa_id = $empresaId;
                    $area->tipo = Area::TIPO_CORPORATIVO;
                    $area->del_sistema = false;
                }
                $area->modulos = array_values(array_unique([...($area->modulos ?? []), Area::MODULO_TESORERIA]));
                $area->save();
            }
        });
    }

    /** El área se queda (puede tener empleados); solo pierde el módulo. */
    public function down(): void
    {
        DB::transaction(function () {
            Schema::dropIfExists('pagos_proveedor');
            DB::statement('ALTER TABLE programaciones_pago DROP CONSTRAINT programaciones_pago_reprogramada');
            Schema::table('programaciones_pago', function (Blueprint $t) {
                $t->dropIndex(['empresa_id', 'pagado_en']);
                $t->dropConstrainedForeignId('reprogramada_por');
                $t->dropColumn(['reprogramada_para', 'comentario', 'reprogramada_en', 'reprogramada_nombre', 'pagado_en']);
            });
            foreach (Area::whereJsonContains('modulos', 'tesoreria')->get() as $area) {
                $area->modulos = array_values(array_diff($area->modulos, ['tesoreria']));
                $area->save();
            }
        });
    }
};
