<?php

namespace App\Services;

use App\Models\Proyecto;
use App\Models\ReporteDiario;
use App\Models\Trabajador;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Los trabajadores de cada cargo en las partidas del reporte diario. Son
 * opcionales; si se ponen, las horas del cargo son la suma de las suyas. Pasar
 * de las horas de su tareo, o no haber asistido, solo se avisa en pantalla.
 */
class PersonalReporteDiario
{
    /**
     * A quiénes se puede poner: los activos de la obra (y de la principal, si
     * es un adicional) y los que ya están en el reporte.
     *
     * @return Collection<int, array{id: int, codigo: string, nombre: string, cargo: ?string, tareo: ?array{letra: string, asistio: bool, horas: string}, otras_horas: string}> por id
     */
    public static function lista(Proyecto $proyecto, string $fecha, ?ReporteDiario $reporte): Collection
    {
        $gente = Trabajador::where('empresa_id', $proyecto->empresa_id)
            ->where(fn ($q) => $q->where(fn ($q) => $q->whereIn('proyecto_id', array_filter([$proyecto->id, $proyecto->proyecto_padre_id]))->where('activo', true))
                ->orWhereIn('id', DB::table('reporte_diario_personal')->where('reporte_diario_id', $reporte?->id ?? 0)->select('trabajador_id')))
            ->orderBy('nombre_completo')->orderBy('id')->get(['id', 'codigo', 'nombre_completo', 'cargo']);
        $asistencia = HistorialTrabajador::letras($proyecto->empresa_id)[0];
        $tareo = DB::table('tareo_dias as d')->join('tareo_trabajadores as t', 't.id', '=', 'd.tareo_trabajador_id')->join('rrhh_leyenda_tareo as l', 'l.id', '=', 'd.rrhh_leyenda_tareo_id')
            ->whereIn('t.trabajador_id', $gente->pluck('id'))->whereDate('d.fecha', $fecha)->orderBy('d.id')->get(['t.trabajador_id', 'l.id', 'l.descripcion', 'd.horas'])->keyBy('trabajador_id');
        // El mismo día en el reporte de otra obra, como un adicional.
        $otras = DB::table('reporte_diario_personal as x')->join('reportes_diarios as r', 'r.id', '=', 'x.reporte_diario_id')->whereDate('r.fecha', $fecha)
            ->where('r.proyecto_id', '<>', $proyecto->id)->whereIn('x.trabajador_id', $gente->pluck('id'))->groupBy('x.trabajador_id')->selectRaw('x.trabajador_id, SUM(x.horas) t')->pluck('t', 'trabajador_id');

        return $gente->keyBy('id')->toBase()->map(fn (Trabajador $t) => [
            'id' => $t->id, 'codigo' => $t->codigo, 'nombre' => mb_strtoupper($t->nombre_completo), 'cargo' => $t->cargo,
            'tareo' => ($d = $tareo[$t->id] ?? null) ? ['letra' => $d->descripcion, 'asistio' => in_array($d->id, $asistencia, true), 'horas' => $d->horas] : null,
            'otras_horas' => $otras[$t->id] ?? '0.00',
        ]);
    }

    /** @return Collection<int, Collection<int, object>> lo guardado, por partida */
    public static function guardado(?ReporteDiario $reporte): Collection
    {
        return $reporte ? DB::table('reporte_diario_personal')->where('reporte_diario_id', $reporte->id)->orderBy('orden')->get()->groupBy('presupuesto_partida_id') : collect();
    }

