<?php

use App\Models\UnidadMedida;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** La mano de obra de un presupuesto corporativo va por PERSONA y dice su tipo (maestro, oficial o peón). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('presupuesto_corporativo_partidas', fn (Blueprint $table) => $table->string('tipo_personal', 10)->nullable());
        DB::statement("ALTER TABLE presupuesto_corporativo_partidas ADD CONSTRAINT presupuesto_corporativo_partidas_tipo_ok
            CHECK (tipo_personal IS NULL OR (tipo_personal IN ('MAESTRO', 'OFICIAL', 'PEÓN') AND grupo_id IS NOT NULL AND unidad_medida_id IS NOT NULL))");

        $nombre = UnidadMedida::PERSONA;
        foreach (DB::table('empresas')->pluck('id') as $empresa) {
            if (! DB::table('unidades_medida')->where('empresa_id', $empresa)->where('nombre', $nombre)->exists()) {
                $corta = collect(['PER', 'PERS', 'PERSONA'])->first(fn ($a) => ! DB::table('unidades_medida')->where('empresa_id', $empresa)->where('abreviatura', $a)->exists());
                DB::table('unidades_medida')->insert(['empresa_id' => $empresa, 'nombre' => $nombre, 'abreviatura' => $corta, 'activo' => true, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    /** La unidad PERSONA se queda: puede estar usada. */
    public function down(): void
    {
        DB::statement('ALTER TABLE presupuesto_corporativo_partidas DROP CONSTRAINT presupuesto_corporativo_partidas_tipo_ok');
        Schema::table('presupuesto_corporativo_partidas', fn (Blueprint $table) => $table->dropColumn('tipo_personal'));
    }
};
