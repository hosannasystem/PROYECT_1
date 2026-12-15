<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use DomainException;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\HasApiTokens;

/**
 * Cuenta con la que un empleado entra al sistema (actor «empleado»,
 * guard `sanctum_empleado`): correo + clave. Una por persona; puede
 * estar unida a varios registros de empleado (los lugares donde trabaja)
 * siempre que tengan el mismo correo y sean de la misma empresa.
 *
 * El gerente la da desde la lista de empleados. La clave inicial es
 * temporal: se muestra una sola vez y el empleado debe cambiarla al
 * entrar.
 */
class CuentaEmpleado extends Authenticatable
{
    use HasApiTokens, PerteneceAEmpresa;

    protected $table = 'cuentas_empleado';

    /** Todo lo fija el sistema; nada viene directo de un formulario. */
    protected $fillable = [];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'debe_cambiar_password' => 'boolean',
        ];
    }

    /** Registros de empleado (lugares de trabajo) que usan esta cuenta. */
    public function empleados(): HasMany
    {
        return $this->hasMany(Empleado::class);
    }

    /** Lugares de trabajo ACTIVOS de esta cuenta (los únicos que le dan entrada). */
    public function empleadosActivos(): HasMany
    {
        return $this->empleados()->where('activo', true);
    }

    /**
     * Por qué no puede entrar (o null si puede): sin ningún lugar activo
     * (renunció en todos o le quitaron el acceso) o empresa desactivada.
     */
    public function motivoBloqueo(): ?string
    {
        if (! $this->empresa?->activo) {
            return 'Tu empresa está desactivada. Comunícate con tu empresa.';
        }
        if (! $this->empleadosActivos()->exists()) {
            return 'Tu acceso al sistema no está activo. Comunícate con el gerente de tu empresa.';
        }

        return null;
    }

    /**
     * Lo que el sistema necesita saber del empleado que entró: su nombre,
     * su empresa, sus lugares de trabajo activos (con área) y los módulos
     * que puede usar (los que tienen marcados sus áreas).
     */
    public function perfil(): array
    {
        $empleados = $this->empleadosActivos()
            ->with(['area:id,nombre,modulos', 'proyecto:id,codigo,nombre,estado,proyecto_padre_id', 'proyecto.padre:id,codigo'])
            ->orderBy('proyecto_id')
            ->orderBy('id')
            ->get();
        $empresa = $this->empresa;

        $lugares = $empleados->map(fn (Empleado $e) => [
            'empleado_id' => $e->id,
            'corporativo' => $e->esCorporativo(),
            'proyecto' => $e->proyecto ? [
                'id' => $e->proyecto->id,
                'codigo' => $e->proyecto->codigo,
                'nombre' => $e->proyecto->nombre,
                'estado_texto' => $e->proyecto->estado_texto,
                'es_adicional' => $e->proyecto->esAdicional(),
                'padre_codigo' => $e->proyecto->padre?->codigo,
            ] : null,
            'area' => $e->area?->nombre,
            'modulos' => $e->area?->modulos ?? [],
        ])->values();

        $modulos = collect(Area::MODULOS)
            ->filter(fn ($texto, $clave) => $lugares->contains(fn ($l) => in_array($clave, $l['modulos'], true)))
            ->map(fn ($texto, $clave) => ['valor' => $clave, 'texto' => $texto])
            ->values();

        return [
            'id' => $this->id,
            'email' => $this->email,
            'debe_cambiar_password' => $this->debe_cambiar_password,
            // El nombre del registro más reciente (por si se corrigió).
            'nombre_completo' => $empleados->sortByDesc('id')->first()?->nombre_completo ?? $this->email,
            'empresa' => $empresa ? [
                'razon_social' => $empresa->razon_social,
                'logo_url' => $empresa->logo_url,
            ] : null,
            'lugares' => $lugares,
            'modulos' => $modulos,
        ];
    }

    /**
     * Da acceso al sistema a un empleado:
     * - si ya hay una cuenta de su empresa con su correo (trabaja en otro
     *   lugar), lo une a esa cuenta: misma clave, ve los dos lugares;
     * - si no, crea la cuenta con una clave temporal.
     * Devuelve [cuenta, clave temporal en texto plano o null si se usó una
     * cuenta que ya existía]. La clave solo se puede mostrar en ese momento.
     *
     * @return array{0: CuentaEmpleado, 1: ?string}
     */
    public static function darAccesoA(Empleado $empleado): array
    {
        $correo = mb_strtolower(trim((string) $empleado->email));

        return DB::transaction(function () use ($empleado, $correo) {
            $cuenta = static::where('email', $correo)->lockForUpdate()->first();

            if ($cuenta && $cuenta->empresa_id !== $empleado->empresa_id) {
                throw new DomainException("El correo {$correo} ya lo usa una cuenta de otra empresa. Registra otro correo para este empleado.");
            }

            $clave = null;
            if (! $cuenta) {
                $clave = Str::password(10, symbols: false);
                $cuenta = new static;
                $cuenta->empresa_id = $empleado->empresa_id;
                $cuenta->email = $correo;
                $cuenta->password = $clave;
                $cuenta->debe_cambiar_password = true;
                $cuenta->save();
            }

            $empleado->cuenta_empleado_id = $cuenta->id;
            $empleado->save();

            return [$cuenta, $clave];
        });
    }

    /** Nueva clave temporal (olvido, o no se guardó la primera). Cierra sus sesiones. */
    public function restablecerClave(): string
    {
        $clave = Str::password(10, symbols: false);

        DB::transaction(function () use ($clave) {
            $this->password = $clave;
            $this->debe_cambiar_password = true;
            $this->save();
            $this->tokens()->delete();
        });

        return $clave;
    }

    /**
     * Quita el acceso de un registro de empleado. Si la cuenta ya no
     * queda unida a ningún lugar, se elimina (y se cierran sus sesiones).
     */
    public static function quitarAccesoA(Empleado $empleado): void
    {
        DB::transaction(function () use ($empleado) {
            $cuenta = $empleado->cuenta;
            $empleado->cuenta_empleado_id = null;
            $empleado->save();

            if ($cuenta && ! $cuenta->empleados()->exists()) {
                $cuenta->tokens()->delete();
                $cuenta->delete();
            }
        });
    }
}
