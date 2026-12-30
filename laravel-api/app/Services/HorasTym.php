<?php

namespace App\Services;

use App\Models\Empleado;
use App\Models\EquipoParte;
use App\Models\Presupuesto;
use App\Models\PresupuestoEnlace;
use App\Models\PresupuestoPartida;
use App\Models\Proyecto;
use App\Models\Tareo;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Horas presupuestadas contra reales de un presupuesto TYM.
 * - HH (mano de obra): del tareo, solo los días trabajados. Los días libres,
 *   permisos y descansos con horas pagadas se dicen aparte. No entra el staff:
 *   está en el gasto general, por mes.
 * - HM (equipos): el horómetro de los partes diarios ya realizados. Un equipo
 *   liviano marca km, no horas.
 * - Cada cargo o equipo se enlaza con una fila del presupuesto; lo que no
 *   está enlazado se muestra aparte, para que no se pierda ninguna hora.
 * - El tareo es del proyecto principal: un adicional no tiene HH propias.
 */
class HorasTym
{
    private const UNIDADES = ['hh' => ['HH', 'HORAHOMBRE', 'HORASHOMBRE'], 'hm' => ['HM', 'HORAMAQUINA', 'HORASMAQUINA']];

    /** Palabras que no ayudan a reconocer un cargo o equipo, y otras formas de decir lo mismo. */
    private const VACIAS = ['DE', 'DEL', 'LA', 'EL', 'Y', 'A', 'EN', 'CON', 'TN', 'M3'];

    private const IGUALES = ['PEON' => 'AYUDANTE', 'PEONES' => 'AYUDANTE', 'CHOFER' => 'OPERADOR', 'CONDUCTOR' => 'OPERADOR'];

    public static function ver(Proyecto $proyecto, Presupuesto $p): array
    {
        $partidas = $p->partidas()->where('es_titulo', false)->get()->groupBy(fn (PresupuestoPartida $x) => self::tipoDe($x->unidad) ?? '');
        $enlaces = PresupuestoEnlace::where('presupuesto_id', $p->id)->get()->groupBy('tipo');
        $principal = $proyecto->proyecto_padre_id === null;

        return [
            'moneda' => $p->moneda,
            'hh' => self::comparar($partidas['hh'] ?? collect(), $enlaces['hh'] ?? collect(), $principal ? self::delTareo($proyecto) : collect()),
            'hm' => self::comparar($partidas['hm'] ?? collect(), $enlaces['hm'] ?? collect(), self::deLosPartes($proyecto)),
        ] + self::avisos($proyecto);
    }

    /** Lo que falta o no se cuenta en las horas reales de esa obra. */
    public static function avisos(Proyecto $proyecto): array
    {
        $principal = $proyecto->proyecto_padre_id === null;
        $partes = EquipoParte::where('proyecto_id', $proyecto->id);

        return [
            'es_adicional' => ! $principal,
            // Meses que todavía pueden cambiar.
            'tareos_abiertos' => $principal ? Tareo::where('proyecto_id', $proyecto->id)->where('estado', '<>', 'cerrado')->orderBy('anio')->orderBy('mes')->get()
                ->map(fn (Tareo $t) => sprintf('%d-%02d', $t->anio, $t->mes))->unique()->values() : [],
            'partes_sin_terminar' => (clone $partes)->where('tipo', 'pesado')->whereNull('realizado_en')->count(),
            'livianos' => (clone $partes)->where('tipo', 'liviano')->distinct()->orderBy('equipo_nombre')->pluck('equipo_nombre'),
        ];
    }

    /**
     * Une cargos y equipos con sus filas; con partida_id nulo, los suelta.
     *
     * @param  array<int, array{tipo: string, clave: string, partida_id: ?int}>  $enlaces
     */
    public static function enlazar(Empleado $quien, Presupuesto $presupuesto, array $enlaces): void
    {
        DB::transaction(function () use ($quien, $presupuesto, $enlaces) {
            $p = Presupuesto::whereKey($presupuesto->id)->lockForUpdate()->firstOrFail();
            $partidas = $p->partidas()->where('es_titulo', false)->get()->keyBy('id');
            foreach ($enlaces as $i => $e) {
                $clave = self::clave($e['clave']);
                $enlace = PresupuestoEnlace::where('presupuesto_id', $p->id)->where('tipo', $e['tipo'])->where('clave', $clave)->first();
                if (($e['partida_id'] ?? null) === null) {
                    $enlace?->delete();

                    continue;
                }
                $partida = $partidas->get((int) $e['partida_id']);
                if (! $partida || self::tipoDe($partida->unidad) !== $e['tipo']) {
                    throw ValidationException::withMessages(["enlaces.$i.partida_id" => "{$clave}: elige una fila del costo directo con unidad ".strtoupper($e['tipo']).'.']);
                }
                ($enlace ?? new PresupuestoEnlace)->forceFill(['presupuesto_id' => $p->id, 'tipo' => $e['tipo'], 'clave' => $clave,
                    'presupuesto_partida_id' => $partida->id, 'actualizado_nombre' => $quien->nombre_completo])->save();
            }
        });
    }

