<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Cuenta bancaria de la empresa. Su saldo se calcula (CuentasEmpresa): saldo inicial más lo que se movió desde esa fecha. */
class CuentaEmpresa extends Model
{
    use PerteneceAEmpresa;

    public const TIPOS = ['CORRIENTE', 'AHORROS', 'DETRACCIÓN'];

    protected $table = 'cuentas_empresa';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['saldo_fecha' => 'date:Y-m-d', 'activo' => 'boolean'];
    }

    public function moneda(): BelongsTo
    {
        return $this->belongsTo(Moneda::class);
    }

    /** «BCP ···6555»: para reconocerla sin mostrar todo el número. */
    public function getCortaAttribute(): string
    {
        return $this->banco.' ···'.mb_substr($this->numero, -4);
    }
}
