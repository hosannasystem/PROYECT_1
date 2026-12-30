<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use App\Services\PlanillaMensualExcel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * La planilla del régimen general de un mes en una obra (del proyecto
 * principal): lo que costó a la empresa cada persona del staff. La sube y la
 * quita solo el administrador corporativo; además de él, solo la ve el gerente,
 * porque están los sueldos de los jefes.
 */
class PlanillaMensual extends Model
{
    use PerteneceAEmpresa;

    protected $table = 'planillas_mensuales';

    /** Todo lo fija guardar(). */
    protected $fillable = [];

    protected function casts(): array
    {
        return ['mes' => 'date:Y-m-d', 'total' => 'decimal:2'];
    }

    public static function ve(CuentaEmpleado|User $actor): bool
    {
        return $actor instanceof User ? $actor->esGerente() && $actor->empresa_id !== null : Planilla::sube($actor) !== null;
    }

    /** Deja el mes como en el Excel; si ya había una, la reemplaza. @param  array<string, mixed>  $leido  de PlanillaMensualExcel::revisar(), sin errores */
    public static function guardar(Empleado $quien, Proyecto $proyecto, array $leido, string $archivo): self
    {
        return DB::transaction(function () use ($quien, $proyecto, $leido, $archivo) {
            Proyecto::whereKey($proyecto->id)->lockForUpdate()->first();
            self::where('proyecto_id', $proyecto->id)->whereDate('mes', $leido['desde'])->delete();
            $p = new self;
            $p->forceFill(['empresa_id' => $proyecto->empresa_id, 'proyecto_id' => $proyecto->id, 'mes' => $leido['desde'], 'nomina' => $leido['nomina'], 'total' => $leido['total'],
                'archivo' => mb_substr($archivo, 0, 200), 'subido_por' => $quien->id, 'subido_nombre' => mb_strtoupper($quien->nombre_completo)])->save();
            DB::table('planilla_mensual_personas')->insert(array_map(fn ($f, $i) => ['planilla_mensual_id' => $p->id, 'orden' => $i + 1] + array_intersect_key($f, array_flip(PlanillaMensualExcel::DATOS)), $leido['filas'], array_keys($leido['filas'])));

            return $p;
        });
    }
}
