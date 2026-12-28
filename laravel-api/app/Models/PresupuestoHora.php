<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A qué recurso del APU va un cargo o equipo, y cuánto cuesta su hora (App\Services\HorasApu). */
class PresupuestoHora extends Model
{
    protected $table = 'presupuesto_horas';

    /** Todo lo fija HorasApu::guardar(). */
    protected $fillable = [];

    protected function casts(): array
    {
        return ['no_cuenta' => 'boolean', 'costo' => 'decimal:4'];
    }
}
