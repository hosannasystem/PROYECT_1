<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Responsable de una parte de un ítem de un vale RETORNABLE: cuánto se lleva
 * y cuánto ya recibió del almacén. Es un trabajador de obra (trabajador_id) o
 * alguien del staff (empleado_id), nunca los dos. trabajador_codigo y
 * trabajador_nombre son la copia de quien sea (el código del staff es su DNI).
 */
class ValeSalidaResponsable extends Model
{
    protected $table = 'vale_salida_responsables';

    protected $fillable = [];

    protected function casts(): array
    {
        return ['cantidad' => 'decimal:3', 'cantidad_entregada' => 'decimal:3'];
    }

    public function valeItem(): BelongsTo
    {
        return $this->belongsTo(ValeSalidaItem::class, 'vale_salida_item_id');
    }

    public function trabajador(): BelongsTo
    {
        return $this->belongsTo(Trabajador::class);
    }

    public function empleado(): BelongsTo
    {
        return $this->belongsTo(Empleado::class);
    }

    public function esStaff(): bool
    {
        return $this->empleado_id !== null;
    }

    /** Cómo se le nombra en los avisos: el trabajador por su código y el staff por su nombre. */
    public function etiqueta(): string
    {
        return $this->esStaff() ? $this->trabajador_nombre : $this->trabajador_codigo;
    }

    public function entregas(): HasMany
    {
        return $this->hasMany(ValeDespachoResponsable::class, 'vale_salida_responsable_id');
    }

    public function pendiente(): float
    {
        return round((float) $this->cantidad - (float) $this->cantidad_entregada, 3);
    }
}
