<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Ítem de un vale de salida: sale de una fila del stock (material, unidad,
 * área, ubicación, código de inventario), con el ítem del requerimiento del
 * área (si la fila es de un área) y la partida del presupuesto.
 */
class ValeSalidaItem extends Model
{
    protected $table = 'vale_salida_items';

    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'item' => 'integer',
            'cantidad' => 'decimal:3',
            'cantidad_entregada' => 'decimal:3',
        ];
    }

    public function vale(): BelongsTo
    {
        return $this->belongsTo(ValeSalida::class, 'vale_salida_id');
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }

    public function unidadMedida(): BelongsTo
    {
        return $this->belongsTo(UnidadMedida::class);
    }

    public function stockArea(): BelongsTo
    {
        return $this->belongsTo(Area::class, 'stock_area_id');
    }

    public function requerimientoItem(): BelongsTo
    {
        return $this->belongsTo(RequerimientoItem::class);
    }

    public function partida(): BelongsTo
    {
        return $this->belongsTo(PresupuestoPartida::class, 'presupuesto_partida_id');
    }

    /** Trabajadores responsables (solo vale retornable). */
    public function responsables(): HasMany
    {
        return $this->hasMany(ValeSalidaResponsable::class, 'vale_salida_item_id')->orderBy('trabajador_codigo');
    }

    /** Si es una REPOSICIÓN: la fila del vale de entrada que volvió malograda. */
    public function reposicionDe(): BelongsTo
    {
        return $this->belongsTo(ValeEntradaItem::class, 'reposicion_de_id');
    }

    public function entregas(): HasMany
    {
        return $this->hasMany(ValeSalidaDespachoItem::class, 'vale_salida_item_id');
    }

    /** La fila del stock de la que sale (para MovimientoAlmacen::deFila). */
    public function clave(): array
    {
        return [
            'material_id' => $this->material_id,
            'descripcion' => $this->descripcion,
            'unidad_medida_id' => $this->unidad_medida_id,
            'area_id' => $this->stock_area_id,
            'ubicacion' => $this->ubicacion,
            'codigo_inventario' => $this->codigo_inventario,
        ];
    }

    public function pendiente(): float
    {
        return round((float) $this->cantidad - (float) $this->cantidad_entregada, 3);
    }
}
