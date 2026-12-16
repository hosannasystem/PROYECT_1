<?php

use App\Models\FlujoAprobacion;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Cada empresa que ya existe recibe sus flujos de aprobación iniciales:
 * corporativos → el gerente; proyectos → Residente de obra. El gerente
 * los cambia en «Flujo de aprobación».
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (DB::table('empresas')->pluck('id') as $empresaId) {
            FlujoAprobacion::crearIniciales($empresaId);
        }
    }

    public function down(): void
    {
        DB::table('flujos_aprobacion')->delete();
    }
};
