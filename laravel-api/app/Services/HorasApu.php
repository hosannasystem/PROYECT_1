<?php

namespace App\Services;

use App\Models\Apu;
use App\Models\Empleado;
use App\Models\EquipoParte;
use App\Models\Presupuesto;
use App\Models\PresupuestoHora;
use App\Models\PresupuestoPartida;
use App\Models\Proyecto;
use App\Models\ReporteDiario;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Horas reales y su costo en un presupuesto con APUs, por toda la obra: el
 * tareo y los partes de equipos no dicen para qué partida se trabajó.
 * - HH: cada cargo del tareo contra la mano de obra de los APUs.
 * - HM: cada equipo de los partes diarios contra los equipos de los APUs. El
 *   costo se cuenta solo si es propio: el alquilado ya cuesta por su orden.
 * - En las quincenas con planilla, la mano de obra cuesta lo pagado y no sus
 *   horas por el precio del APU; en las demás, ese precio la estima.
 * - Cada uno va solo al recurso de su mismo nombre (o al que tiene un detalle con ese nombre) y cuesta lo del APU,
 *   mientras nadie lo cambie. Lo que no tiene recurso se muestra aparte.
 */
class HorasApu
{
    public const TIPOS = ['hh' => 'mano_obra', 'hm' => 'equipo'];

    /**
     * @param  Collection<int, array<string, mixed>>  $recursos  los de todas las partidas (ControlGasto::otrosRecursos)
     * @param  Collection  $tarifas  las quincenas con planilla (PlanillaHoras::tarifas)
     */
    public static function ver(Proyecto $proyecto, Presupuesto $p, Collection $recursos, Collection $tarifas): array
    {
        $guardado = PresupuestoHora::where('presupuesto_id', $p->id)->get()->groupBy('tipo')->map->keyBy('clave');
        $horas = ['hh' => $proyecto->proyecto_padre_id === null ? self::conPlanillas($proyecto, HorasTym::delTareo($proyecto), $tarifas) : collect(), 'hm' => self::deLosPartes($proyecto)];

        return collect(self::TIPOS)->map(fn (string $grupo, string $tipo) => self::comparar(self::enHoras($recursos, $tipo), $guardado[$tipo] ?? collect(), $horas[$tipo]))->all();
    }

    /** Al tareo se le agrega lo pagado en las planillas a cada cargo; sin planillas que valgan, ninguna de sus horas está cubierta. */
    private static function conPlanillas(Proyecto $proyecto, Collection $tareo, Collection $tarifas): Collection
    {
        if ($tarifas->isEmpty()) {
            return $tareo->map(fn ($x) => array_merge($x, ['cubiertas' => '0']));
        }
        $ids = DB::table('trabajadores')->where('proyecto_id', $proyecto->id)->whereNotNull('dni')->pluck('id', 'dni');

        return $tareo->concat($tarifas->flatMap(fn ($t) => $t['pagos']->map(fn ($x) => ['clave' => HorasTym::clave($x->categoria), 'mes' => substr($t['desde'], 0, 7),
            'quien' => (string) ($ids[$x->dni] ?? "dni {$x->dni}"), 'horas' => '0', 'otras' => '0', 'cubiertas' => '0', 'pagado' => $x->monto])));
    }

    /**
     * Guarda a qué recurso va cada cargo o equipo y cuánto cuesta su hora.
     * Sin recurso, sin costo y contando, vuelve a lo automático.
     *
     * @param  array<int, array{tipo: string, clave: string, recurso_clave?: ?string, no_cuenta?: bool, costo?: mixed}>  $filas
     */
    public static function guardar(Empleado $quien, Presupuesto $presupuesto, Collection $recursos, array $filas): void
    {
        $validos = array_map(fn (string $grupo) => self::enHoras($recursos, array_search($grupo, self::TIPOS, true)), self::TIPOS);
        DB::transaction(function () use ($quien, $presupuesto, $validos, $filas) {
            Presupuesto::whereKey($presupuesto->id)->lockForUpdate()->firstOrFail();
            foreach ($filas as $i => $f) {
                $clave = trim(mb_substr(HorasTym::clave($f['clave']), 0, 220));
                $noCuenta = (bool) ($f['no_cuenta'] ?? false);
                $recurso = $noCuenta ? null : ($f['recurso_clave'] ?? null);
                $costo = $noCuenta || ($f['costo'] ?? null) === null ? null : Apu::redondear((string) $f['costo'], 4);
                if ($recurso !== null && ! $validos[$f['tipo']]->has($recurso)) {
                    throw ValidationException::withMessages(["filas.$i.recurso_clave" => "{$clave}: ese recurso ya no está en los APUs. Vuelve a elegirlo."]);
                }
                $fila = PresupuestoHora::where('presupuesto_id', $presupuesto->id)->where('tipo', $f['tipo'])->where('clave', $clave)->first();
                if ($recurso === null && ! $noCuenta && $costo === null) {
                    $fila?->delete();

                    continue;
                }
                ($fila ?? new PresupuestoHora)->forceFill(['presupuesto_id' => $presupuesto->id, 'tipo' => $f['tipo'], 'clave' => $clave,
                    'recurso_clave' => $recurso, 'no_cuenta' => $noCuenta, 'costo' => $costo, 'actualizado_nombre' => $quien->nombre_completo])->save();
            }
        });
    }

