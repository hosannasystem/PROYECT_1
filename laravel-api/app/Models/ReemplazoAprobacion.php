<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Reemplazo por ausencia: el gerente designa a un empleado que aprueba por
 * un área (y, si es de proyecto, por ese proyecto) entre dos fechas. El
 * titular también puede aprobar en esos días; vale el primero que lo hace.
 */
class ReemplazoAprobacion extends Model
{
    use PerteneceAEmpresa;

    protected $table = 'reemplazos_aprobacion';

    /** empresa_id lo fija el sistema. */
    protected $fillable = ['area_id', 'proyecto_id', 'empleado_id', 'desde', 'hasta', 'motivo'];

    protected function casts(): array
    {
        return [
            'area_id' => 'integer',
            'proyecto_id' => 'integer',
            'empleado_id' => 'integer',
            'desde' => 'date:Y-m-d',
            'hasta' => 'date:Y-m-d',
        ];
    }

    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    public function proyecto(): BelongsTo
    {
        return $this->belongsTo(Proyecto::class);
    }

    public function empleado(): BelongsTo
    {
        return $this->belongsTo(Empleado::class);
    }

    /** Los que valen en una fecha (por defecto, hoy). */
    public function scopeVigentes(Builder $query, ?string $fecha = null): Builder
    {
        $fecha ??= now(Requerimiento::ZONA)->toDateString();

        return $query->whereDate('desde', '<=', $fecha)->whereDate('hasta', '>=', $fecha);
    }
}
