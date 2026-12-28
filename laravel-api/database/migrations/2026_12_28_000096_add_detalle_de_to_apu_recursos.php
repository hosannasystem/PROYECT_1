<?php

use App\Models\ApuComplemento;
use App\Services\ApusExcel;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * De qué material del mismo APU es cada «solo detalle» (clave insumo|unidad).
 * El material que tiene detalle ya no se pide: se piden sus detalles. Los que
 * ya estaban se unen al único material que empieza con la misma palabra.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('apu_recursos', fn (Blueprint $table) => $table->string('detalle_de', 330)->nullable());
        DB::statement('ALTER TABLE apu_recursos ADD CONSTRAINT apu_recursos_detalle_de_valido CHECK (detalle_de IS NULL OR detalle)');

        $palabra = fn (object $r) => explode(' ', ApusExcel::comparable($r->descripcion))[0];
        foreach (DB::table('apu_recursos')->where('detalle', true)->get() as $d) {
            $suyos = DB::table('apu_recursos')->where('apu_id', $d->apu_id)->where('tipo', 'material')->where('detalle', false)->where('unidad', 'not like', '\%%')->get()
                ->filter(fn (object $r) => $palabra($r) === $palabra($d));
            if ($suyos->count() === 1) {
                DB::table('apu_recursos')->where('id', $d->id)->update(['detalle_de' => ApuComplemento::clave($suyos->first()->descripcion, $suyos->first()->unidad)]);
            }
        }
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE apu_recursos DROP CONSTRAINT apu_recursos_detalle_de_valido');
        Schema::table('apu_recursos', fn (Blueprint $table) => $table->dropColumn('detalle_de'));
    }
};
