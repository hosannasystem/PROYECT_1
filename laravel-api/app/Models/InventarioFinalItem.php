<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Una fila del inventario final: copia de una fila del stock (ver InventarioFinal). */
class InventarioFinalItem extends Model
{
    /** Estados que el almacenero puede escribir (los del inventario inicial y los del ingreso). */
    public const ESTADOS_MATERIAL = ['nuevo' => 'NUEVO', 'usado' => 'USADO', 'seminuevo' => 'SEMINUEVO', 'vencido' => 'VENCIDO', 'malogrado' => 'MALOGRADO'];

    public const CONDICIONES = InventarioAlmacenItem::CONDICIONES;

    protected $table = 'inventario_final_items';

    /** Todo lo fija el sistema. */
    protected $fillable = [];

    protected function casts(): array
    {
        return ['cantidad' => 'decimal:3'];
    }

    public function inventario(): BelongsTo
    {
        return $this->belongsTo(InventarioFinal::class, 'inventario_final_id');
    }

    public function unidadMedida(): BelongsTo
    {
        return $this->belongsTo(UnidadMedida::class);
    }
}
