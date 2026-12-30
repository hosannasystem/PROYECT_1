<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use App\Services\AprobacionPrecios;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Quién elabora y quién aprueba la valorización a proveedores de un proyecto.
 * El gerente elige de A a E. Un adicional sin opción propia usa la de su
 * proyecto principal.
 */
class ValorizacionProveedorFlujo extends Model
{
    use PerteneceAEmpresa;

    public const LOGISTICO = 'logistico';

    public const CONTROL_PROYECTO = 'control_proyecto';

    public const ADMINISTRADOR = 'administrador';

    public const GERENTE = 'gerente';

    /** Quién elabora y quiénes aprueban, en orden (hoja del usuario). */
    public const OPCIONES = [
        'A' => ['elabora' => self::LOGISTICO, 'aprueban' => [self::ADMINISTRADOR, self::GERENTE]],
        'B' => ['elabora' => self::LOGISTICO, 'aprueban' => [self::GERENTE]],
        'C' => ['elabora' => self::CONTROL_PROYECTO, 'aprueban' => [self::ADMINISTRADOR, self::GERENTE]],
        'D' => ['elabora' => self::ADMINISTRADOR, 'aprueban' => [self::GERENTE]],
        'E' => ['elabora' => self::CONTROL_PROYECTO, 'aprueban' => [self::ADMINISTRADOR]],
    ];

    public const NOMBRES = [
        self::LOGISTICO => 'Logístico',
        self::CONTROL_PROYECTO => 'Control de proyecto',
        self::ADMINISTRADOR => 'Administrador corporativo',
        self::GERENTE => 'Gerente',
    ];

    /** Todo lo fija configurar(). */
    protected $fillable = [];

    /** Opción que se usa en el proyecto (la suya o la del principal), o null si nadie la eligió. */
    public static function opcionDe(Proyecto $proyecto): ?string
    {
        $opciones = self::whereIn('proyecto_id', array_filter([$proyecto->id, $proyecto->proyecto_padre_id]))->pluck('opcion', 'proyecto_id');

        return $opciones[$proyecto->id] ?? $opciones[$proyecto->proyecto_padre_id] ?? null;
    }

    /** @return Collection<int, string> nombres de quienes hoy cumplen ese papel en el proyecto, con acceso al sistema */
    public static function personas(string $papel, Proyecto $proyecto): Collection
    {
        if ($papel === self::GERENTE) {
            return User::role(User::ROL_GERENTE)->where('empresa_id', $proyecto->empresa_id)->where('activo', true)->orderBy('name')->pluck('name')->unique()->values();
        }

        return self::empleados($papel, $proyecto)->orderBy('nombre_completo')->pluck('nombre_completo')->unique()->values();
    }

    /** Empleados que hoy cumplen ese papel (todos menos el gerente, que es usuario del staff). */
    public static function empleados(string $papel, Proyecto $proyecto): Builder
    {
        $empleados = $papel === self::ADMINISTRADOR
            ? AprobacionPrecios::administradoresCorporativos($proyecto->empresa_id)
            : Empleado::where('empresa_id', $proyecto->empresa_id)->where('activo', true)->whereNotNull('cuenta_empleado_id')
                // El logístico y el Control de proyecto corporativos atienden todos los proyectos.
                ->when($papel === self::LOGISTICO,
                    fn ($q) => $q->whereHas('area', fn ($a) => $a->where('tipo', Area::TIPO_CORPORATIVO)->whereJsonContains('modulos', 'logistica')),
                    fn ($q) => $q->where(fn ($p) => $p->whereNull('proyecto_id')->orWhereIn('proyecto_id', array_filter([$proyecto->id, $proyecto->proyecto_padre_id])))
                        ->whereHas('area', fn ($a) => $a->whereJsonContains('modulos', Area::MODULO_CONTROL_PROYECTO)));

        return $empleados->where('digitador', false);
    }

    /** Guarda la opción del proyecto. Null solo en un adicional: vuelve a usar la de su principal. */
    public static function configurar(User $gerente, Proyecto $proyecto, ?string $opcion): void
    {
        if ($opcion === null) {
            if (! $proyecto->esAdicional()) {
                throw ValidationException::withMessages(['opcion' => 'Elige una opción, de la A a la E.']);
            }
            self::where('proyecto_id', $proyecto->id)->delete();

            return;
        }
        if (! isset(self::OPCIONES[$opcion])) {
            throw ValidationException::withMessages(['opcion' => 'Esa opción no existe.']);
        }
        $flujo = self::where('proyecto_id', $proyecto->id)->first() ?? new self;
        $flujo->empresa_id = $proyecto->empresa_id;
        $flujo->proyecto_id = $proyecto->id;
        $flujo->opcion = $opcion;
        $flujo->actualizado_por = $gerente->id;
        $flujo->actualizado_nombre = $gerente->name;
        $flujo->save();
    }
}
