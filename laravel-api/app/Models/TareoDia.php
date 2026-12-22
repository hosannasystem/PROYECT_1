<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Una casilla del tareo: un trabajador en un día, con el ítem de la leyenda
 * (A, F, DM…), sus horas, el motivo y, si se cambió, la hora de entrada y
 * de salida. «bloqueado» = falta declarada improcedente: ya no se cambia.
 */
class TareoDia extends Model
{
    protected $table = 'tareo_dias';

    protected $fillable = [];

    protected function casts(): array
    {
        return ['fecha' => 'date', 'horas' => 'float', 'horas_manual' => 'boolean', 'bloqueado' => 'boolean'];
    }

    public function tareoTrabajador(): BelongsTo
    {
        return $this->belongsTo(TareoTrabajador::class);
    }

    public function leyenda(): BelongsTo
    {
        return $this->belongsTo(RrhhLeyendaTareo::class, 'rrhh_leyenda_tareo_id');
    }

    public function justificacion(): HasOne
    {
        return $this->hasOne(TareoJustificacion::class);
    }
}
