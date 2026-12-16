<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un nivel de aprobación de un requerimiento. Se copia del flujo al crear
 * el requerimiento (así un cambio posterior del flujo no lo afecta) y
 * guarda quién aprobó o rechazó, con su cargo y la fecha y hora.
 */
class RequerimientoAprobacion extends Model
{
    protected $table = 'requerimiento_aprobaciones';

    public const PENDIENTE = 'pendiente';

    public const APROBADO = 'aprobado';

    public const RECHAZADO = 'rechazado';

    /** Todo lo llena el sistema. */
    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'nivel' => 'integer',
            'area_id' => 'integer',
            'empleado_id' => 'integer',
            'user_id' => 'integer',
            'en_reemplazo' => 'boolean',
            'decidido_en' => 'datetime',
        ];
    }

    public function requerimiento(): BelongsTo
    {
        return $this->belongsTo(Requerimiento::class);
    }

    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    public function empleado(): BelongsTo
    {
        return $this->belongsTo(Empleado::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
