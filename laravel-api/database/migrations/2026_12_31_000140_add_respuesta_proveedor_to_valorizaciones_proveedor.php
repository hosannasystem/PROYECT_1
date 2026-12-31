<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** El proveedor responde en su portal la valorización que le enviaron: la aprueba o la observa con su comentario. */
return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            Schema::table('valorizaciones_proveedor', function (Blueprint $table) {
                $table->string('proveedor_respuesta', 10)->nullable();
                $table->string('proveedor_comentario', 500)->nullable();
                $table->timestampTz('proveedor_respondio_en')->nullable();
            });
            DB::statement("ALTER TABLE valorizaciones_proveedor ADD CONSTRAINT valorizaciones_proveedor_respuesta_ok CHECK (
                (proveedor_respuesta IS NULL AND proveedor_comentario IS NULL AND proveedor_respondio_en IS NULL)
                OR (proveedor_respuesta IN ('aprobada', 'observada') AND proveedor_respondio_en IS NOT NULL AND estado IN ('aprobada', 'anulada')
                    AND (proveedor_respuesta <> 'observada' OR btrim(coalesce(proveedor_comentario, '')) <> '')))");
            $this->pasos("'envio', 'aprobo', 'devolvio', 'anulo', 'acepto', 'observo'", "'devolvio', 'anulo', 'observo'");
        });
    }

    /** Si algún proveedor ya respondió, no se deshace: la base lo rechaza y todo queda como estaba. */
    public function down(): void
    {
        DB::transaction(function () {
            $this->pasos("'envio', 'aprobo', 'devolvio', 'anulo'", "'devolvio', 'anulo'");
            DB::statement('ALTER TABLE valorizaciones_proveedor DROP CONSTRAINT valorizaciones_proveedor_respuesta_ok');
            Schema::table('valorizaciones_proveedor', fn (Blueprint $table) => $table->dropColumn(['proveedor_respuesta', 'proveedor_comentario', 'proveedor_respondio_en']));
        });
    }

    private function pasos(string $acciones, string $conMotivo): void
    {
        DB::statement('ALTER TABLE valorizacion_proveedor_pasos DROP CONSTRAINT valorizacion_proveedor_pasos_ok');
        DB::statement("ALTER TABLE valorizacion_proveedor_pasos ADD CONSTRAINT valorizacion_proveedor_pasos_ok CHECK (accion IN ($acciones) AND (accion NOT IN ($conMotivo) OR btrim(coalesce(motivo, '')) <> ''))");
    }
};
