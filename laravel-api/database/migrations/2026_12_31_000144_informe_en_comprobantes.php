<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** El informe que sustenta el comprobante de una persona que prestó un servicio: número y fecha, juntos. */
return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            Schema::table('comprobantes', function (Blueprint $t) {
                $t->string('informe_numero', 30)->nullable();
                $t->date('informe_fecha')->nullable();
            });
            DB::statement("ALTER TABLE comprobantes ADD CONSTRAINT comprobantes_informe_completo CHECK (
                (informe_numero IS NULL) = (informe_fecha IS NULL)
                AND (informe_numero IS NULL OR (informe_numero = upper(informe_numero) AND informe_numero = btrim(informe_numero) AND informe_numero <> '')))");
        });
    }

    public function down(): void
    {
        DB::transaction(function () {
            DB::statement('ALTER TABLE comprobantes DROP CONSTRAINT comprobantes_informe_completo');
            Schema::table('comprobantes', fn (Blueprint $t) => $t->dropColumn(['informe_numero', 'informe_fecha']));
        });
    }
};
