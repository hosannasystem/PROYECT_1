<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Combustible echado al equipo durante el parte: interno (almacén, cisterna) o externo (grifo). */
class EquipoParteAbastecimiento extends Model
{
    protected $fillable = ['orden', 'fecha', 'unidad', 'cantidad', 'interno', 'externo', 'vale'];

    protected function casts(): array
    {
        return ['fecha' => 'date:Y-m-d', 'cantidad' => 'float'];
    }
}
