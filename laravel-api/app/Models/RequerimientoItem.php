<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Fila del detalle de un requerimiento. Si viene del catálogo guarda el
 * material; si se escribió a mano, material_id es null. La descripción
 * siempre se guarda (copia), así el formato no cambia si el catálogo cambia.
 */
class RequerimientoItem extends Model
{
    protected $table = 'requerimiento_items';

    protected $fillable = [
        'item', 'material_id', 'descripcion', 'unidad_medida_id', 'cantidad',
        'centro_costo', 'observaciones', 'fase_proyecto_id',
    ];

    protected function casts(): array
    {
        return [
            'item' => 'integer',
            'material_id' => 'integer',
            'unidad_medida_id' => 'integer',
            'fase_proyecto_id' => 'integer',
            'cantidad' => 'decimal:3',
        ];
    }

    public function requerimiento(): BelongsTo
    {
        return $this->belongsTo(Requerimiento::class);
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }

    public function unidadMedida(): BelongsTo
    {
        return $this->belongsTo(UnidadMedida::class);
    }

    public function fase(): BelongsTo
    {
        return $this->belongsTo(FaseProyecto::class, 'fase_proyecto_id');
    }
}
