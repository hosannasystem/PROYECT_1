<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Una entrega del almacenero de un vale de salida (salida 1, salida 2…). */
class ValeSalidaDespacho extends Model
{
    protected $table = 'vale_salida_despachos';

    protected $fillable = [];

    protected function casts(): array
    {
        return ['numero' => 'integer', 'fecha' => 'date:Y-m-d'];
    }

    public function vale(): BelongsTo
    {
        return $this->belongsTo(ValeSalida::class, 'vale_salida_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(ValeSalidaDespachoItem::class, 'vale_salida_despacho_id');
    }
}
