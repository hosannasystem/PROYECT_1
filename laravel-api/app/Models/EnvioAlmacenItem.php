<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Producto de un envío a almacén y su recepción (conformidad por ítem).
 *
 * Estados: por_enviar → en_ruta → conforme (OK) | observado (FALTANTE)
 * → reingreso_en_ruta (el proveedor reenvía) → conforme | observado …
 * Observado, si nació sin orden → cerrado: Logística cierra el faltante.
 */
class EnvioAlmacenItem extends Model
{
    public const POR_ENVIAR = 'por_enviar';

    public const EN_RUTA = 'en_ruta';

    public const CONFORME = 'conforme';

    public const OBSERVADO = 'observado';

    public const REINGRESO_EN_RUTA = 'reingreso_en_ruta';

    /** Lo que falta ya no llegará; a la orden entra `cierre_cantidad`. */
    public const CERRADO = 'cerrado';

    public const ANULADO = 'anulado';

    public const ESTADOS = [
        self::POR_ENVIAR => 'Por enviar',
        self::EN_RUTA => 'En ruta',
        self::CONFORME => 'Conforme',
        self::OBSERVADO => 'Observado',
        self::REINGRESO_EN_RUTA => 'Reingreso en ruta',
        self::CERRADO => 'Faltante cerrado',
        self::ANULADO => 'Anulado',
    ];

    /** Estado del material al llegar. */
    public const ESTADOS_MATERIAL = [
        'nuevo' => 'Nuevo',
        'vencido' => 'Vencido',
        'malogrado' => 'Malogrado',
    ];

    public const OK = 'ok';

    public const FALTANTE = 'faltante';

    public const RESULTADOS = [
        self::OK => 'OK',
        self::FALTANTE => 'Faltante',
    ];

    protected $table = 'envio_almacen_items';

    /** Todo lo fija el sistema. */
    protected $fillable = [];

    protected $attributes = ['estado' => self::POR_ENVIAR];

    protected function casts(): array
    {
        return [
            'item' => 'integer',
            'cantidad' => 'decimal:3',
            'cantidad_recibida' => 'decimal:3',
            'precio' => 'decimal:4',
            'fecha_ingreso' => 'date:Y-m-d',
            'recibido_en' => 'datetime',
            'cierre_cantidad' => 'decimal:3',
            'cerrado_en' => 'datetime',
        ];
    }

    public function envio(): BelongsTo
    {
        return $this->belongsTo(EnvioAlmacen::class, 'envio_almacen_id');
    }

    public function ordenItem(): BelongsTo
    {
        return $this->belongsTo(OrdenItem::class);
    }

    /** Su producto en la orden que se hizo con lo recibido (si el envío nació sin orden). */
    public function ordenItemGenerado(): HasOne
    {
        return $this->hasOne(OrdenItem::class)->where('vigente', true);
    }

    /** La orden de este producto; con $soloEnviada, nada si el proveedor todavía no la recibe. */
    public function numeroOrden(bool $soloEnviada = false): ?string
    {
        if ($this->envio->orden) {
            return $this->envio->orden->numeroConTipo(); // el envío nació de ella: el proveedor ya la tenía
        }
        $o = $this->ordenItemGenerado?->orden;

        return $o && (! $soloEnviada || $o->estado === Orden::ENVIADA) ? $o->numeroConTipo() : null;
    }

    public function requerimientoItem(): BelongsTo
    {
        return $this->belongsTo(RequerimientoItem::class);
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }

    public function unidadMedida(): BelongsTo
    {
        return $this->belongsTo(UnidadMedida::class);
    }

    public function recibidoPor(): BelongsTo
    {
        return $this->belongsTo(Empleado::class, 'recibido_por');
    }

    public function reingresos(): HasMany
    {
        return $this->hasMany(ReingresoAlmacen::class)->orderBy('numero');
    }

    /** El reingreso todavía no recibido (a lo más uno). */
    public function reingresoAbierto(): HasOne
    {
        return $this->hasOne(ReingresoAlmacen::class)->where('estado', '<>', ReingresoAlmacen::RECIBIDO);
    }

    /** Entrada al stock de la primera recepción. */
    public function movimiento(): HasOne
    {
        return $this->hasOne(MovimientoAlmacen::class);
    }