    /** «HH», «H.H.» → hh; «HM» → hm; lo demás → null. */
    public static function tipoDe(?string $unidad): ?string
    {
        $u = preg_replace('/[^A-Z]/', '', strtoupper(Str::ascii((string) $unidad)));
        foreach (self::UNIDADES as $tipo => $formas) {
            if (in_array($u, $formas, true)) {
                return $tipo;
            }
        }

        return null;
    }

    /** El mismo cargo escrito con o sin tildes o espacios de más es uno solo. */
    public static function clave(string $texto): string
    {
        return trim(mb_substr(trim(preg_replace('/\s+/', ' ', mb_strtoupper(Str::ascii($texto)))), 0, 200));
    }

    /** Horas por cargo, mes y trabajador; `cubiertas`: las trabajadas en quincenas con planilla. @return Collection<int, array{clave: string, mes: string, quien: string, horas: string, otras: string, cubiertas: string}> */
    public static function delTareo(Proyecto $p): Collection
    {
        $asiste = HistorialTrabajador::letras($p->empresa_id)[0] ?: [0];
        $marcas = implode(',', array_fill(0, count($asiste), '?'));

        return DB::table('tareo_dias as d')->join('tareo_trabajadores as tt', 'tt.id', '=', 'd.tareo_trabajador_id')->join('tareos as t', 't.id', '=', 'tt.tareo_id')
            ->where('t.proyecto_id', $p->id)->whereNotNull('tt.trabajador_id')->where('d.horas', '>', 0)
            ->groupByRaw("tt.cargo, tt.categoria, tt.trabajador_id, to_char(d.fecha, 'YYYY-MM')")
            ->selectRaw("tt.cargo, tt.categoria, tt.trabajador_id, to_char(d.fecha, 'YYYY-MM') AS mes,
                COALESCE(SUM(d.horas) FILTER (WHERE d.rrhh_leyenda_tareo_id IN ($marcas)), 0) AS horas,
                COALESCE(SUM(d.horas) FILTER (WHERE d.rrhh_leyenda_tareo_id NOT IN ($marcas)), 0) AS otras,
                COALESCE(SUM(d.horas) FILTER (WHERE d.rrhh_leyenda_tareo_id IN ($marcas) AND EXISTS (SELECT 1 FROM planillas pl WHERE pl.proyecto_id = t.proyecto_id AND d.fecha BETWEEN pl.desde AND pl.hasta)), 0) AS cubiertas", [...$asiste, ...$asiste, ...$asiste])->get()
            ->map(fn ($f) => ['clave' => self::clave($f->cargo ?: ($f->categoria ?: 'SIN CARGO')) ?: 'SIN CARGO', 'mes' => $f->mes, 'quien' => (string) $f->trabajador_id, 'horas' => $f->horas, 'otras' => $f->otras, 'cubiertas' => $f->cubiertas]);
    }

    private static function deLosPartes(Proyecto $p): Collection
    {
        return EquipoParte::where('proyecto_id', $p->id)->where('tipo', 'pesado')->whereNotNull('realizado_en')->toBase()
            ->groupByRaw("equipo_nombre, equipo_id, to_char(fecha, 'YYYY-MM')")
            ->selectRaw("equipo_nombre, equipo_id, to_char(fecha, 'YYYY-MM') AS mes, SUM(lectura_final - lectura_inicial) AS horas")->get()
            ->map(fn ($f) => ['clave' => self::clave($f->equipo_nombre) ?: 'SIN NOMBRE', 'mes' => $f->mes, 'quien' => (string) $f->equipo_id, 'horas' => $f->horas, 'otras' => '0']);
    }

    /** Las filas del presupuesto con sus horas reales y, aparte, los cargos o equipos sin enlazar. */
    private static function comparar(Collection $partidas, Collection $enlaces, Collection $horas): array
    {
        $deClave = $enlaces->whereIn('presupuesto_partida_id', $partidas->pluck('id'))->pluck('presupuesto_partida_id', 'clave');
        [$enlazadas, $sueltas] = $horas->partition(fn ($h) => $deClave->has($h['clave']));
        $nombres = $partidas->pluck('descripcion', 'id');
        $porPartida = $enlazadas->groupBy(fn ($h) => $deClave[$h['clave']]);

        $filas = $partidas->filter(fn (PresupuestoPartida $x) => $x->valoriza || isset($porPartida[$x->id]))->values()->map(function (PresupuestoPartida $x) use ($porPartida, $deClave) {
            $suyas = $porPartida[$x->id] ?? collect();
            $presupuestadas = $x->valoriza ? bcadd($x->metrado ?? '0', '0', 2) : '0.00';
            $reales = self::sumar($suyas, 'horas');

            return $x->only(['id', 'item', 'descripcion', 'unidad', 'precio', 'valoriza']) + [
                'presupuestadas' => $presupuestadas,
                'reales' => $reales,
                'otras' => self::sumar($suyas, 'otras'),
                'saldo' => bcsub($presupuestadas, $reales, 2),
                'pasa' => bccomp($reales, $presupuestadas, 2) > 0,
                'avance' => bccomp($presupuestadas, '0', 2) > 0 ? round((float) $reales * 100 / (float) $presupuestadas, 1) : null,
                'monto' => $x->valoriza ? $x->parcial : '0.00',
                'monto_real' => number_format(round((float) bcmul($reales, $x->precio ?? '0', 6), 2), 2, '.', ''),
                // Cuánto toca por mes, si el presupuesto dice cuántos meses.
                'por_mes' => $x->valoriza && $x->meses !== null && bccomp($x->meses, '0', 4) > 0 ? bcdiv($x->metrado, $x->meses, 2) : null,
                'cuantos' => $x->cantidad,
                'enlazados' => $deClave->filter(fn ($id) => $id === $x->id)->keys()->sort()->values(),
                'meses' => self::porMes($suyas),
            ];
        });
        $total = array_map(fn ($c) => self::sumar($filas, $c), array_combine($c = ['presupuestadas', 'reales', 'saldo', 'otras', 'monto', 'monto_real'], $c));

        return [
            'filas' => $filas,
            'total' => $total,
            'sin_enlazar' => $sueltas->groupBy('clave')->sortKeys()->map(fn (Collection $g, string $clave) => [
                'clave' => $clave, 'horas' => self::sumar($g, 'horas'), 'otras' => self::sumar($g, 'otras'), 'cuantos' => $g->unique('quien')->count(),
                'sugerida' => self::sugerida($clave, $nombres),
            ])->values(),
        ];
    }

    public static function porMes(Collection $horas): Collection
    {
        return $horas->groupBy('mes')->sortKeys()->map(fn (Collection $g, string $mes) => [
            'mes' => $mes, 'horas' => self::sumar($g, 'horas'), 'otras' => self::sumar($g, 'otras'), 'cuantos' => $g->unique('quien')->count(),
        ])->values();
    }

    /**
     * La fila que más se parece por nombre; null si ninguna o si hay empate. Solo se propone: la confirma una persona.
     *
     * @param  Collection<int|string, string>  $nombres
     */
    public static function sugerida(string $clave, Collection $nombres): int|string|null
    {
        $suyas = self::palabras($clave);
        if (! $suyas) {
            return null;
        }
        $puntos = $nombres->map(function (string $nombre) use ($suyas) {
            $de = self::palabras($nombre);
            $comunes = count(array_filter($suyas, fn ($a) => (bool) array_filter($de, fn ($b) => str_starts_with($a, $b) || str_starts_with($b, $a))));

            return $comunes / count($suyas) >= 0.5 ? round($comunes / max(1, count($suyas) + count($de) - $comunes), 4) : 0;
        })->sortDesc();
        $mejor = $puntos->first();

        return $mejor > 0 && $puntos->filter(fn ($x) => $x === $mejor)->count() === 1 ? $puntos->keys()->first() : null;
    }

    /** @return list<string> */
    private static function palabras(string $texto): array
    {
        $p = array_filter(preg_split('/[^A-Z0-9]+/', self::clave($texto)), fn ($x) => $x !== '' && ! in_array($x, self::VACIAS, true));

        return array_values(array_unique(array_map(fn ($x) => self::IGUALES[$x] ?? $x, $p)));
    }

    public static function sumar(iterable $filas, string $campo): string
    {
        return collect($filas)->reduce(fn ($s, $f) => bcadd($s, $f[$campo], 2), '0.00');
    }
}
