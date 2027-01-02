<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Link que crea Recursos Humanos para que los trabajadores de UN proyecto se
 * registren. Puede ser para varios o de UN trabajador de la lista
 * (trabajador_id). No vence: RRHH lo desactiva o
 * lo elimina (las cuentas que ya se registraron con él se quedan).
 */
class EnlaceTrabajador extends Model
{
    use PerteneceAEmpresa;

    protected $table = 'enlaces_trabajador';

    protected $fillable = ['nombre', 'activo'];

    protected $attributes = ['activo' => true];

    protected $hidden = ['token'];

    protected function casts(): array
    {
        return ['activo' => 'boolean'];
    }

    /**
     * $regimen: el régimen con que quedan los trabajadores que entran por este link (o null).
     * $trabajadorId: si es el link de un trabajador de la lista.
     */
    public static function crear(Proyecto $proyecto, ?string $nombre, ?CuentaEmpleado $cuenta, ?string $creadoNombre, ?string $regimen = null, ?int $trabajadorId = null): static
    {
        abort_if($regimen !== null && ! isset(FichaTrabajador::REGIMENES[$regimen]), 422, 'El régimen no es válido.');
        $e = new static(['nombre' => $nombre]);
        $e->regimen = $regimen;
        $e->trabajador_id = $trabajadorId;
        $e->empresa_id = $proyecto->empresa_id;
        $e->proyecto_id = $proyecto->id;
        $e->cuenta_empleado_id = $cuenta?->id;
        $e->creado_nombre = $creadoNombre;
        $e->token = Str::random(48);
        $e->save();

        return $e;
    }

    /** El link activo con ese token (de una empresa activa), o null. */
    public static function usable(string $token): ?static
    {
        if (strlen($token) > 64) {
            return null;
        }

        return static::where('token', $token)->where('activo', true)
            ->whereHas('empresa', fn ($q) => $q->where('activo', true))
            ->first();
    }

    public function url(): string
    {
        return rtrim(config('app.frontend_url'), '/').'/registro-trabajador/'.$this->token;
    }

    public function proyecto(): BelongsTo
    {
        return $this->belongsTo(Proyecto::class);
    }

    /**
     * Trabajadores activos de la lista que todavía no tienen cuenta (ni
     * registro por revisar), y qué les falta. La cuenta se busca por el DNI.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public static function faltan(Proyecto $lista): Collection
    {
        $trabajadores = Trabajador::where('proyecto_id', $lista->id)->where('activo', true)->orderBy('codigo')->get();
        $cuentas = CuentaTrabajador::where('empresa_id', $lista->empresa_id)
            ->whereIn('numero_documento', $trabajadores->pluck('dni')->filter())->pluck('estado', 'numero_documento');
        $enlaces = self::where('proyecto_id', $lista->id)->where('activo', true)->whereNotNull('trabajador_id')
            ->withCount('cuentas')->orderBy('id')->get()->keyBy('trabajador_id');

        return $trabajadores->filter(fn (Trabajador $t) => in_array($cuentas[$t->dni ?? ''] ?? null, [null, 'rechazado'], true))
            ->map(function (Trabajador $t) use ($cuentas, $enlaces) {
                $e = $enlaces[$t->id] ?? null;

                return [
                    'trabajador_id' => $t->id,
                    'codigo' => $t->codigo,
                    'nombre_completo' => $t->nombre_completo,
                    'dni' => $t->dni,
                    'cargo' => $t->cargo,
                    'regimen' => $t->regimen,
                    'url' => $e?->url(),
                    'falta' => match (true) {
                        ! $t->dni => 'dni',
                        ! $e => 'link',
                        isset($cuentas[$t->dni]) => 'rechazado',
                        $e->cuentas_count > 0 => 'otro_dni', // alguien se registró con su link, pero no con su DNI
                        default => 'registro',
                    },
                ];
            })
            ->sortBy(fn ($f) => $f['falta'] === 'link' ? 0 : ($f['falta'] === 'dni' ? 1 : 2))->values();
    }

    public function cuentas(): HasMany
    {
        return $this->hasMany(CuentaTrabajador::class);
    }
}
