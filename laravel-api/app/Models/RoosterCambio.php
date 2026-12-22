<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Historial: quién cambió una casilla del rooster en revisión, desde qué área, y la letra de antes y de después. */
class RoosterCambio extends Model
{
    protected $table = 'rooster_cambios';

    public const UPDATED_AT = null;

    protected $fillable = [];

    protected function casts(): array
    {
        return ['fecha' => 'date'];
    }
}
