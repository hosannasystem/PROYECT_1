<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Lo que se cobra en cada valorización: al cerrarla quedan fijos sus precios y montos. */
return new class extends Migration
{
    private const MONTOS = ['costo_directo', 'gastos_generales', 'utilidad', 'igv'];

    public function up(): void
    {
        Schema::table('valorizaciones', function (Blueprint $table) {
            $table->decimal('otros_costos', 16, 2)->default(0); // lo escribe Control de proyecto
            foreach (self::MONTOS as $c) {
                $table->decimal($c, 16, 2)->nullable(); // null = todavía no está cerrada
            }
        });
        DB::statement('ALTER TABLE valorizaciones ADD CONSTRAINT valorizaciones_otros CHECK (otros_costos >= 0)');
        Schema::table('valorizacion_metrados', function (Blueprint $table) {
            $table->decimal('precio', 16, 4)->nullable();
            $table->decimal('monto', 16, 2)->nullable();
        });
    }

    public function down(): void
    {
        if (DB::table('valorizaciones')->where('otros_costos', '>', 0)->orWhereNotNull('costo_directo')->exists()) {
            throw new RuntimeException('Ya hay montos de valorizaciones: al deshacer se perderían.');
        }
        Schema::table('valorizacion_metrados', fn (Blueprint $table) => $table->dropColumn(['precio', 'monto']));
        DB::statement('ALTER TABLE valorizaciones DROP CONSTRAINT IF EXISTS valorizaciones_otros');
        Schema::table('valorizaciones', fn (Blueprint $table) => $table->dropColumn(['otros_costos', ...self::MONTOS]));
    }
};
