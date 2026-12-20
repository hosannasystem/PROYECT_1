<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * De qué fila del stock de origen (área, ubicación, código de inventario)
 * sale lo enviado de un ítem del traslado, con su estado y condición.
 * Mueve el stock con una salida en el origen y, al recibirse con «agregar
 * almacén», una entrada en el destino.
 */
class TrasladoAlmacenSalida extends Model
{
    public const ESTADOS_MATERIAL = [
        'nuevo' => 'Nuevo',
        'seminuevo' => 'Seminuevo',
        'usado' => 'Usado (viejo)',
        'vencido' => 'Vencido',
        'malogrado' => 'Malogrado',
    ];

    public const CONDICIONES = [
        'operativo' => 'Operativo',
        'inoperativo' => 'Inoperativo',
        'malogrado' => 'Malogrado',
    ];

    protected $table = 'traslado_almacen_salidas';

    /** Todo lo fija el sistema. */
    protected $fillable = [];

    protected function casts(): array
    {
        return ['cantidad' => 'decimal:3', 'cantidad_recibida' => 'decimal:3'];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(TrasladoAlmacenItem::class, 'traslado_almacen_item_id');
    }

    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    public function movimientos(): HasMany
    {
        return $this->hasMany(MovimientoAlmacen::class, 'traslado_salida_id');
    }
}
