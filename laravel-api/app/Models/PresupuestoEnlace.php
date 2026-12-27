<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Un cargo del tareo (hh) o un equipo de los partes (hm) y la fila TYM a la que van sus horas. Lo guarda HorasTym. */
class PresupuestoEnlace extends Model
{
    protected $table = 'presupuesto_enlaces';

    protected $fillable = [];
}