    /**
     * El personal escrito en una partida.
     *
     * @param  Collection<string, array<string, mixed>>  $recursos  los cargos y equipos que puede llevar, por clave
     * @param  Collection<int, array<string, mixed>>  $lista  de lista()
     * @return array{0: list<array<string, mixed>>, 1: array<string, string>, 2: ?string} las filas, la suma de horas por cargo y el error
     */
    public static function revisar(int $partidaId, mixed $escrito, Collection $recursos, Collection $lista): array
    {
        [$filas, $suma] = [[], []];
        foreach (is_array($escrito) ? $escrito : [] as $x) {
            $dato = fn (string $c) => is_array($x) && is_scalar($x[$c] ?? null) ? trim((string) $x[$c]) : '';
            $clave = $dato('clave');
            $t = $lista->get((int) $dato('trabajador_id'));
            if (! $t) {
                return [[], [], 'hay un trabajador que ya no es de esta obra. Vuelve a cargar la página.'];
            }
            if (($recursos[$clave]['tipo'] ?? null) !== 'mano_obra') {
                return [[], [], "{$t['nombre']} está en un cargo que ya no tiene esta partida. Vuelve a cargar la página."];
            }
            if (isset($filas["$clave|{$t['id']}"])) {
                return [[], [], "{$t['nombre']} está repetido como {$recursos[$clave]['descripcion']}."];
            }
            $n = $dato('horas');
            if (! preg_match('/^\d{1,2}(\.\d{1,2})?$/D', $n) || bccomp($n, '0', 2) <= 0 || bccomp($n, '24', 2) > 0) {
                return [[], [], "escribe las horas de {$t['nombre']}: un número mayor que 0 y hasta 24."];
            }
            $filas["$clave|{$t['id']}"] = ['presupuesto_partida_id' => $partidaId, 'clave' => $clave, 'trabajador_id' => $t['id'], 'orden' => count($filas) + 1, 'nombre' => $t['nombre'], 'horas' => $n];
            $suma[$clave] = bcadd($suma[$clave] ?? '0', $n, 2);
        }

        return [array_values($filas), $suma, null];
    }

    /** Para el PDF y el Excel del día. @return list<array{item: string, cargo: string, nombre: string, horas: string}> */
    public static function delDia(ReporteDiario $r): array
    {
        return self::consulta()->where('x.reporte_diario_id', $r->id)->orderBy('p.orden')->orderBy('h.orden')->orderBy('x.orden')
            ->get(['p.item', 'h.descripcion as cargo', 'x.nombre', 'x.horas'])->map(fn ($x) => (array) $x)->all();
    }

    /** La cuadrilla real de cada cargo, al lado de la del APU. @return list<array{item: string, cargo: string, apu: ?string, real: int, refuerzo: ?int, horas: string, motivo: ?string}> */
    public static function cuadrillas(ReporteDiario $r): array
    {
        return DB::table('reporte_diario_horas as h')->join('presupuesto_partidas as p', 'p.id', '=', 'h.presupuesto_partida_id')->where('h.reporte_diario_id', $r->id)->whereNotNull('h.cuadrilla_real')
            ->orderBy('p.orden')->orderBy('h.orden')->get(['p.item', 'h.descripcion', 'h.cuadrilla_apu', 'h.cuadrilla_real', 'h.horas', 'h.motivo_refuerzo'])
            ->map(fn ($x) => ['item' => $x->item, 'cargo' => $x->descripcion, 'apu' => $x->cuadrilla_apu, 'real' => $x->cuadrilla_real,
                'refuerzo' => ReportesDiarios::refuerzo($x->cuadrilla_real, $x->cuadrilla_apu), 'horas' => $x->horas, 'motivo' => $x->motivo_refuerzo])->all();
    }

    /** Días y horas de cada uno por partida. @param  Collection<int, int>  $reportes */
    public static function delMes(Collection $reportes): Collection
    {
        return self::consulta()->whereIn('x.reporte_diario_id', $reportes)->groupBy('x.trabajador_id', 'x.clave', 'p.id')->orderByRaw('MAX(x.nombre), x.trabajador_id, MIN(p.orden)')
            ->selectRaw('MAX(x.nombre) nombre, MAX(h.descripcion) cargo, p.item, p.descripcion partida, COUNT(DISTINCT x.reporte_diario_id) dias, SUM(x.horas) horas')->get();
    }

    /** Quiénes trabajaron en una partida, según los reportes aprobados. @return Collection<int, object> {trabajador_id, nombre, clave, fecha, horas} */
    public static function dePartida(Proyecto $proyecto, int $partidaId): Collection
    {
        return self::consulta()->join('reportes_diarios as r', 'r.id', '=', 'x.reporte_diario_id')->where('r.proyecto_id', $proyecto->id)->where('r.estado', ReporteDiario::APROBADO)
            ->where('x.presupuesto_partida_id', $partidaId)->orderBy('r.fecha')->orderBy('x.orden')->get(['x.trabajador_id', 'x.nombre', 'x.clave', DB::raw('r.fecha::text AS fecha'), 'x.horas']);
    }

    private static function consulta(): Builder
    {
        return DB::table('reporte_diario_personal as x')->join('presupuesto_partidas as p', 'p.id', '=', 'x.presupuesto_partida_id')
            ->join('reporte_diario_horas as h', fn ($j) => $j->on('h.reporte_diario_id', '=', 'x.reporte_diario_id')->on('h.presupuesto_partida_id', '=', 'x.presupuesto_partida_id')->on('h.clave', '=', 'x.clave'));
    }
}
