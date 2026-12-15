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
