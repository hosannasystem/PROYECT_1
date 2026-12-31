<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;

/** A quién le vende la empresa, o quién le presta dinero (una caja o un socio). No se borra: se pone inactivo. */
class Cliente extends Model
{
    use PerteneceAEmpresa;

    public const TIPOS = ['CLIENTE', 'CAJA', 'SOCIO'];

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['activo' => 'boolean'];
    }
}
