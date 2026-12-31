<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Lo que Tesorería pagó de un comprobante: al proveedor o su detracción. Si se equivocó, se anula con motivo y se registra otro. */
class PagoProveedor extends Model
{
    use PerteneceAEmpresa;

    public const PROVEEDOR = 'proveedor';

    public const DETRACCION = 'detraccion';

    protected $table = 'pagos_proveedor';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['fecha' => 'date:Y-m-d', 'anulado_en' => 'datetime'];
    }

    /** De qué cuenta de la empresa salió (los primeros pagos no lo dicen). */
    public function cuentaEmpresa(): BelongsTo
    {
        return $this->belongsTo(CuentaEmpresa::class);
    }

    public function comprobante(): BelongsTo
    {
        return $this->belongsTo(Comprobante::class);
    }
}