    /** Recibido en total: primera recepción + reingresos recibidos. */
    public function cantidadTotalRecibida(): float
    {
        return round((float) $this->cantidad_recibida
            + (float) $this->reingresos()->where('estado', ReingresoAlmacen::RECIBIDO)->sum('cantidad_recibida'), 3);
    }

    /**
     * Registra lo que llegó al almacén y, si llegó algo, lo suma al stock.
     * $datos: cantidad_recibida, fecha_ingreso, estado_material, ubicacion,
     * comentario, resultado (ya validados y normalizados). Guarda. Llamar
     * dentro de una transacción.
     */
    public function registrarRecepcion(array $datos, Empleado $empleado): void
    {
        if ($this->estado !== self::EN_RUTA) {
            throw new LogicException('Solo se recibe un producto en ruta.');
        }
        $this->forceFill([
            'cantidad_recibida' => $datos['cantidad_recibida'],
            'fecha_ingreso' => $datos['fecha_ingreso'],
            'estado_material' => $datos['estado_material'],
            'ubicacion' => $datos['ubicacion'] ?? null,
            'comentario' => $datos['comentario'] ?? null,
            'resultado' => $datos['resultado'],
            'recibido_en' => now(),
            'recibido_por' => $empleado->id,
            'estado' => $datos['resultado'] === self::OK ? self::CONFORME : self::OBSERVADO,
        ])->save();

        if ((float) $this->cantidad_recibida > 0) {
            MovimientoAlmacen::entrada($this, $this->envio->almacen_id, MovimientoAlmacen::ORIGEN_RECEPCION, $this, (float) $this->cantidad_recibida,
                $this->fecha_ingreso->toDateString(), $this->estado_material, $this->ubicacion, $empleado);
        }
    }

    /** Lo que entra a la orden: lo enviado, o lo que se aceptó al cerrar el faltante. */
    public function cantidadParaOrden(): string
    {
        return $this->estado === self::CERRADO ? $this->cierre_cantidad : $this->cantidad;
    }

    /** Desde cuándo se puede hacer su orden. */
    public function listoDesde(): ?Carbon
    {
        return $this->cerrado_en ?? $this->reingresos->max('recibido_en') ?? $this->recibido_en;
    }

    public function cerradoPor(): BelongsTo
    {
        return $this->belongsTo(Empleado::class, 'cerrado_por');
    }

    /** Lo que se puede aceptar al cerrar el faltante: lo recibido, sin pasar lo enviado. */
    public function maximoCierre(): float
    {
        return min($this->cantidadTotalRecibida(), (float) $this->cantidad);
    }

    /**
     * Cierra el faltante: lo que falta ya no se espera y a la orden entra
     * $cantidad. Borra el reingreso que el proveedor no llegó a enviar.
     * Guarda. Llamar dentro de una transacción.
     */
    public function cerrarFaltante(float $cantidad, string $motivo, Empleado $empleado): void
    {
        if ($this->estado !== self::OBSERVADO || ! $this->envio->sinOrden()) {
            throw new LogicException('Solo se cierra el faltante de un producto observado de una guía sin orden.');
        }
        $this->reingresoAbierto()->delete();
        $this->forceFill(['estado' => self::CERRADO, 'cierre_cantidad' => $cantidad, 'cierre_motivo' => $motivo, 'cerrado_en' => now(), 'cerrado_por' => $empleado->id])->save();
    }

    /** Abre un reingreso (borrador del proveedor) para un producto observado. Guarda. */
    public function abrirReingreso(): ReingresoAlmacen
    {
        if ($this->estado !== self::OBSERVADO) {
            throw new LogicException('Solo se reingresa un producto observado.');
        }
        if ($this->reingresoAbierto()->exists()) {
            throw new LogicException('El producto ya tiene un reingreso abierto.');
        }
        $r = new ReingresoAlmacen;
        $r->forceFill([
            'envio_almacen_item_id' => $this->id,
            'numero' => ((int) $this->reingresos()->max('numero')) + 1,
            'proveedor_id' => $this->envio->proveedor_id,
        ])->save();

        return $r;
    }
}
