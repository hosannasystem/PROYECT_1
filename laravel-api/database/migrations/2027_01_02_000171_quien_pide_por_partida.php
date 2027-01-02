<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Quién puede pedir a cada grupo (o partida) del presupuesto, y los
 * requerimientos que hace el gerente: él no es un empleado, es un usuario.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            // Por número de ítem: vale para todo lo que está debajo, también lo que se agregue después.
            Schema::create('presupuesto_quien_pide', function (Blueprint $t) {
                $t->id();
                $t->foreignId('presupuesto_id')->constrained('presupuestos')->cascadeOnDelete();
                $t->string('clase', 10);
                $t->string('item', 40);
                $t->string('pide', 10);
                $t->jsonb('areas')->nullable();
                $t->string('actualizado_nombre', 200);
                $t->timestamps();
                $t->unique(['presupuesto_id', 'clase', 'item']);
            });
            DB::statement("ALTER TABLE presupuesto_quien_pide ADD CONSTRAINT presupuesto_quien_pide_ok CHECK (clase IN ('partida', 'gasto')
                AND pide IN ('siempre', 'areas', 'A', 'B', 'C', 'nadie') AND (pide = 'areas') = (areas IS NOT NULL) AND (areas IS NULL OR (jsonb_typeof(areas) = 'array' AND jsonb_array_length(areas) > 0)))");

            Schema::table('requerimientos', function (Blueprint $t) {
                $t->foreignId('empleado_id')->nullable()->change();
                $t->foreignId('user_id')->nullable()->constrained('users')->restrictOnDelete();
            });
            DB::statement('ALTER TABLE requerimientos ADD CONSTRAINT requerimientos_solicitante_ok CHECK (num_nonnulls(empleado_id, user_id) = 1)');
        });
    }

    /** Si el gerente ya hizo requerimientos, no se deshace: la base lo rechaza y todo queda como estaba. */
    public function down(): void
    {
        DB::transaction(function () {
            DB::statement('ALTER TABLE requerimientos ALTER COLUMN empleado_id SET NOT NULL');
            DB::statement('ALTER TABLE requerimientos DROP CONSTRAINT requerimientos_solicitante_ok');
            Schema::table('requerimientos', fn (Blueprint $t) => $t->dropConstrainedForeignId('user_id'));
            Schema::dropIfExists('presupuesto_quien_pide');
        });
    }
};
