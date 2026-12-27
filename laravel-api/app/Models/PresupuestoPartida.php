<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Una fila del presupuesto (formato S10): ítem por niveles (01.01.01),
 * descripción, centro de costo, unidad, metrado, precio y parcial. Las
 * filas con otras debajo son TÍTULOS (sin unidad, metrado ni precio; su
 * parcial suma las de abajo). En el contrato TYM el metrado sale de cantidad ×
 * horas × meses. Se guarda siempre con Presupuesto::guardar.
 */
class PresupuestoPartida extends Model
{
    protected $table = 'presupuesto_partidas';

    /** Todo lo fija Presupuesto::guardar. */
    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'orden' => 'integer',
            'nivel' => 'integer',
            'es_titulo' => 'boolean',
            'metrado' => 'decimal:4',
            'cantidad' => 'decimal:4',
            'horas' => 'decimal:4',
            'meses' => 'decimal:4',
            'precio' => 'decimal:4',
            'parcial' => 'decimal:2',
            'valoriza' => 'boolean',
            'base_metrado' => 'decimal:4',
            'base_precio' => 'decimal:4',
            'base_cantidad' => 'decimal:4',
            'base_horas' => 'decimal:4',
            'base_meses' => 'decimal:4',
            'base_parcial' => 'decimal:2',
        ];
    }

    public function presupuesto(): BelongsTo
    {
        return $this->belongsTo(Presupuesto::class);
    }

    /** Su análisis de precio unitario: si lo tiene, de ahí sale el precio. */
    public function apu(): HasOne
    {
        return $this->hasOne(Apu::class);
    }
}
