<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Una venta de la empresa por cobrar. */
class Ingreso extends Model
{
    use PerteneceAEmpresa;

    /** tipo => cómo se lee */
    public const TIPOS = ['SUBALQUILER' => 'VENTA DE SUBALQUILER', 'ALQUILER' => 'VENTA DE ALQUILER', 'BIENES' => 'VENTA DE BIENES'];

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['fecha_emision' => 'date:Y-m-d', 'fecha_vencimiento' => 'date:Y-m-d', 'total' => 'decimal:2', 'detraccion' => 'decimal:2', 'anulado_en' => 'datetime'];
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class);
    }
}
