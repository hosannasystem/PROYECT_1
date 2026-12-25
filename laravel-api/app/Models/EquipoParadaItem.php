<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Lo que tiene el equipo parado: cómo sale, cómo vuelve y qué solución le dio el área de equipos. */
class EquipoParadaItem extends Model
{
    protected $fillable = ['orden', 'descripcion', 'salida', 'entrada'];

    protected function casts(): array
    {
        return ['solucion_en' => 'datetime'];
    }
}
