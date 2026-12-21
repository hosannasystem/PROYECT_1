<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Fila de un vale de entrada: lo que devuelve UN trabajador de un ítem del
 * vale de salida retornable, y lo que anotó el almacenero al recibirlo.
 */
class ValeEntradaItem extends Model
{
    protected $table = 'vale_entrada_items';

    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'item' => 'integer',
            'cantidad' => 'decimal:3',
            'cantidad_recibida' => 'decimal:3',
        ];
    }

    public function vale(): BelongsTo
    {
        return $this->belongsTo(ValeEntrada::class, 'vale_entrada_id');
    }

    public function salidaItem(): BelongsTo
    {
        return $this->belongsTo(ValeSalidaItem::class, 'vale_salida_item_id');
    }

    public function responsable(): BelongsTo
    {
        return $this->belongsTo(ValeSalidaResponsable::class, 'vale_salida_responsable_id');
    }

    /** El ítem del vale de salida que lo REPONE (si volvió malogrado y se repuso). */
    public function reposicion(): HasOne
    {
        return $this->hasOne(ValeSalidaItem::class, 'reposicion_de_id');
    }

    /** Volvió (algo) sin estar operativo: queda bloqueado y se puede reponer. */
    public function volvioMalogrado(): bool
    {
        return (float) $this->cantidad_recibida > 0 && $this->condicion !== null && $this->condicion !== ValeEntrada::OPERATIVO;
    }
}
