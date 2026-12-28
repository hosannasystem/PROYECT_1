<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Un recurso del APU (operario, cemento, mezcladora…). Se guarda siempre con Apu::guardarVarios. */
class ApuRecurso extends Model
{
    protected $table = 'apu_recursos';

    /** Todo lo fija Apu. */
    protected $fillable = [];

    protected function casts(): array
    {
        return ['orden' => 'integer', 'cuadrilla' => 'decimal:4', 'cantidad' => 'decimal:8', 'precio' => 'decimal:6', 'parcial' => 'decimal:6', 'detalle' => 'boolean'];
    }
}
