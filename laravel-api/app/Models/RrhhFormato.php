<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;

/** Código, versión y fecha de aprobación de un formato impreso de RRHH, por empresa. Lo arma RrhhConfiguracion. */
class RrhhFormato extends Model
{
    use PerteneceAEmpresa;

    protected $table = 'rrhh_formatos';

    protected $fillable = [];

    protected function casts(): array
    {
        return ['fecha_aprobacion' => 'date:Y-m-d'];
    }
}
