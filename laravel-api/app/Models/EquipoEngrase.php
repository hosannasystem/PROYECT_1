<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Hoja de puntos de engrase de un equipo en una fecha. Reglas en EngrasesEquipos. */
class EquipoEngrase extends Model
{
    use PerteneceAEmpresa;

    protected $fillable = [];

    protected function casts(): array
    {
        return ['fecha' => 'date:Y-m-d', 'aprobado_en' => 'datetime', 'version' => 'integer'];
    }

    public function proyecto(): BelongsTo
    {
        return $this->belongsTo(Proyecto::class);
    }

    public function equipo(): BelongsTo
    {
        return $this->belongsTo(Equipo::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(EquipoEngraseItem::class)->orderBy('orden');
    }
}
