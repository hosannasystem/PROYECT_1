<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Monedas de cada empresa (PEN, USD...). Código de 3 letras (estándar
 * internacional) y nombre en MAYÚSCULAS, únicos dentro de la empresa. El
 * símbolo (S/, $) puede repetirse: varias monedas usan «$».
 * No se borran: se desactivan, para no dañar los registros que las usen
 * (más adelante, Contabilidad y Logística).
 * Las empresas que ya existen reciben PEN y USD.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('monedas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->char('codigo', 3);
            $table->string('nombre', 100);
            $table->string('simbolo', 5);
            $table->boolean('activo')->default(true);
            $table->timestamps();

            $table->unique(['empresa_id', 'codigo']);
            $table->unique(['empresa_id', 'nombre']);
        });

        // Aunque falle el programa: reglas fijas en la base de datos.
        DB::statement("ALTER TABLE monedas ADD CONSTRAINT monedas_codigo_valido CHECK (codigo ~ '^[A-Z]{3}$')");
        DB::statement("ALTER TABLE monedas ADD CONSTRAINT monedas_nombre_mayusculas
            CHECK (nombre = UPPER(nombre) AND nombre = BTRIM(nombre) AND nombre <> '')");
        DB::statement("ALTER TABLE monedas ADD CONSTRAINT monedas_simbolo_valido
            CHECK (simbolo = BTRIM(simbolo) AND simbolo <> '')");

        $ahora = now();
        foreach (DB::table('empresas')->pluck('id') as $empresaId) {
            foreach ([['PEN', 'SOL PERUANO', 'S/'], ['USD', 'DÓLAR ESTADOUNIDENSE', '$']] as [$codigo, $nombre, $simbolo]) {
                DB::table('monedas')->insert([
                    'empresa_id' => $empresaId, 'codigo' => $codigo, 'nombre' => $nombre, 'simbolo' => $simbolo,
                    'activo' => true, 'created_at' => $ahora, 'updated_at' => $ahora,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('monedas');
    }
};
