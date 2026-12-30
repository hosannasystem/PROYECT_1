<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Operador de un equipo en un turno, desde y hasta cuándo (sin hasta = sigue). Reglas en OperadoresEquipos. */
class EquipoAsignacion extends Model
{
    use PerteneceAEmpresa;

    public const TURNOS = ['dia' => 'DÍA', 'noche' => 'NOCHE'];

    protected $table = 'equipo_asignaciones';

    protected $fillable = [];

    protected function casts(): array
    {
        return ['desde' => 'date:Y-m-d', 'hasta' => 'date:Y-m-d'];
    }

    public function equipo(): BelongsTo
    {
        return $this->belongsTo(Equipo::class);
    }

    public function trabajador(): BelongsTo
    {
        return $this->belongsTo(Trabajador::class);
    }

    public function recepciones(): HasMany
    {
        return $this->hasMany(EquipoRecepcion::class)->orderBy('id');
    }

    public function frentes(): HasMany
    {
        return $this->hasMany(EquipoAsignacionFrente::class)->orderBy('desde')->orderBy('id');
    }

    /** Las que valían ese día (Y-m-d). */
    public function scopeVigentesEn(Builder $q, string $fecha): Builder
    {
        return $q->where('desde', '<=', $fecha)->where(fn ($h) => $h->whereNull('hasta')->orWhere('hasta', '>=', $fecha));
    }

    /** Las del trabajador que entró al sistema (por su DNI, en cualquiera de sus obras). */
    public function scopeDeCuenta(Builder $q, CuentaTrabajador $cuenta): Builder
    {
        return $q->where('empresa_id', $cuenta->empresa_id)
            ->whereHas('trabajador', fn ($t) => $t->where('dni', $cuenta->numero_documento));
    }
}
