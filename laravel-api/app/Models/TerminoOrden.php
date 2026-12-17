<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un punto de los términos y condiciones de un tipo de orden (1. ADJUNTAR
 * GUÍA, 2. ...). Cada tipo de orden tiene su lista; la escribe el
 * logístico. Al generar una orden se copian (si luego cambian, las órdenes
 * ya hechas no cambian).
 */
class TerminoOrden extends Model
{
    use PerteneceAEmpresa;

    protected $table = 'terminos_orden';

    /** Todo lo fija el sistema. */
    protected $fillable = [];

    protected function casts(): array
    {
        return ['tipo_orden_id' => 'integer', 'item' => 'integer'];
    }

    public function tipoOrden(): BelongsTo
    {
        return $this->belongsTo(TipoOrden::class);
    }

    /** Textos de un tipo de orden, en orden. */
    public static function textosDe(int $tipoOrdenId): array
    {
        return static::where('tipo_orden_id', $tipoOrdenId)->orderBy('item')->pluck('texto')->all();
    }
}
