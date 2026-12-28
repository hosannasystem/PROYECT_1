<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Constancia de un presupuesto eliminado completo. La escribe Presupuesto::eliminarTodo; no se edita ni se borra. */
class PresupuestoEliminado extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [];

    protected function casts(): array
    {
        return ['total' => 'decimal:2'];
    }
}
