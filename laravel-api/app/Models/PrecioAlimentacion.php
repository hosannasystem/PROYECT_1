<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Lo que cobra un proveedor por cada plato en una obra, desde un día. En soles. */
class PrecioAlimentacion extends Model
{
    use PerteneceAEmpresa;

    protected $table = 'precios_alimentacion';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['desde' => 'date:Y-m-d', 'desayuno' => 'decimal:2', 'almuerzo' => 'decimal:2', 'cena' => 'decimal:2', 'incluye_igv' => 'boolean', 'igv_pct' => 'decimal:2'];
    }

    public function proyecto(): BelongsTo
    {
        return $this->belongsTo(Proyecto::class);
    }

    public function proveedor(): BelongsTo
    {
        return $this->belongsTo(Proveedor::class);
    }
}
