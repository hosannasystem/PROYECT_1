<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tipos de comprobante de cada empresa (FACTURA, BOLETA, RECIBO POR
 * HONORARIOS, OTROS). El nombre se guarda en MAYÚSCULAS y no se repite
 * dentro de la empresa. No se borran: se desactivan, para no dañar los
 * registros que los usen (más adelante, Contabilidad y Logística).
 * Las empresas que ya existen reciben los cuatro iniciales.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tipos_comprobante', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->string('nombre', 100);
            $table->boolean('activo')->default(true);
            $table->timestamps();

            $table->unique(['empresa_id', 'nombre']);
        });

        // Aunque falle el programa: siempre en mayúsculas y sin espacios.
        DB::statement("ALTER TABLE tipos_comprobante ADD CONSTRAINT tipos_comprobante_nombre_mayusculas
            CHECK (nombre = UPPER(nombre) AND nombre = BTRIM(nombre) AND nombre <> '')");

        $ahora = now();
        foreach (DB::table('empresas')->pluck('id') as $empresaId) {
            foreach (['FACTURA', 'BOLETA', 'RECIBO POR HONORARIOS', 'OTROS'] as $nombre) {
                DB::table('tipos_comprobante')->insert([
                    'empresa_id' => $empresaId, 'nombre' => $nombre,
                    'activo' => true, 'created_at' => $ahora, 'updated_at' => $ahora,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tipos_comprobante');
    }
};
