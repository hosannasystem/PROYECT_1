<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Tiempo no productivo durante el parte: por horómetro (tramos, con el motor encendido) y en horas y minutos (motor apagado). */
class EquipoParteTiempo extends Model
{
    protected $fillable = ['equipo_tiempo_id', 'orden', 'grupo', 'codigo', 'nombre', 'minutos', 'tramos'];

    protected function casts(): array
    {
        return ['minutos' => 'integer', 'tramos' => 'array'];
    }

    /** Horas de horómetro de sus tramos. */
    public static function encendido(?array $tramos): float
    {
        return round(collect($tramos)->sum(fn ($t) => $t[1] - $t[0]), 2);
    }

    /** Minutos con el motor apagado: los que no están en sus tramos. */
    public function apagado(): int
    {
        return max(0, $this->minutos - (int) round(self::encendido($this->tramos) * 60));
    }
}
