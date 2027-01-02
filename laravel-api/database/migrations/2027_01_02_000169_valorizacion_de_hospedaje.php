<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** La valorización del hospedaje (por obra, hotel y periodo), quién la elabora y aprueba, y qué habitación no estuvo conforme. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hospedaje_flujos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $t->foreignId('proyecto_id')->unique()->constrained('proyectos')->restrictOnDelete();
            $t->char('valorizacion', 1);
            $t->string('actualizado_nombre', 200);
            $t->timestamps();
        });
        DB::statement("ALTER TABLE hospedaje_flujos ADD CONSTRAINT hospedaje_flujos_ok CHECK (valorizacion IN ('A', 'B'))");

        Schema::create('valorizaciones_hospedaje', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $t->foreignId('proyecto_id')->constrained('proyectos')->restrictOnDelete();
            $t->foreignId('proveedor_id')->constrained('proveedores')->restrictOnDelete();
            $t->foreignId('moneda_id')->constrained('monedas')->restrictOnDelete();
            $t->unsignedInteger('numero');
            $t->date('desde'); // primera noche
            $t->date('hasta'); // última noche, también cuenta
            $t->string('estado', 10);
            $t->char('opcion', 1); // con la que se envió
            $t->jsonb('hoja'); // noches, precios y montos tal como se enviaron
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
        DB::statement("ALTER TABLE valorizaciones_hospedaje ADD CONSTRAINT valorizaciones_hospedaje_ok CHECK (numero > 0 AND hasta >= desde AND total > 0 AND opcion IN ('A', 'B') AND estado IN ('enviada', 'devuelta', 'aprobada', 'observada', 'anulada')
            AND (estado NOT IN ('devuelta', 'observada', 'anulada') OR motivo IS NOT NULL) AND (estado NOT IN ('aprobada', 'observada') OR num_nonnulls(aprobada_nombre, aprobada_en) = 2) AND (proveedor_aprobo_en IS NULL OR estado IN ('aprobada', 'anulada')))");
        // Una sin terminar por obra y hotel.
        DB::statement("CREATE UNIQUE INDEX valorizaciones_hospedaje_una_abierta ON valorizaciones_hospedaje (proyecto_id, proveedor_id) WHERE estado IN ('enviada', 'devuelta', 'observada')");

        Schema::table('pedido_hospedaje_noches', function (Blueprint $t) {
            $t->jsonb('no_conformes')->nullable(); // los números de las habitaciones que no estuvieron conformes
            // La noche que ya está en una valorización vigente no entra en otra ni cambia su conformidad.
            $t->foreignId('valorizacion_hospedaje_id')->nullable()->index()->constrained('valorizaciones_hospedaje')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE pedido_hospedaje_noches ADD CONSTRAINT pedido_hospedaje_noches_no_conformes_ok CHECK (no_conformes IS NULL OR (jsonb_typeof(no_conformes) = 'array' AND jsonb_array_length(no_conformes) BETWEEN 1 AND cantidad - conforme))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE pedido_hospedaje_noches DROP CONSTRAINT IF EXISTS pedido_hospedaje_noches_no_conformes_ok');
        Schema::table('pedido_hospedaje_noches', function (Blueprint $t) {
            $t->dropConstrainedForeignId('valorizacion_hospedaje_id');
            $t->dropColumn('no_conformes');
        });
        Schema::dropIfExists('valorizaciones_hospedaje');
        Schema::dropIfExists('hospedaje_flujos');
    }
};