    /**
     * Las horas de cada partida según los reportes diarios aprobados. Son las mismas del tareo y los partes, vistas por
     * partida: no se suman a las de toda la obra.
     *
     * @return Collection<int, Collection<string, Collection<int, object>>> por partida y clave del recurso: {tipo, descripcion, unidad, fecha, horas, cuadrilla: la real, cuadrilla_apu, motivo del refuerzo}
     */
    public static function deLosReportes(Proyecto $proyecto): Collection
    {
        return DB::table('reporte_diario_horas as h')->join('reportes_diarios as r', 'r.id', '=', 'h.reporte_diario_id')
            ->where('r.proyecto_id', $proyecto->id)->where('r.estado', ReporteDiario::APROBADO)->where('h.horas', '>', 0)
            ->orderBy('r.fecha')->orderBy('h.orden')
            ->get(['h.presupuesto_partida_id as partida', 'h.clave', 'h.tipo', 'h.descripcion', 'h.unidad', DB::raw('r.fecha::text AS fecha'), 'h.horas', 'h.cuadrilla_real as cuadrilla', 'h.cuadrilla_apu', 'h.motivo_refuerzo as motivo'])->groupBy(['partida', 'clave']);
    }

    /**
     * De qué recurso es cada detalle de los APUs de esas partidas, para juntar sus horas.
     *
     * @param  iterable<int, int>  $partidas
     * @return Collection<string, string> la descripción del original, por «partida|clave»
     */
    public static function originales(iterable $partidas): Collection
    {
        return PresupuestoPartida::whereIn('id', $partidas)->whereHas('apu.recursos', fn ($q) => $q->where('detalle', true)->whereIn('tipo', self::TIPOS))->with('apu.recursos')->get()
            ->flatMap(fn (PresupuestoPartida $p) => PedidoPorPartida::detalles($p)->whereNotNull('de')->mapWithKeys(fn (array $d, string $clave) => ["{$p->id}|$clave" => $d['original']->descripcion])->all());
    }

    /** Los costos por hora que se cambiaron en la pestaña «Horas». @return Collection<string, string> por «grupo|nombre» */
    public static function costosCambiados(Presupuesto $p): Collection
    {
        return PresupuestoHora::where('presupuesto_id', $p->id)->where('no_cuenta', false)->whereNotNull('costo')->get()->mapWithKeys(fn ($h) => [self::TIPOS[$h->tipo].'|'.$h->clave => $h->costo]);
    }

    /** El precio por hora de cada recurso en toda la obra, para el que se agregó a una partida que no lo tiene. @return Collection<string, string> por clave */
    public static function preciosDeLaObra(Collection $recursos): Collection
    {
        return collect(array_keys(self::TIPOS))->flatMap(fn (string $tipo) => self::enHoras($recursos, $tipo)->map(fn ($r) => $r['precio']));
    }

    /** La mano de obra en horas de toda la obra, con su precio promedio. @return Collection<string, array<string, mixed>> por clave */
    public static function manoDeObra(Collection $recursos): Collection
    {
        return self::enHoras($recursos, 'hh');
    }

