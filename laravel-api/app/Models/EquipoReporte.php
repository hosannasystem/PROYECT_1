<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** «Reporte en trabajo» del operador: lo que le pasó al equipo. Reglas en ReportesEquipos. */
class EquipoReporte extends Model
{
    use PerteneceAEmpresa;

    protected $fillable = [];

    protected function casts(): array
    {
        return ['fecha' => 'date:Y-m-d', 'items' => 'array', 'atendido_en' => 'datetime', 'version' => 'integer'];
    }

    public function proyecto(): BelongsTo
    {
        return $this->belongsTo(Proyecto::class);
    }

    public function asignacion(): BelongsTo
    {
        return $this->belongsTo(EquipoAsignacion::class, 'equipo_asignacion_id');
    }

    public function scopeDeCuenta(Builder $q, CuentaTrabajador $cuenta): Builder
    {
        return $q->where('empresa_id', $cuenta->empresa_id)->whereHas('asignacion', fn ($a) => $a->deCuenta($cuenta));
    }

    public function paraLista(): array
    {
        return [
            'id' => $this->id, 'fecha' => $this->fecha->toDateString(), 'equipo_id' => $this->equipo_id, 'equipo' => $this->equipo_nombre, 'codigo' => $this->equipo_codigo,
            'operador' => $this->operador, 'items' => $this->items, 'version' => $this->version, 'creado_en' => $this->created_at->toIso8601String(),
            'atendido' => $this->atendido_en ? ['nombre' => $this->atendido_nombre, 'en' => $this->atendido_en->toIso8601String(), 'respuesta' => $this->respuesta] : null,
        ];
    }
}
