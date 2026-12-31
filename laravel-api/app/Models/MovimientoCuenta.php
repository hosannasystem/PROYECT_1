<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;

/** Lo que entró o salió de una cuenta de la empresa, escrito a mano por Tesorería. Si está mal, se anula con motivo. */
class MovimientoCuenta extends Model
{
    use PerteneceAEmpresa;

    public const TIPOS = ['ingreso', 'egreso', 'transferencia'];

    protected $table = 'movimientos_cuenta';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['fecha' => 'date:Y-m-d', 'anulado_en' => 'datetime'];
    }
}