    /** Los recursos de ese tipo que se miden en horas, sumados en toda la obra. @return Collection<string, array<string, mixed>> por clave */
    private static function enHoras(Collection $recursos, string $tipo): Collection
    {
        return $recursos->where('tipo', self::TIPOS[$tipo])->whereNotNull('precio')->filter(fn ($r) => Apu::enHoras($r['unidad']))->groupBy('clave')->map(function (Collection $rs, string $clave) {
            $horas = $rs->reduce(fn ($s, $r) => bcadd($s, $r['cantidad'], 4), '0');
            $costo = $rs->reduce(fn ($s, $r) => bcadd($s, bcmul($r['cantidad'], $r['precio'], 10), 10), '0');

            return ['clave' => $clave, 'recurso' => $rs[0]['descripcion'], 'unidad' => $rs[0]['unidad'], 'presupuestadas' => Apu::redondear($horas, 2),
                // Promedio según las horas de cada partida, a céntimos: 26.5392 es el mismo precio que 26.54.
                'precio' => Apu::redondear(bccomp($horas, '0', 4) > 0 ? bcdiv($costo, $horas, 10) : $rs[0]['precio'], 2),
                'monto' => HorasTym::sumar($rs, 'presupuestado'), 'detalles' => $rs->pluck('detalles')->flatten()->unique()->values()->all()];
        });
    }

    /** Horas de horómetro por equipo y mes; el alquilado va aparte del propio aunque se llamen igual. */
    private static function deLosPartes(Proyecto $p): Collection
    {
        return EquipoParte::where('equipo_partes.proyecto_id', $p->id)->where('equipo_partes.tipo', 'pesado')->whereNotNull('realizado_en')->toBase()
            ->join('equipos as e', 'e.id', '=', 'equipo_partes.equipo_id')->join('equipo_datos as d', 'd.id', '=', 'e.equipo_dato_id')
            ->groupByRaw("equipo_nombre, equipo_id, d.condicion, to_char(fecha, 'YYYY-MM')")
            ->selectRaw("equipo_nombre, equipo_id, d.condicion, to_char(fecha, 'YYYY-MM') AS mes, SUM(lectura_final - lectura_inicial) AS horas")->get()
            ->map(function ($f) {
                $nombre = HorasTym::clave($f->equipo_nombre) ?: 'SIN NOMBRE';
                $alquilado = $f->condicion === 'alquilado';

                return ['clave' => $nombre.($alquilado ? ' (ALQUILADO)' : ''), 'nombre' => $nombre, 'alquilado' => $alquilado, 'mes' => $f->mes, 'quien' => (string) $f->equipo_id, 'horas' => $f->horas, 'otras' => '0'];
            });
    }

    /** Las horas de cada día por cargo del tareo o equipo de los partes, con las mismas claves de ver(). @return Collection<int, array{clave: string, fecha: string, horas: string}> */
    public static function porDia(Proyecto $p, string $tipo): Collection
    {
        if ($tipo === 'hm') {
            return EquipoParte::where('equipo_partes.proyecto_id', $p->id)->where('equipo_partes.tipo', 'pesado')->whereNotNull('realizado_en')->toBase()
                ->join('equipos as e', 'e.id', '=', 'equipo_partes.equipo_id')->join('equipo_datos as d', 'd.id', '=', 'e.equipo_dato_id')
                ->selectRaw('equipo_nombre, d.condicion, fecha::date::text AS fecha, lectura_final - lectura_inicial AS horas')->get()
                ->map(fn ($f) => ['clave' => (HorasTym::clave($f->equipo_nombre) ?: 'SIN NOMBRE').($f->condicion === 'alquilado' ? ' (ALQUILADO)' : ''), 'fecha' => $f->fecha, 'horas' => $f->horas]);
        }

        return $p->proyecto_padre_id !== null ? collect() : DB::table('tareo_dias as d')->join('tareo_trabajadores as tt', 'tt.id', '=', 'd.tareo_trabajador_id')->join('tareos as t', 't.id', '=', 'tt.tareo_id')
            ->where('t.proyecto_id', $p->id)->whereNotNull('tt.trabajador_id')->where('d.horas', '>', 0)->whereIn('d.rrhh_leyenda_tareo_id', HistorialTrabajador::letras($p->empresa_id)[0] ?: [0])
            ->selectRaw('tt.cargo, tt.categoria, d.fecha::text AS fecha, d.horas')->get()
            ->map(fn ($f) => ['clave' => HorasTym::clave($f->cargo ?: ($f->categoria ?: 'SIN CARGO')) ?: 'SIN CARGO', 'fecha' => $f->fecha, 'horas' => $f->horas]);
    }

