<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Actividad de control (TR TRAZO Y REPLANTEO), con las fechas en que se ejecutó. */
class ControlActividad extends Model
{
    use PerteneceAEmpresa;

    protected $table = 'control_actividades';

    protected $fillable = ['control_grupo_id', 'orden', 'codigo', 'nombre'];

    protected function casts(): array
    {
        return ['marca_fecha' => 'date:Y-m-d'];
    }

    public function proyecto(): BelongsTo
    {
        return $this->belongsTo(Proyecto::class);
    }

    public function grupo(): BelongsTo
    {
        return $this->belongsTo(ControlGrupo::class, 'control_grupo_id');
    }

    public function periodos(): HasMany
    {
        return $this->hasMany(ControlActividadPeriodo::class)->orderBy('desde')->orderBy('id');
    }

    /** Las que se ejecutaban ese día (Y-m-d): son las que ofrece el parte diario de esa fecha. */
    public function scopeActivasEn(Builder $q, string $fecha): Builder
    {
        return $q->whereHas('periodos', fn ($p) => $p->where('desde', '<=', $fecha)
            ->where(fn ($h) => $h->whereNull('hasta')->orWhere('hasta', '>=', $fecha)));
    }
}
