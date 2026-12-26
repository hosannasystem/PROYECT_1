<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Desde y hasta cuándo se ejecutó una actividad de control (sin hasta = sigue activa). */
class ControlActividadPeriodo extends Model
{
    protected $fillable = [];

    protected function casts(): array
    {
        return ['desde' => 'date:Y-m-d', 'hasta' => 'date:Y-m-d'];
    }
}
