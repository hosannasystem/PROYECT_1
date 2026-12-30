<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Contrato de alquiler de equipos con un proveedor. Reglas en ContratosAlquiler. */
class ContratoAlquiler extends Model
{
    use PerteneceAEmpresa;

    protected $table = 'contratos_alquiler';

    protected $fillable = ['numero', 'proveedor', 'proveedor_ruc', 'descripcion', 'desde', 'hasta', 'moneda_id', 'igv', 'adelanto'];

    protected function casts(): array
    {
        return ['desde' => 'date:Y-m-d', 'hasta' => 'date:Y-m-d', 'igv' => 'decimal:2', 'adelanto' => 'decimal:2', 'version' => 'integer'];
    }

    public function items(): HasMany
    {
        return $this->hasMany(ContratoAlquilerItem::class)->orderBy('orden');
    }

    public function valorizaciones(): HasMany
    {
        return $this->hasMany(ValorizacionProveedor::class);
    }

    public function moneda(): BelongsTo
    {
        return $this->belongsTo(Moneda::class);
    }

    /**
     * El cuadro PRESUPUESTO de la hoja. El adelanto se descuenta completo con
     * la amortización, por eso no cambia lo que se va a facturar.
     */
    public function montos(): array
    {
        $total = round($this->items->sum(fn (ContratoAlquilerItem $i) => $i->total()), 2);
        $igv = (float) Apu::redondear(bcdiv(bcmul(number_format($total, 2, '.', ''), (string) $this->igv, 6), '100', 6), 2);

        return ['total' => $total, 'adelanto' => (float) $this->adelanto, 'amortizacion' => (float) $this->adelanto, 'facturar' => $total, 'igv' => $igv, 'pagar' => round($total + $igv, 2)];
    }
}
