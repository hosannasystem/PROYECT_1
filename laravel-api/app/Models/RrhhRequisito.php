<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;

/** Requisito de ingreso del trabajador (CV documentado, copia de DNI…), por empresa. Lo arma RrhhConfiguracion. */
class RrhhRequisito extends Model
{
    use PerteneceAEmpresa;

    protected $table = 'rrhh_requisitos';

    protected $fillable = [];

    protected function casts(): array
    {
        return ['activo' => 'boolean'];
    }
}
