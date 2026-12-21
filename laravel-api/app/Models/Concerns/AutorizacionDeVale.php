<?php

namespace App\Models\Concerns;

use App\Models\Area;
use App\Models\CuentaEmpleado;
use App\Models\Empleado;
use App\Models\Proyecto;
use App\Models\ValeFlujo;
use Illuminate\Database\Eloquent\Builder;

/**
 * Quién autoriza un vale (de salida o de entrada): el área que quedó en el
 * vale al solicitarlo (autoriza_area_id, del «Flujo de vales»), sin ser
 * digitador, y de ese proyecto (o de su proyecto padre, si el vale es de un
 * adicional); si el área es corporativa, de la oficina central.
 */
trait AutorizacionDeVale
{
    public function puedeAutorizar(Empleado $lugar): bool
    {
        if ($this->autoriza_area_id === null || ! $lugar->activo || $lugar->digitador
            || $lugar->empresa_id !== $this->empresa_id || $lugar->area_id !== $this->autoriza_area_id) {
            return false;
        }
        // Se leen completos (las relaciones cargadas pueden venir con pocas columnas).
        $area = Area::find($this->autoriza_area_id);
        $proyecto = Proyecto::find($this->proyecto_id);

        return ValeFlujo::empleadosDelArea($area, $proyecto)->whereKey($lugar->id)->exists();
    }

    /** Vales que esa cuenta puede autorizar (de cualquier estado: luego se filtra). */
    public static function paraAutorizar(CuentaEmpleado $cuenta): Builder
    {
        $tabla = (new static)->getTable();
        $lugares = $cuenta->empleadosActivos()->where('digitador', false)->with('area:id,tipo')->get();
        $q = static::where("$tabla.empresa_id", $cuenta->empresa_id)->whereNotNull('autoriza_area_id');
        if ($lugares->isEmpty()) {
            return $q->whereRaw('1 = 0');
        }

        return $q->where(function (Builder $q) use ($lugares) {
            foreach ($lugares as $l) {
                $q->orWhere(function (Builder $w) use ($l) {
                    $w->where('autoriza_area_id', $l->area_id);
                    if ($l->area?->tipo === Area::TIPO_CORPORATIVO) {
                        $l->proyecto_id === null ? $w->whereRaw('1 = 1') : $w->whereRaw('1 = 0');
                    } elseif ($l->proyecto_id === null) {
                        $w->whereRaw('1 = 0');
                    } else {
                        $w->where(fn ($p) => $p->where('proyecto_id', $l->proyecto_id)
                            ->orWhereIn('proyecto_id', Proyecto::where('proyecto_padre_id', $l->proyecto_id)->select('id')));
                    }
                });
            }
        });
    }
}
