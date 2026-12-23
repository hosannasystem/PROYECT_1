<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Almacén de proyecto, «KARDEX DE EPP», fase 1. Lo digita el almacenero; no
 * depende de los vales de salida.
 *
 * - epp_kardex: UNO por empresa y DNI (trabajador de obra o staff), aunque
 *   la persona cambie de obra o de lista.
 * - epp_folios: las hojas; el número lo escribe el almacenero, sin repetir
 *   en el mismo kardex. «version» sube al guardar: evita pisar lo de otro.
 * - epp_items: los EPP del folio, agregados uno por uno.
 * - epp_entregas: hasta 6 por EPP: fecha, condición (FIRMADO) y N.º de vale
 *   escrito a mano (opcional).
 * - epp_cambios: qué se corrigió o borró, quién y cuándo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('epp_kardex', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas');
            $table->string('dni', 12);
            $table->string('nombre_completo', 200);
            $table->timestamps();
            $table->unique(['empresa_id', 'dni']);
        });

        Schema::create('epp_folios', function (Blueprint $table) {
            $table->id();
            $table->foreignId('epp_kardex_id')->constrained('epp_kardex')->cascadeOnDelete();
            $table->foreignId('proyecto_id')->constrained('proyectos');
            $table->unsignedInteger('numero');
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('creado_por')->nullable()->constrained('empleados')->nullOnDelete();
            $table->string('creado_nombre', 200)->nullable();
            $table->string('actualizado_nombre', 200)->nullable();
            $table->timestamps();
            $table->unique(['epp_kardex_id', 'numero']);
        });
        DB::statement('ALTER TABLE epp_folios ADD CONSTRAINT epp_folios_numero_ok CHECK (numero BETWEEN 1 AND 999999)');

        Schema::create('epp_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('epp_folio_id')->constrained('epp_folios')->cascadeOnDelete();
            $table->unsignedSmallInteger('orden');
            $table->string('descripcion', 100);
            $table->timestamps();
        });
        DB::statement("ALTER TABLE epp_items ADD CONSTRAINT epp_items_ok CHECK (btrim(descripcion) <> '' AND descripcion = upper(descripcion))");
        // Diferida: se pueden intercambiar dos descripciones en un mismo guardado.
        DB::statement('ALTER TABLE epp_items ADD CONSTRAINT epp_items_descripcion_unica UNIQUE (epp_folio_id, descripcion) DEFERRABLE INITIALLY DEFERRED');

        Schema::create('epp_entregas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('epp_item_id')->constrained('epp_items')->cascadeOnDelete();
            $table->unsignedSmallInteger('numero');
            $table->date('fecha');
            $table->string('condicion', 10)->default('FIRMADO');
            $table->string('vale', 20)->nullable();
            $table->foreignId('proyecto_id')->constrained('proyectos');
            $table->foreignId('registrado_por')->nullable()->constrained('empleados')->nullOnDelete();
            $table->string('registrado_nombre', 200)->nullable();
            $table->timestamps();
            $table->unique(['epp_item_id', 'numero']);
        });
        DB::statement("ALTER TABLE epp_entregas ADD CONSTRAINT epp_entregas_ok CHECK (numero BETWEEN 1 AND 6 AND condicion = 'FIRMADO')");

        Schema::create('epp_cambios', function (Blueprint $table) {
            $table->id();
            $table->foreignId('epp_kardex_id')->constrained('epp_kardex')->cascadeOnDelete();
            $table->unsignedInteger('folio');
            $table->string('descripcion', 100)->nullable();
            $table->unsignedSmallInteger('entrega')->nullable();
            $table->string('accion', 20);
            $table->text('antes')->nullable();
            $table->text('despues')->nullable();
            $table->foreignId('empleado_id')->nullable()->constrained('empleados')->nullOnDelete();
            $table->string('nombre', 200)->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index(['epp_kardex_id', 'created_at']);
        });
        DB::statement("ALTER TABLE epp_cambios ADD CONSTRAINT epp_cambios_accion_ok CHECK (accion IN ('folio','folio_borrado','item','item_borrado','entrega','entrega_borrada'))");
    }

    public function down(): void
    {
        foreach (['epp_cambios', 'epp_entregas', 'epp_items', 'epp_folios', 'epp_kardex'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
