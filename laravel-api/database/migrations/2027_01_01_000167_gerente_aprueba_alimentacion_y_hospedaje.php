<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Los requerimientos de alimentación y hospedaje (tipos restringidos) los
 * aprueba el gerente general. Los que ya esperaban a otra área, sin que nadie
 * hubiera decidido, pasan a esperar al gerente.
 */
return new class extends Migration
{
    public function up(): void
    {
        $ids = DB::table('requerimientos as r')->join('tipos_requerimiento as t', 't.id', '=', 'r.tipo_requerimiento_id')
            ->where('t.clase', 'restringido')->where('r.estado', 'pendiente')
            ->whereNotExists(fn ($q) => $q->from('requerimiento_aprobaciones as a')->whereColumn('a.requerimiento_id', 'r.id')->where('a.estado', '<>', 'pendiente'))
            ->pluck('r.empresa_id', 'r.id');
        foreach ($ids as $id => $empresa) {
            $gerencia = DB::table('areas')->where('empresa_id', $empresa)->where('del_sistema', true)->where('nombre', 'Gerente general')->value('id');
            if ($gerencia) {
                DB::table('requerimiento_aprobaciones')->where('requerimiento_id', $id)->where('nivel', '>', 1)->delete();
                DB::table('requerimiento_aprobaciones')->where('requerimiento_id', $id)->where('nivel', 1)->update(['area_id' => $gerencia, 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        // No se sabe a qué área esperaban: se quedan con el gerente.
    }
};
