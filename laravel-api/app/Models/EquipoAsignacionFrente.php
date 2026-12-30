<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Frente de trabajo de un operador con su equipo, desde y hasta cuándo (sin hasta = sigue). Reglas en FrentesOperadores. */
class EquipoAsignacionFrente extends Model
{
    protected $table = 'equipo_asignacion_frentes';

    protected $fillable = [];

    protected function casts(): array
    {
        return ['desde' => 'date:Y-m-d', 'hasta' => 'date:Y-m-d', 'horas' => 'float'];
    }

    public function actividad(): BelongsTo
    {
        return $this->belongsTo(ControlActividad::class, 'control_actividad_id');
    }

    /** Los que valían ese día (Y-m-d). */
    public function scopeVigentesEn(Builder $q, string $fecha): Builder
    {
        return $q->where('desde', '<=', $fecha)->where(fn ($h) => $h->whereNull('hasta')->orWhere('hasta', '>=', $fecha));
    }
}
