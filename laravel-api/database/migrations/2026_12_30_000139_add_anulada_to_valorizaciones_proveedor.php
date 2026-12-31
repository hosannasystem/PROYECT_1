<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** El gerente puede anular una valorización aprobada: se conserva con su motivo, pero su número y su periodo quedan libres. */
return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(fn () => $this->reglas("'borrador', 'enviada', 'devuelta', 'aprobada', 'anulada'", "'enviada', 'aprobada', 'anulada'", "'aprobada', 'anulada'", "'envio', 'aprobo', 'devolvio', 'anulo'", "'devolvio', 'anulo'", 'CREATE UNIQUE INDEX valorizaciones_proveedor_contrato_alquiler_id_numero_unique ON valorizaciones_proveedor (contrato_alquiler_id, numero) WHERE estado <> \'anulada\''));
    }

    /** Si ya hay anuladas, no se deshace: la base lo rechaza y todo queda como estaba. */
    public function down(): void
    {
        DB::transaction(fn () => $this->reglas("'borrador', 'enviada', 'devuelta', 'aprobada'", "'enviada', 'aprobada'", "'aprobada'", "'envio', 'aprobo', 'devolvio'", "'devolvio'", 'ALTER TABLE valorizaciones_proveedor ADD CONSTRAINT valorizaciones_proveedor_contrato_alquiler_id_numero_unique UNIQUE (contrato_alquiler_id, numero)'));
    }

    private function reglas(string $estados, string $conHoja, string $terminadas, string $acciones, string $conMotivo, string $numero): void
    {
        DB::statement('ALTER TABLE valorizaciones_proveedor DROP CONSTRAINT valorizaciones_proveedor_ok, DROP CONSTRAINT IF EXISTS valorizaciones_proveedor_contrato_alquiler_id_numero_unique');
        DB::statement('DROP INDEX IF EXISTS valorizaciones_proveedor_contrato_alquiler_id_numero_unique');
        DB::statement("ALTER TABLE valorizaciones_proveedor ADD CONSTRAINT valorizaciones_proveedor_ok CHECK (numero > 0 AND hasta >= desde AND adelanto >= 0 AND amortizacion >= 0 AND anterior_adelanto >= 0 AND anterior_amortizacion >= 0
            AND estado IN ($estados) AND (estado NOT IN ($conHoja) OR (hoja IS NOT NULL AND opcion IS NOT NULL)))");
        DB::statement($numero);
        DB::statement('DROP INDEX valorizaciones_proveedor_una_abierta');
        DB::statement("CREATE UNIQUE INDEX valorizaciones_proveedor_una_abierta ON valorizaciones_proveedor (contrato_alquiler_id) WHERE estado NOT IN ($terminadas)");
        DB::statement('ALTER TABLE valorizacion_proveedor_pasos DROP CONSTRAINT valorizacion_proveedor_pasos_ok');
        DB::statement("ALTER TABLE valorizacion_proveedor_pasos ADD CONSTRAINT valorizacion_proveedor_pasos_ok CHECK (accion IN ($acciones) AND (accion NOT IN ($conMotivo) OR btrim(coalesce(motivo, '')) <> ''))");
    }
};
