<?php

namespace App\Services;

use App\Models\ControlActividad;
use App\Models\CuentaEmpleado;
use App\Models\Equipo;
use App\Models\EquipoAsignacion;
use App\Models\EquipoAsignacionFrente;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * A qué actividad de control (frente de trabajo) va cada operador.
 *
 * - Control de proyecto designa las actividades a los equipos
 *   (ActividadesEquipos). Producción, el jefe de equipos o su asistente eligen,
 *   entre las que se ejecutan hoy, a cuál o cuáles va el operador de cada turno.
 *   Si el equipo no tiene ninguna designada, sirven todas las de la obra.
 * - Es opcional, y se cambia sin quitar al operador. El anterior termina el día
 *   antes; si empezó ese mismo día, ese día cuentan los dos.
 * - Termina con la asignación del operador.
 */
class FrentesOperadores
{
    /** Las actividades de la obra que se ejecutan hoy, en su orden. */
    public static function deHoy(int $proyectoId): Collection
    {
        return self::ordenadas(ControlActividad::where('proyecto_id', $proyectoId)->activasEn(ActividadesControl::hoy()));
    }

    /** Las que designó Control de proyecto al equipo y no terminaron (también las programadas). */
    public static function designadas(Equipo $e): Collection
    {
        return self::ordenadas($e->actividadesControl())->reject(fn ($a) => ActividadesControl::estado($a) === 'terminada')->values();
    }

    /** Entre cuáles se elige hoy para ese equipo. */
    public static function opciones(Equipo $e, ?Collection $deHoy = null, ?Collection $designadas = null): Collection
    {
        $deHoy ??= self::deHoy($e->proyecto_id);
        $suyas = $deHoy->whereIn('id', ($designadas ?? self::designadas($e))->pluck('id'))->values();

        return $suyas->isEmpty() ? $deHoy : $suyas;
    }

    public static function paraLista(ControlActividad $a): array
    {
        $hoy = ActividadesControl::hoy();
        $p = $a->periodos->first(fn ($p) => $p->desde->toDateString() <= $hoy && ($p->hasta === null || $p->hasta->toDateString() >= $hoy)) ?? $a->periodos->last();

        return ['id' => $a->id, 'codigo' => $a->codigo, 'nombre' => $a->nombre, 'desde' => $p->desde->toDateString(), 'hasta' => $p->hasta?->toDateString(), 'programada' => $p->desde->toDateString() > $hoy];
    }

    /** Los que siguen, y si todavía se puede trabajar en ellos. */
    public static function actuales(EquipoAsignacion $a, Collection $opciones): Collection
    {
        return $a->frentes->whereNull('hasta')->map(fn (EquipoAsignacionFrente $f) => [
            'actividad_id' => $f->control_actividad_id, 'codigo' => $f->codigo, 'nombre' => $f->nombre,
            'desde' => $f->desde->toDateString(), 'designado_nombre' => $f->designado_nombre,
            'aviso' => match (true) {
                $opciones->contains('id', $f->control_actividad_id) => null,
                $f->actividad === null => 'Control de proyecto la borró',
                ActividadesControl::estado($f->actividad) !== 'activa' => 'Ya no se ejecuta',
                default => 'Control de proyecto ya no la designa a este equipo',
            },
        ])->values();
    }

    /**
     * Deja al operador en esas actividades desde esa fecha. Va dentro de una
     * transacción que ya tomó el equipo (OperadoresEquipos).
     */
    public static function poner(CuentaEmpleado $quien, EquipoAsignacion $a, mixed $ids, string $desde): void
    {
        $ids ??= [];
        if (! is_array($ids) || collect($ids)->contains(fn ($x) => ! is_int($x))) {
            self::error('actividades', 'La lista no es válida. Recarga la página.');
        }
        $opciones = self::opciones($a->equipo)->keyBy('id');
        if (collect($ids)->contains(fn ($id) => ! $opciones->has($id))) {
            self::error('actividades', 'Una de las actividades ya no se puede elegir para este equipo. Recarga la página.');
        }
        $frentes = $a->frentes()->get();
        $ultimo = max($a->desde->toDateString(), $frentes->max(fn ($f) => ($f->hasta ?? $f->desde)->toDateString()) ?? '');
        if ($desde < $ultimo) {
            self::error('desde', 'Debe ser desde el '.date('d/m/Y', strtotime($ultimo)).': antes ya tenía otro frente o no era su operador.');
        }
        $abiertos = $frentes->whereNull('hasta');
        foreach ($abiertos->whereNotIn('control_actividad_id', $ids) as $f) {
            $f->hasta = max($f->desde->toDateString(), date('Y-m-d', strtotime("$desde -1 day")));
            $f->terminado_nombre = $quien->nombreCompleto();
            $f->save();
        }
        foreach (array_diff(array_unique($ids), $abiertos->pluck('control_actividad_id')->all()) as $id) {
            $f = new EquipoAsignacionFrente;
            $f->equipo_asignacion_id = $a->id;
            $f->control_actividad_id = $id;
            $f->codigo = $opciones[$id]->codigo;
            $f->nombre = $opciones[$id]->nombre;
            // No antes de que empiece la actividad.
            $f->desde = max($desde, self::paraLista($opciones[$id])['desde']);
            $f->designado_nombre = $quien->nombreCompleto();
            $f->save();
        }
    }

    /** El operador dejó el equipo: sus frentes terminan con él; los que iban a empezar después no llegaron a valer. */
    public static function cerrar(EquipoAsignacion $a): void
    {
        $hasta = $a->hasta->toDateString();
        $a->frentes()->where('desde', '>', $hasta)->delete();
        $a->frentes()->where(fn ($q) => $q->whereNull('hasta')->orWhere('hasta', '>', $hasta))->update(['hasta' => $hasta, 'terminado_nombre' => $a->terminado_nombre]);
    }

    private static function ordenadas($consulta): Collection
    {
        return $consulta->with(['grupo', 'periodos'])->get()->sortBy(fn ($a) => [$a->grupo->orden, $a->grupo->id, $a->orden, $a->id])->values();
    }

    private static function error(string $campo, string $texto): never
    {
        throw ValidationException::withMessages([$campo => $texto]);
    }
}
