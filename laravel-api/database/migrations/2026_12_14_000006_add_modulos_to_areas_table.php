<?php

use App\Models\Area;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Módulos del sistema que usa cada área (ej.: «Almacenero de obra» →
 * Almacén). Así se decide qué ve un empleado al entrar. Las áreas que ya
 * existen con nombre de almacenero reciben el módulo Almacén.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('areas', function (Blueprint $table) {
            $table->jsonb('modulos')->default('[]')->after('del_sistema');
        });

        foreach (Area::MODULOS_INICIALES as $nombre => $modulos) {
            DB::table('areas')
                ->whereRaw('LOWER(nombre) = ?', [mb_strtolower($nombre)])
                ->update(['modulos' => json_encode($modulos)]);
        }
    }

    public function down(): void
    {
        Schema::table('areas', function (Blueprint $table) {
            $table->dropColumn('modulos');
        });
    }
};
