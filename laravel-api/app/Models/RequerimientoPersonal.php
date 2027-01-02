<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Requerimiento de personal («RP-0001-2027»), para una obra o corporativo
 * (sin proyecto). Estados: pendiente → aprobado | rechazado; anulado.
 * Las reglas están en App\Services\RequerimientosPersonal.
 */
class RequerimientoPersonal extends Model
{
    use PerteneceAEmpresa;

    protected $table = 'requerimientos_personal';

    public const PENDIENTE = 'pendiente';

    public const APROBADO = 'aprobado';

    public const RECHAZADO = 'rechazado';

    public const ANULADO = 'anulado';

    public const ESTADOS = [
        self::PENDIENTE => 'Pendiente de aprobación',
        self::APROBADO => 'Aprobado',
        self::RECHAZADO => 'Rechazado',
        self::ANULADO => 'Anulado',
    ];

    protected $fillable = [];

    protected $appends = ['numero', 'estado_texto'];

    protected function casts(): array
    {
        return [
            'proyecto_id' => 'integer', 'empleado_id' => 'integer', 'user_id' => 'integer', 'fecha' => 'date:Y-m-d',
            'en_reemplazo' => 'boolean', 'decidido_en' => 'datetime', 'anulado_en' => 'datetime',
        ];
    }

    public function proyecto(): BelongsTo
    {
        return $this->belongsTo(Proyecto::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(RequerimientoPersonalItem::class)->orderBy('item');
    }

    public function getNumeroAttribute(): string
    {
        return sprintf('RP-%04d-%d', $this->correlativo, $this->anio);
    }

    public function getEstadoTextoAttribute(): string
    {
        return self::ESTADOS[$this->estado] ?? (string) $this->estado;
    }
}
