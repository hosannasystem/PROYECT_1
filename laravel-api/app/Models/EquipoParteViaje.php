<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Viaje del parte diario de un equipo liviano. */
class EquipoParteViaje extends Model
{
    protected $fillable = ['orden', 'descripcion', 'origen', 'destino', 'km', 'viajes'];

    protected function casts(): array
    {
        return ['km' => 'float', 'viajes' => 'integer'];
    }
}
