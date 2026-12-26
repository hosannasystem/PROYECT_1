<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use App\Services\AccesoTareo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * Quién aprueba los partes diarios y las hojas de parada de los equipos de
 * un proyecto. El gerente elige A, B o C según el tamaño del proyecto; el
 * parte siempre lo realiza el operador. Un adicional sin opción propia usa
 * la de su proyecto principal.
 */
class EquipoFlujo extends Model
{
    use PerteneceAEmpresa;

    public const PRODUCCION = 'produccion';

    public const RESIDENTE = 'residente';

    public const CONTROLADOR = 'controlador';

    /** Quién aprueba, en orden, en cada opción (hoja del gerente). */
    public const OPCIONES = [
        'A' => [self::PRODUCCION],
        'B' => [self::PRODUCCION, self::RESIDENTE],
        'C' => [self::CONTROLADOR, self::RESIDENTE],
    ];

    public const APRUEBAN = [
        self::PRODUCCION => 'Producción',
        self::RESIDENTE => 'Residente de obra',
        self::CONTROLADOR => 'Controlador de equipos',
    ];

    /** Todo lo fija configurar(). */
    protected $fillable = [];

    /** Opción que se usa en el proyecto (la suya o la del principal), o null si nadie la eligió. */
    public static function opcionDe(Proyecto $proyecto): ?string
    {
        $opciones = self::whereIn('proyecto_id', array_filter([$proyecto->id, $proyecto->proyecto_padre_id]))->pluck('opcion', 'proyecto_id');

        return $opciones[$proyecto->id] ?? $opciones[$proyecto->proyecto_padre_id] ?? null;
    }

    /** @return list<string> quiénes aprueban, en orden (vacío si no está configurado) */
    public static function pasos(Proyecto $proyecto): array
    {
        return self::OPCIONES[self::opcionDe($proyecto)] ?? [];
    }

    /**
     * Quiénes pueden aprobar ese paso en ese proyecto: empleados activos, con
     * acceso al sistema y que no son digitadores, del proyecto o de su
     * principal.
     */
    public static function aprobadores(string $paso, Proyecto $proyecto): Builder
    {
        return Empleado::where('empresa_id', $proyecto->empresa_id)
            ->whereIn('proyecto_id', array_filter([$proyecto->id, $proyecto->proyecto_padre_id]))
            ->where('activo', true)->where('digitador', false)->whereNotNull('cuenta_empleado_id')
            ->whereHas('area', fn ($q) => $q->where('tipo', Area::TIPO_PROYECTO)->where(fn ($a) => match ($paso) {
                self::PRODUCCION => $a->where('nombre', AccesoTareo::AREA_PRODUCCION),
                self::RESIDENTE => $a->where('nombre', AccesoTareo::AREA_RESIDENTE),
                self::CONTROLADOR => $a->whereJsonContains('modulos', Area::MODULO_CONTROLADOR),
            }));
    }

    /** Guarda la opción del proyecto. Null solo en un adicional: vuelve a usar la de su principal. */
    public static function configurar(User $gerente, Proyecto $proyecto, ?string $opcion): void
    {
        if ($opcion === null) {
            if (! $proyecto->esAdicional()) {
                throw ValidationException::withMessages(['opcion' => 'Elige la opción A, B o C.']);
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
