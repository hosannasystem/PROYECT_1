<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Accesorio con el que llegó un equipo (radios, conos, linterna…). */
class EquipoAccesorio extends Model
{
    protected $fillable = ['orden', 'descripcion', 'cantidad', 'condicion', 'comentario'];

    protected function casts(): array
    {
        return ['orden' => 'integer', 'cantidad' => 'integer'];
    }

    public function equipo(): BelongsTo
    {
        return $this->belongsTo(Equipo::class);
    }
}