    private static function comparar(Collection $recursos, Collection $guardado, Collection $horas): array
    {
        $porNombre = $recursos->reverse()->mapWithKeys(fn ($r) => [HorasTym::clave($r['recurso']) => $r['clave']])
            ->union($recursos->reverse()->flatMap(fn ($r) => array_fill_keys(array_map(HorasTym::clave(...), $r['detalles']), $r['clave'])));
        $nombres = $recursos->map(fn ($r) => $r['recurso']);
        $quienes = $horas->groupBy('clave')->sortKeys()->map(function (Collection $g, string $clave) use ($guardado, $recursos, $porNombre) {
            $suyo = $guardado->get($clave);
            $nombre = $g[0]['nombre'] ?? $clave;
            // Lo elegido o, si ya no está en los APUs, el del mismo nombre.
            $recurso = $suyo?->no_cuenta ? null : ($recursos->has($suyo?->recurso_clave ?? '') ? $suyo->recurso_clave : $porNombre->get($nombre));
            $alquilado = $g[0]['alquilado'] ?? false;
            $total = HorasTym::sumar($g, 'horas');
            $pagado = HorasTym::sumar($g->whereNotNull('pagado'), 'pagado');
            $estimadas = bcsub($total, HorasTym::sumar($g->whereNotNull('cubiertas'), 'cubiertas'), 2);
            $costo = $recurso === null || $alquilado ? null : ($suyo?->costo ?? $recursos[$recurso]['precio']);

            return ['clave' => $clave, 'nombre' => $nombre, 'recurso_clave' => $recurso, 'no_cuenta' => (bool) $suyo?->no_cuenta, 'alquilado' => $alquilado,
                'cuantos' => $g->unique('quien')->count(), 'horas' => $total, 'otras' => HorasTym::sumar($g, 'otras'),
                'costo' => $costo, 'costo_cambiado' => $costo !== null && $suyo?->costo !== null ? $suyo->actualizado_nombre : null,
                // Lo pagado en las planillas y, donde no hay, las horas por su costo.
                'pagado' => $pagado, 'horas_estimadas' => $estimadas, 'gasto_estimado' => $estimado = $costo === null ? '0.00' : Apu::redondear(bcmul($estimadas, $costo, 8), 2),
                'gasto' => $costo === null ? '0.00' : bcadd($pagado, $estimado, 2)];
        });
        [$sueltos, $con] = $quienes->partition(fn ($x) => $x['recurso_clave'] === null);
        $con = $con->groupBy('recurso_clave');

        $filas = $recursos->map(function (array $r, string $clave) use ($con, $horas) {
            $suyos = $con[$clave] ?? collect();
            $reales = HorasTym::sumar($suyos, 'horas');
            $gasto = HorasTym::sumar($suyos, 'gasto');
            $pagado = HorasTym::sumar($suyos, 'pagado');

            return $r + [
                'reales' => $reales, 'otras' => HorasTym::sumar($suyos, 'otras'), 'saldo' => bcsub($r['presupuestadas'], $reales, 2),
                'pasa' => bccomp($reales, $r['presupuestadas'], 2) > 0,
                'avance' => bccomp($r['presupuestadas'], '0', 2) > 0 ? round((float) $reales * 100 / (float) $r['presupuestadas'], 1) : null,
                'gasto' => $gasto, 'pagado' => $pagado, 'gasto_estimado' => bcsub($gasto, $pagado, 2), 'saldo_monto' => bcsub($r['monto'], $gasto, 2),
                'quienes' => $suyos->values(), 'meses' => HorasTym::porMes($horas->whereIn('clave', $suyos->pluck('clave'))->whereNull('pagado')),
            ];
        })->values();
        [$noCuentan, $sinEnlazar] = $sueltos->partition(fn ($x) => $x['no_cuenta']);

        return [
            'filas' => $filas,
            'total' => array_map(fn ($c) => HorasTym::sumar($filas, $c), array_combine($c = ['presupuestadas', 'reales', 'otras', 'saldo', 'monto', 'gasto', 'pagado', 'gasto_estimado', 'saldo_monto'], $c)),
            'sin_enlazar' => $sinEnlazar->map(fn ($x) => $x + ['sugerida' => HorasTym::sugerida($x['nombre'], $nombres)])->values(),
            'no_cuentan' => $noCuentan->values(),
        ];
    }
}
