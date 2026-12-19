<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** Una fila del Excel de inventario inicial (ver InventarioAlmacen). */
class InventarioAlmacenItem extends Model
{
    public const ESTADOS_MATERIAL = ['nuevo' => 'NUEVO', 'usado' => 'USADO', 'seminuevo' => 'SEMINUEVO'];

    public const CONDICIONES = ['operativo' => 'OPERATIVO', 'inoperativo' => 'INOPERATIVO', 'malogrado' => 'MALOGRADO'];

    protected $table = 'inventario_almacen_items';

    /** Todo lo fija el sistema. */
    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'cantidad' => 'decimal:3',
            'vigente' => 'boolean',
        ];
    }

    public function inventario(): BelongsTo
    {
        return $this->belongsTo(InventarioAlmacen::class, 'inventario_almacen_id');
    }

    public function unidadMedida(): BelongsTo
    {
        return $this->belongsTo(UnidadMedida::class);
    }

    /** Su entrada al stock. */
    public function movimiento(): HasOne
    {
        return $this->hasOne(MovimientoAlmacen::class, 'inventario_item_id');
    }
}
