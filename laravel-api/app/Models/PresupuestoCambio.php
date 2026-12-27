<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Un cambio de una partida después de fijar el presupuesto base. Lo escribe Presupuesto::modificar; no se edita ni se borra. */
class PresupuestoCambio extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [];

    protected function casts(): array
    {
        return ['antes' => 'array', 'despues' => 'array', 'total_antes' => 'decimal:2', 'total_despues' => 'decimal:2'];
    }

    public function partida(): BelongsTo
    {
        return $this->belongsTo(PresupuestoPartida::class, 'presupuesto_partida_id');
    }
}
