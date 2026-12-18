<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

/**
 * Reingreso de un producto observado (faltó, llegó malogrado o vencido).
 * El proveedor indica la fecha de compromiso, la guía, la cantidad y sube
 * el PDF de la guía (va por correo a «Correos de recepción», no se
 * guarda); el responsable del almacén lo recibe. Puede haber varios por
 * producto, uno abierto a la vez.
 *
 * Estados: borrador (el proveedor lo edita) → en_ruta → recibido.
 */
class ReingresoAlmacen extends Model
{
    public const BORRADOR = 'borrador';

    public const EN_RUTA = 'en_ruta';

    public const RECIBIDO = 'recibido';

    public const ESTADOS = [
        self::BORRADOR => 'Por enviar',
        self::EN_RUTA => 'En ruta',
        self::RECIBIDO => 'Recibido',
    ];

    protected $table = 'reingresos_almacen';

    /** Lo que escribe el proveedor; lo demás lo fija el sistema. */
    protected $fillable = ['fecha_compromiso', 'guia', 'cantidad', 'comentario_proveedor'];

    protected $attributes = ['estado' => self::BORRADOR];

    protected function casts(): array
    {
        return [
            'numero' => 'integer',
            'fecha_compromiso' => 'date:Y-m-d',
            'cantidad' => 'decimal:3',
            'cantidad_recibida' => 'decimal:3',
            'fecha_reingreso' => 'date:Y-m-d',
            'correo_destinos' => 'array',
            'enviado_en' => 'datetime',
            'correo_enviado_en' => 'datetime',
            'recibido_en' => 'datetime',
        ];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(EnvioAlmacenItem::class, 'envio_almacen_item_id');
    }

    public function proveedor(): BelongsTo
    {
        return $this->belongsTo(Proveedor::class);
    }

    public function recibidoPor(): BelongsTo
    {
        return $this->belongsTo(Empleado::class, 'recibido_por');
    }

    public function movimiento(): HasOne
    {
        return $this->hasOne(MovimientoAlmacen::class);
    }

    public function editable(): bool
    {
        return $this->estado === self::BORRADOR;
    }

    /** El proveedor lo envía (con el nombre del PDF de la guía). Guarda el reingreso y el producto. */
    public function marcarEnviado(string $archivo): void
    {
        if ($this->estado !== self::BORRADOR) {
            throw new LogicException('Solo se envía un reingreso por enviar.');
        }
        if ($this->guia === null || $this->cantidad === null) {
            throw new LogicException('Falta la guía o la cantidad del reingreso.');
        }
        $this->forceFill(['estado' => self::EN_RUTA, 'enviado_en' => now(), 'archivo' => $archivo])->save();
        $this->item->forceFill(['estado' => EnvioAlmacenItem::REINGRESO_EN_RUTA])->save();
    }

    /**
     * El almacén recibe el reingreso: lo suma al stock y el producto queda
     * conforme (OK) u observado otra vez (FALTANTE). Guarda. Llamar dentro
     * de una transacción.
     */
    public function registrarRecepcion(array $datos, Empleado $empleado): void
    {
        if ($this->estado !== self::EN_RUTA) {
            throw new LogicException('Solo se recibe un reingreso en ruta.');
        }
        $this->forceFill([
            'cantidad_recibida' => $datos['cantidad_recibida'],
            'fecha_reingreso' => $datos['fecha_reingreso'],
            'estado_material' => $datos['estado_material'],
            'ubicacion' => $datos['ubicacion'] ?? null,
            'comentario' => $datos['comentario'] ?? null,
            'resultado' => $datos['resultado'],
            'recibido_en' => now(),
            'recibido_por' => $empleado->id,
            'estado' => self::RECIBIDO,
        ])->save();

        $item = $this->item;
        $item->forceFill(['estado' => $datos['resultado'] === EnvioAlmacenItem::OK ? EnvioAlmacenItem::CONFORME : EnvioAlmacenItem::OBSERVADO])->save();

        if ((float) $this->cantidad_recibida > 0) {
            MovimientoAlmacen::entrada($item, $item->envio->almacen_id, MovimientoAlmacen::ORIGEN_REINGRESO, $this, (float) $this->cantidad_recibida,
                $this->fecha_reingreso->toDateString(), $this->estado_material, $this->ubicacion, $empleado);
        }
    }
}
