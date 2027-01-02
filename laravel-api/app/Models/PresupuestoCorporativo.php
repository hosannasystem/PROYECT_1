<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Presupuesto pequeño de la oficina central («AD001 ADECUACIÓN DE OFICINA»).
 * borrador → (por_aprobar) → aprobado, que ya no cambia salvo que el gerente
 * lo reabra. Reglas: App\Services\PresupuestosCorporativos.
 */
class PresupuestoCorporativo extends Model
{
    use PerteneceAEmpresa;

    protected $table = 'presupuestos_corporativos';

    public const BORRADOR = 'borrador';

    public const POR_APROBAR = 'por_aprobar';

    public const APROBADO = 'aprobado';

    public const ESTADOS = [self::BORRADOR => 'Borrador', self::POR_APROBAR => 'Por aprobar', self::APROBADO => 'Aprobado'];

    protected $fillable = [];

    protected $appends = ['estado_texto'];

    protected function casts(): array
    {
        return ['total' => 'float', 'version' => 'integer', 'user_id' => 'integer', 'empleado_id' => 'integer', 'aprobado_en' => 'datetime', 'historial' => 'array'];
    }

    public function grupos(): HasMany
    {
        return $this->hasMany(PresupuestoCorporativoPartida::class)->whereNull('grupo_id')->orderBy('orden');
    }

    public function getEstadoTextoAttribute(): string
    {
        return self::ESTADOS[$this->estado] ?? (string) $this->estado;
    }
}
