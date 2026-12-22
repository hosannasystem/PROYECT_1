<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;

/** Mensaje de condiciones que el trabajador lee y acepta (lista numerada por empresa). Lo arma RrhhConfiguracion. */
class RrhhMensaje extends Model
{
    use PerteneceAEmpresa;

    protected $table = 'rrhh_mensajes';

    protected $fillable = [];
}
