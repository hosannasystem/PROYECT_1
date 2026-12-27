<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Un cambio de los gastos generales después de fijarlos. Lo escribe PresupuestoGasto::cambiar; no se edita ni se borra. */
class PresupuestoGastoCambio extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [];

    protected function casts(): array
    {
        return ['antes' => 'array', 'despues' => 'array', 'total_antes' => 'decimal:2', 'total_despues' => 'decimal:2'];
    }
}
