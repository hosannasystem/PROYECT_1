<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Una casilla del rooster: un trabajador, un día y su letra de la leyenda del rooster. */
class RoosterDia extends Model
{
    protected $table = 'rooster_dias';

    protected $fillable = [];

    protected function casts(): array
    {
        return ['fecha' => 'date'];
    }

    public function trabajador(): BelongsTo
    {
        return $this->belongsTo(RoosterTrabajador::class, 'rooster_trabajador_id');
    }
}
