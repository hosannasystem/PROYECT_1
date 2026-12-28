<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/**
 * Envío a almacén (Bloque F): el logístico manda al almacén los productos
 * de una orden ENVIADA, con la guía (serie, número, fecha). El PDF de la
 * guía va por correo al «correo de guías» del almacén y no se guarda.
 *
 * Si el requerimiento genera la orden «después de recibir», nace sin orden:
 * de lo que atendió un proveedor (requerimiento_envio), con el precio
 * acordado en cada producto, su moneda y si incluye IGV.
 *
 * Estados: borrador (el logístico lo arma; se puede borrar) → en_ruta (el
 * almacén ya lo ve) → anulado (solo si el almacén no recibió nada).
 */
class EnvioAlmacen extends Model
{
    use PerteneceAEmpresa;

    public const BORRADOR = 'borrador';

    public const EN_RUTA = 'en_ruta';

    public const ANULADO = 'anulado';

    public const ESTADOS = [
        self::BORRADOR => 'Por enviar',
        self::EN_RUTA => 'En ruta',
        self::ANULADO => 'Anulado',
    ];

    protected $table = 'envios_almacen';

    /** Lo demás (empresa, orden, almacén, estado, correo) lo fija el sistema. */
    protected $fillable = ['guia_serie', 'guia_numero', 'guia_fecha'];

    protected $attributes = ['estado' => self::BORRADOR];

    protected function casts(): array
    {
        return [
            'guia_fecha' => 'date:Y-m-d',
            'incluye_igv' => 'boolean',
            'enviado_en' => 'datetime',
            'correo_enviado_en' => 'datetime',
            'anulado_en' => 'datetime',
        ];
    }

    public function orden(): BelongsTo
    {
        return $this->belongsTo(Orden::class);
    }

    /** Nació sin orden (se hace con lo recibido conforme: ver ordenesGeneradas). */
    public function sinOrden(): bool
    {
        return $this->orden_id === null;
    }

    /** Órdenes no anuladas hechas con lo que se recibió de esta guía. */
    public function ordenesGeneradas(): HasMany
    {
        return $this->hasMany(Orden::class)->where('estado', '<>', Orden::ANULADA)->orderBy('id');
    }

    /** «OC 00001-2026»: la orden con que nació o las que se hicieron con lo recibido. */
    public function numeroOrden(): ?string
    {
        return ($this->orden ? collect([$this->orden]) : $this->ordenesGeneradas)->map(fn (Orden $o) => $o->numeroConTipo())->implode(', ') ?: null;
    }

    /** El proveedor y sus productos en el requerimiento (solo si nació sin orden). */
    public function requerimientoEnvio(): BelongsTo
    {
        return $this->belongsTo(RequerimientoEnvio::class);
    }

    public function moneda(): BelongsTo
    {
        return $this->belongsTo(Moneda::class);
    }

    public function requerimiento(): BelongsTo
    {
        return $this->belongsTo(Requerimiento::class);
    }

    public function proveedor(): BelongsTo
    {
        return $this->belongsTo(Proveedor::class);
    }

    public function almacen(): BelongsTo
    {
        return $this->belongsTo(Almacen::class);
    }

    /** Logístico que lo armó. */
    public function logistico(): BelongsTo
    {
        return $this->belongsTo(Empleado::class, 'empleado_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(EnvioAlmacenItem::class)->orderBy('item');
    }

    /** «E001-22». */
    public function getGuiaAttribute(): ?string
    {
        return $this->guia_serie === null ? null : $this->guia_serie.'-'.$this->guia_numero;
    }

    public function editable(): bool
    {
        return $this->estado === self::BORRADOR;
    }

    /** Cantidad de un producto de la orden ya mandada al almacén (envíos no anulados, sin contar uno). */
    public static function cantidadEnviada(int $ordenItemId, ?int $exceptoEnvioId = null): float
    {
        return round((float) EnvioAlmacenItem::where('orden_item_id', $ordenItemId)
            ->whereHas('envio', fn ($q) => $q->where('estado', '<>', self::ANULADO)
                ->when($exceptoEnvioId, fn ($q) => $q->whereKeyNot($exceptoEnvioId)))
            ->sum('cantidad'), 3);
    }

    /** Lo que falta mandar al almacén de un producto de la orden. */
    public static function pendienteDe(OrdenItem $ordenItem, ?int $exceptoEnvioId = null): float
    {
        return max(0.0, round((float) $ordenItem->cantidad - static::cantidadEnviada($ordenItem->id, $exceptoEnvioId), 3));
    }

    /**
     * Pasa a «en ruta» (el logístico mandó la guía al almacén). Guarda el
     * envío y sus productos. Llamar dentro de una transacción.
     */
    public function marcarEnRuta(string $archivo, ?string $correoDestino): void
    {
        if ($this->estado !== self::BORRADOR) {
            throw new LogicException('Solo se envía al almacén un envío por enviar.');
        }
        if ($this->guia_serie === null || $this->guia_numero === null || $this->guia_fecha === null) {
            throw new LogicException('Falta la guía (serie, número y fecha).');
        }
        if (! $this->items()->exists()) {
            throw new LogicException('El envío no tiene productos.');
        }
        $this->forceFill(['estado' => self::EN_RUTA, 'enviado_en' => now(), 'archivo' => $archivo, 'correo_destino' => $correoDestino])->save();
        $this->items()->update(['estado' => EnvioAlmacenItem::EN_RUTA]);
    }

    /** Se puede anular si está en ruta y el almacén no recibió ningún producto. */
    public function anulable(): bool
    {
        return $this->estado === self::EN_RUTA
            && ! $this->items()->where('estado', '<>', EnvioAlmacenItem::EN_RUTA)->exists();
    }

    /** Anula el envío (los productos se pueden volver a mandar). Guarda. */
    public function anular(string $motivo): void
    {
        if (! $this->anulable()) {
            throw new LogicException('Solo se anula un envío en ruta que el almacén todavía no recibió.');
        }
        $this->forceFill(['estado' => self::ANULADO, 'anulado_en' => now(), 'motivo_anulacion' => $motivo])->save();
        $this->items()->update(['estado' => EnvioAlmacenItem::ANULADO]);
    }
}
