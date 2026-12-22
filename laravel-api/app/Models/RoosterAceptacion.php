<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Un área del proyecto aceptó el rooster en una versión (si después lo cambian, debe aceptarlo otra vez). */
class RoosterAceptacion extends Model
{
    protected $table = 'rooster_aceptaciones';

    protected $fillable = [];

    protected function casts(): array
    {
        return ['version' => 'integer'];
    }
}
