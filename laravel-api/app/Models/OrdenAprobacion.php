<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Decisión sobre una orden: del administrador (un empleado) o del gerente
 * (un user), en una ronda (cada vez que la orden se manda a aprobar). Es
 * el historial; las firmas del PDF salen de la última ronda.
 */
class OrdenAprobacion extends Model
{
    protected $table = 'orden_aprobaciones';

    public const APROBADO = 'aprobado';

    public const RECHAZADO = 'rechazado';

    /** Todo lo fija el sistema. */
    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'orden_id' => 'integer',
            'ronda' => 'integer',
            'empleado_id' => 'integer',
            'user_id' => 'integer',
            'decidido_en' => 'datetime',
            'pasa_presupuesto' => 'array', // lo que pasaba del presupuesto corporativo al aprobarla
        ];
    }

    public function orden(): BelongsTo
    {
        return $this->belongsTo(Orden::class);
    }
}
