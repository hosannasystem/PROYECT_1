<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Accesorio que tenía el equipo al pararse (copia) y si salió con él. */
class EquipoParadaAccesorio extends Model
{
    protected $fillable = ['orden', 'descripcion', 'cantidad', 'sale'];

    protected function casts(): array
    {
        return ['cantidad' => 'integer', 'sale' => 'boolean'];
    }
}
