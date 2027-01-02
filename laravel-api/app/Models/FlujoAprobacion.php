<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * Quién aprueba los requerimientos, en orden (1 a 3 niveles). Lo configura
 * el gerente:
 * - ámbito «corporativo»: lo que piden las áreas de la oficina central,
 *   también cuando piden para una obra;
 * - ámbito «proyecto» sin proyecto: lo que piden las áreas de una obra (el
 *   general de todos los proyectos);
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
     * Flujos con los que empieza cada empresa (el gerente los cambia):
     * corporativos → aprueba el gerente; proyectos → el Residente de obra.
     * No pisa los que ya existen.
     */
    public static function crearIniciales(int $empresaId): void
    {
        $iniciales = [
            self::AMBITO_CORPORATIVO => [Area::TIPO_CORPORATIVO, Area::GERENTE_GENERAL],
            self::AMBITO_PROYECTO => [Area::TIPO_PROYECTO, 'Residente de obra'],
        ];
        foreach ($iniciales as $ambito => [$tipoArea, $nombreArea]) {
            $existe = static::where('empresa_id', $empresaId)->where('ambito', $ambito)->whereNull('proyecto_id')->exists();
            $area = Area::where('empresa_id', $empresaId)->where('tipo', $tipoArea)->where('nombre', $nombreArea)->first();
            if (! $existe && $area) {
                $flujo = new static;
                $flujo->empresa_id = $empresaId;
                $flujo->ambito = $ambito;
                $flujo->save();
                $flujo->niveles()->create(['nivel' => 1, 'area_id' => $area->id]);
            }
        }
    }

    /**
     * Las áreas que aprueban lo que se pide desde ese lugar, en orden. Manda
     * quién pide, no para dónde: el Residente solo aprueba lo de las áreas de
     * su obra. Alimentación y hospedaje (tipos restringidos), y lo que pide el
     * propio gerente, los aprueba siempre el gerente general. Vacío = falta
     * configurarlo.
     *
     * @return Collection<int, Area>
     */
    public static function areasDe(int $empresaId, Empleado $lugar, bool $restringido): Collection
    {
        return $restringido || $lugar->gerente
            ? Area::where('empresa_id', $empresaId)->where('del_sistema', true)->where('nombre', Area::GERENTE_GENERAL)->get()->toBase()
            : (static::paraRequerimiento($empresaId, $lugar->proyecto_id)?->niveles()->with('area')->get()->toBase()->pluck('area') ?? collect());
    }

    /**
     * El flujo que toca según la obra donde trabaja quien pide (null = la
     * oficina central): primero el de ese proyecto y si no hay, el general.
     * Devuelve null si no hay flujo.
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
