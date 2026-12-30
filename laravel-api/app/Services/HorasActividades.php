<?php

namespace App\Services;

use App\Models\ControlActividad;
use App\Models\EquipoAsignacion;
use App\Models\EquipoAsignacionFrente;
use App\Models\EquipoParte;
use App\Models\Proyecto;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Horas asignadas y trabajadas por los equipos en cada actividad de control.
 *
 * - Salen de los partes diarios que el operador ya terminó (aprobados o no).
 * - Asignadas: las que Producción le tenía puestas ese día (EquipoParte::asignadas).
 * - Trabajadas: las que el operador anotó en la actividad. Si no anotó, las
 *   horas productivas del parte (horómetro menos tiempo muerto) que quedan, si
 *   es la única sin horas. Si son varias no se adivina: quedan «sin repartir».
 */
class HorasActividades
{
    /** @return array<int, array> por actividad */
    public static function ver(Proyecto $proyecto): array
    {
        $hoy = ActividadesControl::hoy();
        $actividades = ControlActividad::where('proyecto_id', $proyecto->id)->pluck('id', 'codigo');
        $control = DB::table('equipo_control_actividades as x')->join('equipos as e', 'e.id', '=', 'x.equipo_id')->where('e.proyecto_id', $proyecto->id)->where('e.activo', true)
            ->groupBy('x.control_actividad_id')->selectRaw('x.control_actividad_id, sum(x.horas) as horas')->pluck('horas', 'control_actividad_id');
        $produccion = EquipoAsignacionFrente::whereNull('hasta')->whereNotNull('horas')
            ->whereIn('equipo_asignacion_id', EquipoAsignacion::where('proyecto_id', $proyecto->id)->vigentesEn($hoy)->select('id'))
            ->get()->groupBy('control_actividad_id')->map->sum('horas');
        $filas = self::filas($proyecto, $actividades);

        return $actividades->values()->mapWithKeys(fn ($id) => [$id => self::suma($filas[$id] ?? collect()) + [
            'control_dia' => self::n($control[$id] ?? null), 'produccion_dia' => self::n($produccion[$id] ?? null),
        ]])->all();
    }

    /**
     * Lo que trabajó cada equipo ese día, por código de actividad (el ítem de
     * su partida). «horas» es null si el operador no repartió sus horas.
     *
     * @return array<string, list<array<string, mixed>>>
     */
    public static function delDia(Proyecto $proyecto, string $fecha): array
    {
        $actividades = ControlActividad::where('proyecto_id', $proyecto->id)->pluck('id', 'codigo');
        $filas = self::filas($proyecto, $actividades, $fecha);

        return $actividades->map(fn ($id) => ($filas[$id] ?? collect())->reject(fn ($f) => $f['trabajadas'] === 0.0)
            ->map(fn ($f) => ['horas' => $f['trabajadas']] + Arr::only($f, ['numero', 'turno', 'codigo', 'equipo', 'operador', 'aprobado']))->values()->all())->filter()->all();
    }

    /** Una fila por parte y actividad (la que hizo o la que tenía asignada), lo último primero. */
    private static function filas(Proyecto $proyecto, Collection $actividades, ?string $fecha = null): Collection
    {
        $partes = EquipoParte::where('proyecto_id', $proyecto->id)->whereNotNull('realizado_en')->when($fecha, fn ($q) => $q->whereDate('fecha', $fecha))->with(['actividades', 'tiempos'])
            ->orderByDesc('fecha')->orderByDesc('numero')->get();

        return $partes->flatMap(function (EquipoParte $p) use ($actividades) {
            $horas = $p->resumenHoras();
            $asignadas = collect($horas['detalle'])->mapWithKeys(fn ($x) => [$x['id'] ?? $actividades[$x['codigo']] ?? 0 => $x['horas']])->forget(0);
            $hechas = $p->actividades->keyBy('control_actividad_id');
            $sinHoras = $hechas->whereNull('minutos');
            $queda = $horas['productivas'] === null ? null : max(0, round($horas['productivas'] - $hechas->sum('minutos') / 60, 2));

            return $hechas->keys()->concat($asignadas->keys())->unique()->map(function ($id) use ($p, $horas, $asignadas, $hechas, $sinHoras, $queda) {
                $a = $hechas[$id] ?? null;
                $trabajadas = match (true) {
                    $a === null => 0.0, // la tenía asignada y no trabajó en ella
                    $a->minutos !== null => round($a->minutos / 60, 2),
                    $sinHoras->count() === 1 => $queda,
                    default => null,
                };

                return [
                    'actividad_id' => $id, 'numero' => $p->numero, 'fecha' => $p->fecha->toDateString(), 'turno' => EquipoAsignacion::TURNOS[$p->turno],
                    'codigo' => $p->equipo_codigo, 'equipo' => $p->equipo_nombre, 'operador' => $p->operador, 'situacion' => EquipoParte::SITUACIONES[$p->situacion()],
                    'aprobado' => $p->aprobado_en !== null, 'asignadas' => $asignadas[$id] ?? null, 'trabajadas' => $trabajadas,
                    'horometro' => $p->tipo === 'pesado' ? $p->total() : null, 'muerto' => $p->tipo === 'pesado' ? $horas['encendido'] : null, 'apagado' => $horas['apagado'],
                    'por_repartir' => $trabajadas === null ? $queda : null,
                ];
            });
        })->groupBy('actividad_id');
    }

    private static function suma(Collection $filas): array
    {
        $comparables = $filas->whereNotNull('asignadas')->whereNotNull('trabajadas');

        return [
            'asignadas' => self::n($filas->whereNotNull('asignadas')->isEmpty() ? null : $filas->sum('asignadas')),
            'trabajadas' => self::n($filas->whereNotNull('trabajadas')->isEmpty() ? null : $filas->sum('trabajadas')),
            'diferencia' => self::n($comparables->isEmpty() ? null : $comparables->sum('trabajadas') - $comparables->sum('asignadas')),
            'sin_repartir' => $filas->whereNull('trabajadas')->count(),
            'por_aprobar' => $filas->where('aprobado', false)->count(),
            'partes' => $filas->values(),
        ];
    }

    private static function n(mixed $v): ?float
    {
        return $v === null ? null : round((float) $v, 2);
    }
}
