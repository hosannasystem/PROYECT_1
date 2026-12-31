<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** La valorización que el proveedor observa vuelve a quien la elabora para corregirla: conserva lo observado mientras se corrige y se aprueba de nuevo. */
return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            $this->regla("(proveedor_respuesta = 'observada' AND estado IN ('devuelta', 'enviada', 'aprobada', 'anulada')) OR (proveedor_respuesta = 'aprobada' AND estado IN ('aprobada', 'anulada'))");
            // Las que ya estaban observadas, si no hay otra después en su contrato.
            DB::statement("UPDATE valorizaciones_proveedor v SET estado = 'devuelta', hoja = NULL, paso = 0, aprobada_en = NULL, correo_enviado_en = NULL, correo_destino = NULL, correo_enviado_por = NULL, correo_error = NULL, version = version + 1
                WHERE estado = 'aprobada' AND proveedor_respuesta = 'observada'
                AND NOT EXISTS (SELECT 1 FROM valorizaciones_proveedor s WHERE s.contrato_alquiler_id = v.contrato_alquiler_id AND s.estado <> 'anulada' AND s.numero > v.numero)");
        });
    }

    /** Si hay alguna corrigiéndose, no se deshace: la base lo rechaza y todo queda como estaba. */
    public function down(): void
    {
        DB::transaction(fn () => $this->regla("proveedor_respuesta IN ('aprobada', 'observada') AND estado IN ('aprobada', 'anulada')"));
    }

    private function regla(string $estados): void
    {
        DB::statement('ALTER TABLE valorizaciones_proveedor DROP CONSTRAINT valorizaciones_proveedor_respuesta_ok');
        DB::statement("ALTER TABLE valorizaciones_proveedor ADD CONSTRAINT valorizaciones_proveedor_respuesta_ok CHECK (
            (proveedor_respuesta IS NULL AND proveedor_comentario IS NULL AND proveedor_respondio_en IS NULL)
            OR (proveedor_respuesta IS NOT NULL AND proveedor_respondio_en IS NOT NULL AND ($estados)
                AND (proveedor_respuesta <> 'observada' OR btrim(coalesce(proveedor_comentario, '')) <> '')))");
    }
};
