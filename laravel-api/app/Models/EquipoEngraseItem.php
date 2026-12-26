<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Un punto de engrase: material usado, trabajo, horas y horómetro o km. */
class EquipoEngraseItem extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['cantidad' => 'float', 'lectura' => 'float'];
    }

    /** Minutos que duró. Si termina «antes» de empezar, pasó la medianoche. */
    public function minutos(): int
    {
        $min = fn (string $h) => (int) substr($h, 0, 2) * 60 + (int) substr($h, 3, 2);

        return ($min($this->hora_final) - $min($this->hora_inicio) + 1440) % 1440;
    }
}
