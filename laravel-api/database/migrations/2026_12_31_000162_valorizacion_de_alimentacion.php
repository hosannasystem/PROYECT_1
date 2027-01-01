<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Precio de cada plato por obra y proveedor, y la valorización mensual de la alimentación. */
return new class extends Migration
{
    public function up(): void
    {
        // Quién elabora y quién aprueba la valorización (A o B); cada opción se elige por separado.
        Schema::table('alimentacion_flujos', function (Blueprint $t) {
            $t->char('rol', 1)->nullable()->change();
            $t->char('valorizacion', 1)->nullable();
        });
        DB::statement("ALTER TABLE alimentacion_flujos ADD CONSTRAINT alimentacion_flujos_valorizacion_ok CHECK ((valorizacion IS NULL OR valorizacion IN ('A', 'B')) AND num_nonnulls(rol, valorizacion) >= 1)");

        Schema::create('precios_alimentacion', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $t->foreignId('proyecto_id')->constrained('proyectos')->restrictOnDelete();
            $t->foreignId('proveedor_id')->constrained('proveedores')->restrictOnDelete();
            $t->date('desde'); // vale desde este día hasta que empiece otro
            $t->decimal('desayuno', 8, 2)->nullable();
            $t->decimal('almuerzo', 8, 2)->nullable();
            $t->decimal('cena', 8, 2)->nullable();
            $t->boolean('incluye_igv');
            $t->decimal('igv_pct', 5, 2);
            $t->string('actualizado_nombre', 200);
            $t->timestamps();
            $t->unique(['proyecto_id', 'proveedor_id', 'desde']);
        });
        DB::statement('ALTER TABLE precios_alimentacion ADD CONSTRAINT precios_alimentacion_ok CHECK (num_nonnulls(desayuno, almuerzo, cena) >= 1 AND COALESCE(desayuno, 1) > 0 AND COALESCE(almuerzo, 1) > 0 AND COALESCE(cena, 1) > 0 AND igv_pct BETWEEN 0 AND 100)');

        Schema::create('valorizaciones_alimentacion', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $t->foreignId('proyecto_id')->constrained('proyectos')->restrictOnDelete();
            $t->foreignId('proveedor_id')->constrained('proveedores')->restrictOnDelete();
            $t->unsignedInteger('numero');
            $t->date('mes'); // el día 1
            $t->date('desde');
            $t->date('hasta');
            $t->string('estado', 10);
            $t->char('opcion', 1); // con la que se envió
            $t->jsonb('hoja'); // platos, precios y montos tal como se enviaron
            $t->decimal('total', 14, 2);
            $t->unsignedInteger('version')->default(1);
            $t->string('elaborado_nombre', 200);
            $t->timestamp('enviada_en');
            $t->string('aprobada_nombre', 200)->nullable();
            $t->timestamp('aprobada_en')->nullable();
            $t->timestamp('proveedor_aprobo_en')->nullable();
            $t->string('motivo', 300)->nullable(); // por qué se devolvió, observó o anuló
            $t->jsonb('historia');
            $t->timestamps();
            $t->unique(['proyecto_id', 'proveedor_id', 'numero']);
            $t->index(['empresa_id', 'estado']);
        });
        DB::statement("ALTER TABLE valorizaciones_alimentacion ADD CONSTRAINT valorizaciones_alimentacion_ok CHECK (numero > 0 AND hasta >= desde AND total > 0 AND opcion IN ('A', 'B') AND estado IN ('enviada', 'devuelta', 'aprobada', 'observada', 'anulada')
            AND (estado NOT IN ('devuelta', 'observada', 'anulada') OR motivo IS NOT NULL) AND (estado NOT IN ('aprobada', 'observada') OR num_nonnulls(aprobada_nombre, aprobada_en) = 2) AND (proveedor_aprobo_en IS NULL OR estado IN ('aprobada', 'anulada')))");
        // Una sin terminar por obra y proveedor.
        DB::statement("CREATE UNIQUE INDEX valorizaciones_alimentacion_una_abierta ON valorizaciones_alimentacion (proyecto_id, proveedor_id) WHERE estado IN ('enviada', 'devuelta', 'observada')");

        // La comida que ya está en una valorización vigente no entra en otra ni cambia su conformidad.
        Schema::table('pedido_alimentacion_dias', fn (Blueprint $t) => $t->foreignId('valorizacion_alimentacion_id')->nullable()->index()->constrained('valorizaciones_alimentacion')->restrictOnDelete());
        DB::statement('ALTER TABLE pedido_alimentacion_dias ADD CONSTRAINT pedido_alimentacion_dias_valorizada_ok CHECK (valorizacion_alimentacion_id IS NULL OR conforme IS NOT NULL)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE pedido_alimentacion_dias DROP CONSTRAINT IF EXISTS pedido_alimentacion_dias_valorizada_ok');
        Schema::table('pedido_alimentacion_dias', fn (Blueprint $t) => $t->dropConstrainedForeignId('valorizacion_alimentacion_id'));
        Schema::dropIfExists('valorizaciones_alimentacion');
        Schema::dropIfExists('precios_alimentacion');
        DB::statement('ALTER TABLE alimentacion_flujos DROP CONSTRAINT IF EXISTS alimentacion_flujos_valorizacion_ok');
        DB::table('alimentacion_flujos')->whereNull('rol')->delete();
        Schema::table('alimentacion_flujos', function (Blueprint $t) {
            $t->dropColumn('valorizacion');
            $t->char('rol', 1)->nullable(false)->change();
        });
    }
};
