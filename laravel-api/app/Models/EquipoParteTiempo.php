<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Tiempo no productivo de un equipo pesado durante el parte. */
class EquipoParteTiempo extends Model
{
    protected $fillable = ['equipo_tiempo_id', 'orden', 'grupo', 'codigo', 'nombre', 'minutos'];

    protected function casts(): array
    {
        return ['minutos' => 'integer'];
    }
}
