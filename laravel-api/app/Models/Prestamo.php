<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Dinero que una caja o un socio le prestó a la empresa. */
class Prestamo extends Model
{
    use PerteneceAEmpresa;

    /** Clientes que pueden prestar */
    public const PRESTAN = ['CAJA', 'SOCIO'];

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['fecha' => 'date:Y-m-d', 'monto' => 'decimal:2', 'anulado_en' => 'datetime'];
    }

    public function cuotas(): HasMany
    {
        return $this->hasMany(PrestamoCuota::class)->orderBy('numero');
    }
}
