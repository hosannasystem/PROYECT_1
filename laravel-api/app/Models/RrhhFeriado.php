<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;

/**
 * Feriado de la empresa: no cuenta como día hábil en el plazo que tiene el
 * trabajador para justificar una falta.
 */
class RrhhFeriado extends Model
{
    use PerteneceAEmpresa;

    protected $table = 'rrhh_feriados';

    protected $fillable = [];

    protected function casts(): array
    {
        return ['fecha' => 'date'];
    }

    public function paraLista(): array
    {
        return ['id' => $this->id, 'fecha' => $this->fecha->toDateString(), 'descripcion' => $this->descripcion];
    }
}
