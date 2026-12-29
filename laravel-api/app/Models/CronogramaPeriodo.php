<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Una semana o un mes de un cronograma. Lo que toca de cada partida está en cronograma_partidas. */
class CronogramaPeriodo extends Model
{
    public $timestamps = false;

    /** Todo lo fija Cronograma::guardar(). */
    protected $fillable = [];

    protected function casts(): array
    {
        return ['numero' => 'integer', 'desde' => 'date:Y-m-d', 'hasta' => 'date:Y-m-d'];
    }
}
