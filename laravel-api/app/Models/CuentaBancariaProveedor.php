<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Cuenta bancaria de un proveedor (hoja «Datos bancarios»): banco,
 * nomenclatura (ahorros, corriente o detracción), número de cuenta, CCI y
 * moneda (de la lista de Monedas de la empresa). La llena el proveedor; el
 * logístico la ve.
 */
class CuentaBancariaProveedor extends Model
{
    protected $table = 'proveedor_cuentas_bancarias';

    public const NOMENCLATURAS = ['AHORROS', 'CORRIENTE', 'DETRACCIÓN'];

    /** Sugerencias al escribir el banco (se puede escribir otro). */
    public const BANCOS_SUGERIDOS = [
        'BCP', 'BBVA', 'INTERBANK', 'SCOTIABANK', 'BANCO DE LA NACIÓN', 'BANBIF',
        'BANCO PICHINCHA', 'BANCO GNB', 'BANCO FALABELLA', 'BANCO RIPLEY',
        'MIBANCO', 'CITIBANK', 'CAJA AREQUIPA', 'CAJA HUANCAYO', 'CAJA PIURA',
        'CAJA CUSCO', 'CAJA TRUJILLO', 'CAJA SULLANA',
    ];

    /** Largo del CCI en Perú. */
    public const LARGO_CCI = 20;

    protected $fillable = ['banco', 'nomenclatura', 'numero_cuenta', 'cci', 'moneda_id'];

    public function proveedor(): BelongsTo
    {
        return $this->belongsTo(Proveedor::class);
    }

    public function moneda(): BelongsTo
    {
        return $this->belongsTo(Moneda::class);
    }
}
