<?php

namespace App\Services;

use App\Models\Apu;
use App\Models\Orden;
use App\Models\Presupuesto;
use App\Models\Proyecto;
use App\Models\Valorizacion;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Lo que se cobra en cada valorización: los metrados de ResumenMetrados por el
 * precio de su partida y, al pie, gastos generales, utilidad, otros costos e IGV.
 *
 * - Cada monto se calcula sobre lo acumulado y se le resta lo ya cobrado con el
 *   mismo precio: así, al llegar al 100 %, la suma da justo el presupuesto.
 * - Gastos generales y utilidad van en proporción al costo directo.
 * - Otros costos los escribe Control de proyecto, sin pasar de los del presupuesto.
 * - Una valorización cerrada conserva sus precios y montos: si luego cambia el
 *   presupuesto, lo nuevo vale desde la que sigue abierta.
 */
class MontosValorizacion
{
    private const CERO = '0.00';

    /**
     * La valorización $v con su presupuesto, lo anterior, lo actual, lo acumulado y el saldo.
     *
     * @param  Collection<int, Valorizacion>  $todas  de la 1 a la última
     * @return array{filas: list<array<string, mixed>>, pie: list<array<string, mixed>>, por_valorizacion: array<int, array<string, string>>}  por_valorizacion: lo del pie de cada una, por id
     */
    public static function de(Proyecto $proyecto, Presupuesto $presupuesto, Collection $todas, Valorizacion $v): array
    {
        $vals = $todas->where('numero', '<=', $v->numero)->values();
        $fijos = DB::table('valorizacion_metrados')->whereIn('valorizacion_id', $vals->pluck('id'))->whereNotNull('monto')->get()->groupBy('presupuesto_partida_id')->map->keyBy('valorizacion_id');
        $precios = $presupuesto->partidas()->get(['id', 'precio', 'parcial'])->keyBy('id');
        $directo = $vals->mapWithKeys(fn ($x) => [$x->id => self::CERO])->all();
        $filas = [];
        foreach (ResumenMetrados::filas($proyecto, $presupuesto, $vals) as $f) {
            $base = array_intersect_key($f, array_flip(['id', 'item', 'nivel', 'es_titulo', 'descripcion', 'unidad', 'metrado']));
            if ($f['es_titulo']) {
                $filas[] = $base + ['presupuesto' => self::CERO, 'anterior' => self::CERO, 'actual' => self::CERO, 'acumulado' => self::CERO, 'saldo' => self::CERO];

                continue;
            }
            $precio = $precios[$f['id']]->precio ?? '0';
            $parcial = $precios[$f['id']]->parcial ?? self::CERO;
            [$hecho, $antes, $cobrado, $monto, $suPrecio] = ['0.0000', '0.0000', self::CERO, self::CERO, $precio];
            foreach ($vals as $x) {
                $antes = $hecho;
                $cobrado = bcadd($cobrado, $monto, 2);
                $hecho = bcadd($hecho, $f['ejecutado']->{$x->numero} ?? '0', 4);
                $fijo = self::estaFija($x) ? $fijos[$f['id']][$x->id] ?? null : null;
                $monto = self::estaFija($x) ? $fijo->monto ?? self::CERO : bcsub(self::por($precio, $hecho), self::por($precio, $antes), 2);
                $suPrecio = $fijo->precio ?? $precio;
                $directo[$x->id] = bcadd($directo[$x->id], $monto, 2);
            }
            $filas[] = $base + ['precio' => $suPrecio, 'presupuesto' => $parcial, 'anterior' => $cobrado, 'actual' => $monto, 'acumulado' => bcadd($cobrado, $monto, 2),
                // Lo que falta, al precio de hoy.
                'saldo' => bcsub($parcial, self::por($precio, $hecho), 2),
                'metrado_anterior' => $antes, 'metrado_actual' => bcsub($hecho, $antes, 4), 'metrado_acumulado' => $hecho, 'metrado_saldo' => $f['saldo']];
        }

        return ['filas' => self::conTitulos($filas)] + self::pie($presupuesto, $vals, $directo);
    }

    /** Lo que se guarda al cerrar: el precio y monto de cada partida, y los del pie. @return array{partidas: Collection, montos: array<string, string>} */
    public static function porCerrar(Proyecto $proyecto, Presupuesto $presupuesto, Collection $todas, Valorizacion $v): array
    {
        $d = self::de($proyecto, $presupuesto, $todas, $v);
        $pie = collect($d['pie'])->pluck('actual', 'clave');

        return ['partidas' => collect($d['filas'])->where('es_titulo', false)->mapWithKeys(fn ($f) => [$f['id'] => ['precio' => $f['precio'], 'monto' => $f['actual']]]),
            'montos' => $pie->only(['costo_directo', 'gastos_generales', 'utilidad', 'igv'])->all()];
    }

