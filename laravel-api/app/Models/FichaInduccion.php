<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Fecha en que el trabajador recibió la inducción de un área (la pone Recursos Humanos). */
class FichaInduccion extends Model
{
    protected $table = 'ficha_induccion';

    protected $fillable = [];

    protected function casts(): array
    {
        return ['fecha' => 'date'];
    }
}
