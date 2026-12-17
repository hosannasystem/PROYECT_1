<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Qué proveedor atiende un producto del requerimiento y qué respondió.
 * enviado → atendido (OK del proveedor) u observado (con comentario);
 * observado → atendido otra vez con «reingreso de atención». Si el
 * logístico cambia de proveedor, esta asignación queda «retirado» y se crea
 * otra. Solo puede haber una vigente (no retirada) por producto.
 */
class RequerimientoItemAsignacion extends Model
{
    protected $table = 'requerimiento_item_asignaciones';

    public const ENVIADO = 'enviado';

    public const ATENDIDO = 'atendido';

    public const OBSERVADO = 'observado';

    public const RETIRADO = 'retirado';

    public const ESTADOS = [
        self::ENVIADO => 'Enviado',
        self::ATENDIDO => 'Atendido',
        self::OBSERVADO => 'Observado',
        self::RETIRADO => 'Retirado',
    ];

    /** Todo lo llena el sistema. */
    protected $fillable = [];

    protected $attributes = ['estado' => self::ENVIADO, 'reingreso' => false];

    protected function casts(): array
    {
        return [
            'requerimiento_item_id' => 'integer',
            'requerimiento_envio_id' => 'integer',
            'empleado_id' => 'integer',
            'retirado_por' => 'integer',
            'reingreso' => 'boolean',
            'enviado_en' => 'datetime',
            'atendido_en' => 'datetime',
            'observado_en' => 'datetime',
            'retirado_en' => 'datetime',
        ];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(RequerimientoItem::class, 'requerimiento_item_id');
    }

    public function envio(): BelongsTo
    {
        return $this->belongsTo(RequerimientoEnvio::class, 'requerimiento_envio_id');
    }

    public function esVigente(): bool
    {
        return $this->estado !== self::RETIRADO;
    }

    /** El logístico puede cambiar de proveedor mientras no esté atendido. */
    public function puedeRetirarse(): bool
    {
        return in_array($this->estado, [self::ENVIADO, self::OBSERVADO], true);
    }
}
