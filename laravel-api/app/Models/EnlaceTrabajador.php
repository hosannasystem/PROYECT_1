<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * Link que crea Recursos Humanos para que los trabajadores de UN proyecto se
 * registren (un mismo link sirve para muchos). No vence: RRHH lo desactiva o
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

    /** $regimen: el régimen con que quedan los trabajadores que entran por este link (o null). */
    public static function crear(Proyecto $proyecto, ?string $nombre, ?CuentaEmpleado $cuenta, ?string $creadoNombre, ?string $regimen = null): static
    {
        abort_if($regimen !== null && ! isset(FichaTrabajador::REGIMENES[$regimen]), 422, 'El régimen no es válido.');
        $e = new static(['nombre' => $nombre]);
        $e->regimen = $regimen;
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

    public function cuentas(): HasMany
    {
        return $this->hasMany(CuentaTrabajador::class);
    }
}
