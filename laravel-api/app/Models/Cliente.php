<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;

/** A quién le vende la empresa, o quién le presta dinero (una caja o un socio). No se borra: se pone inactivo. */
class Cliente extends Model
{
    use PerteneceAEmpresa;

    public const TIPOS = ['CLIENTE', 'CAJA', 'SOCIO'];

    /** La cuenta del prestamista, para transferirle las cuotas. */
    public const CUENTA = ['cuenta_banco', 'cuenta_tipo', 'cuenta_numero', 'cuenta_cci'];

    public const TIPOS_CUENTA = ['CORRIENTE', 'AHORROS'];

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['activo' => 'boolean'];
    }
}
