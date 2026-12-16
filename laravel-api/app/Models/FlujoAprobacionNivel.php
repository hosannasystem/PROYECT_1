<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Un nivel de un flujo de aprobación: qué área aprueba (Gerente general = el gerente). */
class FlujoAprobacionNivel extends Model
{
    protected $table = 'flujo_aprobacion_niveles';

    protected $fillable = ['nivel', 'area_id'];

    protected function casts(): array
    {
        return ['nivel' => 'integer', 'area_id' => 'integer'];
    }

    public function flujo(): BelongsTo
    {
        return $this->belongsTo(FlujoAprobacion::class, 'flujo_aprobacion_id');
    }

    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }
}