    /** Cuánto de «otros costos» del presupuesto puede llevar esa valorización, sin lo de las demás. */
    public static function otrosLibre(Presupuesto $presupuesto, Collection $todas, Valorizacion $v): string
    {
        $libre = $todas->where('id', '<>', $v->id)->reduce(fn ($t, $x) => bcsub($t, $x->otros_costos, 2), $presupuesto->otros_costos ?? self::CERO);

        return bccomp($libre, '0', 2) > 0 ? $libre : self::CERO;
    }

    private static function estaFija(Valorizacion $v): bool
    {
        return $v->cerrado_en !== null && $v->costo_directo !== null;
    }

    private static function por(string $precio, string $metrado): string
    {
        return Apu::redondear(bcmul($precio, $metrado, 12), 2);
    }

    /** Cada título suma las partidas que tiene debajo. */
    private static function conTitulos(array $filas): array
    {
        $titulos = [];
        foreach ($filas as $i => $f) {
            $titulos = array_filter($titulos, fn ($n) => $n < $f['nivel'], ARRAY_FILTER_USE_KEY);
            if ($f['es_titulo']) {
                $titulos[$f['nivel']] = $i;

                continue;
            }
            foreach ($titulos as $t) {
                foreach (['presupuesto', 'anterior', 'actual', 'acumulado', 'saldo'] as $c) {
                    $filas[$t][$c] = bcadd($filas[$t][$c], $f[$c], 2);
                }
            }
        }

        return $filas;
    }

    /** @param  array<int, string>  $directo  costo directo de cada valorización, por id */
    private static function pie(Presupuesto $presupuesto, Collection $vals, array $directo): array
    {
        $r = $presupuesto->resumen();
        $claves = ['costo_directo', 'gastos_generales', 'utilidad', 'otros_costos', 'subtotal', 'igv', 'total'];
        $anterior = $actual = array_fill_keys($claves, self::CERO);
        $cada = [];
        foreach ($vals as $v) {
            foreach ($claves as $c) {
                $anterior[$c] = bcadd($anterior[$c], $actual[$c], 2);
            }
            if (self::estaFija($v)) {
                $x = $v->only(['costo_directo', 'gastos_generales', 'utilidad', 'igv']);
            } else {
                $x = ['costo_directo' => $directo[$v->id]];
                // La parte que toca hasta aquí, menos la que tocaba antes.
                $hasta = bcadd($anterior['costo_directo'], $x['costo_directo'], 2);
                foreach (['gastos_generales', 'utilidad'] as $c) {
                    $parte = fn (string $cd) => bccomp($r['costo_directo'], '0', 2) > 0 ? Apu::redondear(bcdiv(bcmul($r[$c] ?? '0', $cd, 8), $r['costo_directo'], 12), 2) : self::CERO;
                    $x[$c] = bcsub($parte($hasta), $parte($anterior['costo_directo']), 2);
                }
            }
            $x['otros_costos'] = $v->otros_costos;
            $x['subtotal'] = array_reduce(['costo_directo', 'gastos_generales', 'utilidad', 'otros_costos'], fn ($t, $c) => bcadd($t, $x[$c], 2), self::CERO);
            $x['igv'] ??= Apu::redondear(bcmul($x['subtotal'], (string) Orden::IGV, 6), 2);
            $x['total'] = bcadd($x['subtotal'], $x['igv'], 2);
            $actual = $cada[$v->id] = $x;
        }
        $pct = fn (?string $p) => $p === null ? null : (float) $p;
        $nombres = ['costo_directo' => ['Costo directo', null], 'gastos_generales' => ['Gastos generales', $pct($r['gastos_porcentaje'])], 'utilidad' => ['Utilidad', $pct($r['utilidad_porcentaje'])],
            'otros_costos' => ['Otros costos', null], 'subtotal' => ['Subtotal', null], 'igv' => ['IGV', Orden::IGV * 100], 'total' => ['Total', null]];

        return ['por_valorizacion' => $cada, 'pie' => array_map(function (string $c) use ($r, $anterior, $actual, $nombres) {
            $acumulado = bcadd($anterior[$c], $actual[$c], 2);
            $total = $r[$c] ?? self::CERO;

            return ['clave' => $c, 'concepto' => $nombres[$c][0], 'porcentaje' => $nombres[$c][1], 'presupuesto' => bcadd($total, '0', 2), 'anterior' => $anterior[$c], 'actual' => $actual[$c],
                'acumulado' => $acumulado, 'saldo' => bcsub($total, $acumulado, 2)];
        }, $claves)];
    }
}
