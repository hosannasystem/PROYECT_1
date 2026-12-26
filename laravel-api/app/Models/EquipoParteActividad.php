<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Actividad de control en que trabajó un equipo pesado durante el parte. */
class EquipoParteActividad extends Model
{
    protected $table = 'equipo_parte_actividades';

    protected $fillable = ['control_actividad_id', 'orden', 'grupo', 'codigo', 'nombre', 'minutos'];

    protected function casts(): array
    {
        return ['minutos' => 'integer'];
    }
}
