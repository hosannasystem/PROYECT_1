<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Quién aprueba los requerimientos, en orden (1 a 3 niveles). Lo configura
 * el gerente:
 * - ámbito «corporativo»: uno para la oficina central;
 * - ámbito «proyecto» sin proyecto: el general de todos los proyectos;
 * - ámbito «proyecto» con proyecto: uno distinto solo para ese proyecto.
 */
class FlujoAprobacion extends Model
{
    use PerteneceAEmpresa;

    protected $table = 'flujos_aprobacion';

    public const AMBITO_CORPORATIVO = 'corporativo';

    public const AMBITO_PROYECTO = 'proyecto';

    public const MAXIMO_NIVELES = 3;

    /** empresa_id, ambito y proyecto_id los fija el sistema. */
    protected $fillable = [];

    protected function casts(): array
    {
        return ['proyecto_id' => 'integer'];
    }

    public function proyecto(): BelongsTo
    {
        return $this->belongsTo(Proyecto::class);
    }

    public function niveles(): HasMany
    {
        return $this->hasMany(FlujoAprobacionNivel::class)->orderBy('nivel');
    }

    /**
     * El flujo que toca a un requerimiento: si es de proyecto, primero el
     * de ese proyecto y si no hay, el general. null = no hay flujo.
     */
    public static function paraRequerimiento(int $empresaId, ?int $proyectoId): ?self
    {
        if ($proyectoId === null) {
            return static::where('empresa_id', $empresaId)
                ->where('ambito', self::AMBITO_CORPORATIVO)->first();
        }

        return static::where('empresa_id', $empresaId)->where('ambito', self::AMBITO_PROYECTO)
            ->where('proyecto_id', $proyectoId)->first()
            ?? static::where('empresa_id', $empresaId)->where('ambito', self::AMBITO_PROYECTO)
                ->whereNull('proyecto_id')->first();
    }
}
