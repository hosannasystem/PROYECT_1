<?php

namespace App\Services;

use App\Models\ControlActividad;
use App\Models\CuentaEmpleado;
use App\Models\Equipo;
use App\Models\EquipoAsignacion;
use App\Models\Proyecto;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Actividades de control de cada equipo y avance de las partidas.
 *
 * - Control de proyecto asigna a cada equipo, pesado o liviano, sus
 *   actividades. El operador ve en su parte las de su equipo vigentes ese día;
 *   si ese día no tiene ninguna, ve todas las vigentes del proyecto.
 * - Control pone cuántas horas por día le asigna al equipo en cada actividad;
 *   Producción las ve y digita las suyas para cada operador, que son las del
 *   parte diario (OperadoresEquipos::ponerHoras).
 * - Producción marca cada actividad como realizada o que falta. Es una marca
 *   por actividad (no por equipo) y no la cierra: eso lo decide Control de
 *   proyecto con «Terminar».
 */
class ActividadesEquipos
{
    public const MARCAS = ['realizado' => 'Realizado', 'falta' => 'Falta'];

    /** @return Collection<int, Proyecto> donde marca realizado o falta */
    public static function proyectosQueMarca(CuentaEmpleado $cuenta): Collection
    {
        return AccesoEquipos::proyectosDeAreas($cuenta, [AccesoTareo::AREA_PRODUCCION]);
    }

    /** Los equipos activos del proyecto con su operador de hoy y los ids de sus actividades. */
    public static function ver(Proyecto $proyecto): array
    {
        $equipos = Equipo::where('proyecto_id', $proyecto->id)->where('activo', true)->with(['dato', 'actividadesControl:id'])->orderBy('codigo')->get();
        $operadores = EquipoAsignacion::whereIn('equipo_id', $equipos->pluck('id'))->vigentesEn(ActividadesControl::hoy())
            ->with('frentes')->orderBy('turno')->orderBy('id')->get()->groupBy('equipo_id');

        return [
            'equipos' => $equipos->map(fn (Equipo $e) => [
                'id' => $e->id, 'tipo' => $e->tipo, 'codigo' => $e->codigo, 'descripcion' => PartesEquipos::nombreEquipo($e),
                'operadores' => ($operadores[$e->id] ?? collect())->map(fn ($a) => [
                    'nombre' => $a->nombre_completo, 'turno' => EquipoAsignacion::TURNOS[$a->turno],
                    // Terminada (hoy es su último día): ya no se cambia.
                    'asignacion_id' => $a->hasta ? null : $a->id,
                    'horas' => (object) $a->frentes->whereNull('hasta')->whereNotNull('control_actividad_id')->pluck('horas', 'control_actividad_id')->all(),
                ])->values(),
                'actividades' => $e->actividadesControl->pluck('id'),
                'horas_control' => (object) $e->actividadesControl->filter(fn ($a) => $a->pivot->horas !== null)->mapWithKeys(fn ($a) => [$a->id => (float) $a->pivot->horas])->all(),
            ]),
        ];
    }

    /** Agrega y quita actividades de un equipo, y pone sus horas por día ({id: horas}). Lo que no viene no se toca: otra persona pudo cambiarlo. */
    public static function asignar(CuentaEmpleado $quien, Equipo $equipo, mixed $agregar, mixed $quitar, mixed $horas = null): void
    {
        [$agregar, $quitar] = [self::ids($agregar), self::ids($quitar)];
        DB::transaction(function () use ($quien, $equipo, $agregar, $quitar, $horas) {
            Proyecto::whereKey($equipo->proyecto_id)->lockForUpdate()->first();
            if (! $equipo->refresh()->activo) {
                self::error('Este equipo está desactivado. Recarga la página.');
            }
            $actividades = ControlActividad::where('proyecto_id', $equipo->proyecto_id)->whereIn('id', $agregar)->with('periodos')->get();
            if ($actividades->count() !== count($agregar)) {
                self::error('Una de las actividades ya no existe. Recarga la página.');
            }
            $terminadas = $actividades->filter(fn ($a) => ActividadesControl::estado($a) === 'terminada');
            if ($terminadas->isNotEmpty()) {
                self::error('Ya terminó y no se puede asignar: '.$terminadas->pluck('codigo')->implode(', ').'.');
            }
            $equipo->actividadesControl()->detach(array_diff($quitar, $agregar));
            $equipo->actividadesControl()->syncWithoutDetaching(array_fill_keys(
                array_diff($agregar, $equipo->actividadesControl()->pluck('control_actividades.id')->all()),
                ['asignado_nombre' => $quien->nombreCompleto()]
            ));
            if ($horas !== null) {
                $tiene = $equipo->actividadesControl()->get()->mapWithKeys(fn ($a) => [$a->id => $a->pivot->horas]);
                // Se revisan todas juntas: entre todas no pasan de 24 por día.
                $nuevas = FrentesOperadores::leerHoras(is_array($horas) ? array_replace($tiene->all(), array_intersect_key($horas, $tiene->all())) : $horas, $tiene->keys()->all());
                foreach ($nuevas as $id => $h) {
                    if ($h !== ($tiene[$id] === null ? null : (float) $tiene[$id])) {
                        $equipo->actividadesControl()->updateExistingPivot($id, ['horas' => $h]);
                    }
                }
            }
        });
    }

    /** Producción dice si la partida ya está realizada o falta. */
    public static function marcar(CuentaEmpleado $quien, ControlActividad $actividad, mixed $marca): void
    {
        if (! is_string($marca) || ! isset(self::MARCAS[$marca])) {
            throw ValidationException::withMessages(['marca' => 'Elige «Realizado» o «Falta».']);
        }
        DB::transaction(function () use ($quien, $actividad, $marca) {
            Proyecto::whereKey($actividad->proyecto_id)->lockForUpdate()->first();
            $a = ControlActividad::whereKey($actividad->id)->with('periodos')->firstOrFail();
            if ($marca === 'realizado' && $a->periodos->first()->desde->toDateString() > ActividadesControl::hoy()) {
                throw ValidationException::withMessages(['marca' => "«{$a->codigo}» todavía no empieza: no puede estar realizada."]);
            }
            if ($a->marca === $marca) {
                return; // conserva quién lo dijo primero y cuándo
            }
            $a->marca = $marca;
            $a->marca_fecha = ActividadesControl::hoy();
            $a->marca_nombre = $quien->nombreCompleto();
            $a->save();
        });
    }

    /** @return list<int> */
    private static function ids(mixed $lista): array
    {
        $lista ??= [];
        if (! is_array($lista) || count($lista) > ActividadesControl::MAX || collect($lista)->contains(fn ($x) => ! is_int($x) || $x < 1)) {
            self::error('La lista no es válida. Recarga la página.');
        }

        return array_values(array_unique($lista));
    }

    private static function error(string $texto): never
    {
        throw ValidationException::withMessages(['actividades' => $texto]);
    }
}
