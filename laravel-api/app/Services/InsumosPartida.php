<?php

namespace App\Services;

use App\Models\Apu;
use App\Models\ApuComplemento;
use App\Models\ApuRecurso;
use App\Models\Presupuesto;
use App\Models\PresupuestoPartida;
use Illuminate\Support\Collection;

/**
 * «Insumos por partida»: cada recurso de cada APU por el metrado de su partida.
 * No se guarda: se calcula siempre desde los APUs, así que cambia solo cuando
 * se modifica un APU o un metrado.
 */
class InsumosPartida
{
    /** @return array{moneda: string, total: string, sin_apu: array{cuantas: int, monto: string}, partidas: list<array<string, mixed>>, insumos: list<array<string, mixed>>, resumen: list<array<string, mixed>>} */
    public static function de(Presupuesto $presupuesto): array
    {
        $todas = $presupuesto->partidas()->with('apu.recursos')->get();
        $grupos = $todas->filter(fn (PresupuestoPartida $p) => ! str_contains((string) $p->item, '.'))
            ->mapWithKeys(fn (PresupuestoPartida $p) => ['g'.$p->item => trim($p->item.' '.$p->descripcion)]);
        [$conApu, $sinApu] = $todas->where('es_titulo', false)->partition(fn (PresupuestoPartida $p) => $p->apu !== null);
        $sinApu = $sinApu->where('valoriza', true);
        $insumos = $conApu->flatMap(fn (PresupuestoPartida $p) => $p->apu->recursos->map(fn (ApuRecurso $r) => self::fila($p, $r)))->values();

        return [
            'moneda' => $presupuesto->moneda,
            'total' => $presupuesto->total,
            'sin_apu' => ['cuantas' => $sinApu->count(), 'monto' => $sinApu->reduce(fn (string $s, PresupuestoPartida $p) => bcadd($s, (string) ($p->parcial ?? 0), 2), '0.00')],
            'partidas' => $conApu->map(fn (PresupuestoPartida $p) => $p->only(['id', 'item', 'descripcion', 'unidad', 'metrado', 'valoriza']) + [
                'grupo' => $grupos['g'.explode('.', (string) $p->item, 2)[0]] ?? null,
                'rendimiento_unidad' => $p->apu->rendimiento_unidad,
                'rendimiento_mo' => $p->apu->rendimiento_mo,
                'rendimiento_eq' => $p->apu->rendimiento_eq,
            ])->values()->all(),
            'insumos' => $insumos->all(),
            'resumen' => self::resumen($insumos->where('detalle', false)->whereIn('partida_id', $conApu->where('valoriza', true)->pluck('id'))),
        ];
    }

    /**
     * Cada insumo una sola vez (mismo tipo, nombre y unidad, sin mirar tildes ni
     * mayúsculas), sumando las partidas que valorizan. En «%MO» no hay cantidad:
     * sumar porcentajes no dice nada.
     *
     * @param  Collection<int, array<string, mixed>>  $insumos
     * @return list<array<string, mixed>>
     */
    private static function resumen(Collection $insumos): array
    {
        $orden = array_flip(array_keys(Apu::TIPOS));
        $filas = $insumos->groupBy(fn (array $x) => $x['tipo'].'|'.ApuComplemento::clave($x['recurso'], $x['unidad']))
            ->map(function (Collection $suyos, string $clave) {
                $porcentaje = Apu::esPorcentaje($suyos[0]['unidad']);
                $sumar = fn (string $campo, int $d) => $suyos->reduce(fn (string $s, array $x) => bcadd($s, $x[$campo], $d), bcadd('0', '0', $d));
                [$cantidad, $parcial] = [$sumar('cantidad', 6), $sumar('parcial', 4)];
                // A céntimos: 19.73 y 19.7334 son el mismo precio.
                $precios = $suyos->map(fn (array $x) => Apu::redondear($x['precio'], 2))->unique()->sort(fn ($a, $b) => bccomp($a, $b, 2))->values();

                return [
                    'clave' => $clave,
                    'tipo' => $suyos[0]['tipo'],
                    'recurso' => $suyos[0]['recurso'],
                    'unidad' => $suyos[0]['unidad'],
                    'en_horas' => $suyos[0]['en_horas'],
                    'cantidad' => $porcentaje ? null : $cantidad,
                    // Promedio según cuánto se usa en cada partida.
                    'precio' => $porcentaje || bccomp($cantidad, '0', 6) === 0 ? null : Apu::redondear(bcdiv($parcial, $cantidad, 12), 4),
                    'precio_minimo' => $porcentaje ? null : $precios->first(),
                    'precio_maximo' => $porcentaje ? null : $precios->last(),
                    'precios_distintos' => ! $porcentaje && $precios->count() > 1,
                    'parcial' => $parcial,
                    'partidas' => $suyos->map(fn (array $x) => ['partida_id' => $x['partida_id'], 'cantidad' => $porcentaje ? null : $x['cantidad'], 'precio' => $x['precio'], 'parcial' => $x['parcial']])->values()->all(),
                ];
            })->values();
        // El mismo nombre en otra unidad (bolsa y kg) no se puede sumar: se avisa.
        $unidades = $filas->groupBy(fn (array $x) => $x['tipo'].'|'.ApusExcel::comparable($x['recurso']))->map(fn (Collection $g) => $g->pluck('unidad'));

        return $filas->map(fn (array $x) => $x + ['otras_unidades' => $unidades[$x['tipo'].'|'.ApusExcel::comparable($x['recurso'])]->reject(fn ($u) => $u === $x['unidad'])->values()->all()])
            ->sortBy([fn (array $a, array $b) => ($orden[$a['tipo']] ?? 9) <=> ($orden[$b['tipo']] ?? 9), fn (array $a, array $b) => ApusExcel::comparable($a['recurso']) <=> ApusExcel::comparable($b['recurso'])])
            ->values()->all();
    }

    /** Las reglas de la hoja: cantidad × metrado, horas por cuadrilla = horas ÷ cuadrilla y parcial = cantidad × precio. */
    private static function fila(PresupuestoPartida $p, ApuRecurso $r): array
    {
        $metrado = (string) ($p->metrado ?? '0');
        $cantidad = $r->detalle ? '0.000000' : Apu::redondear(bcmul($r->cantidad, $metrado, 14), 6); // solo detalle: no se multiplica
        $porHora = Apu::enHoras($r->unidad);
        $cuadrilla = in_array($r->tipo, ['mano_obra', 'equipo'], true) && $r->cuadrilla !== null && bccomp($r->cuadrilla, '0', 4) > 0 ? $r->cuadrilla : null;

        return [
            'id' => $r->id,
            'partida_id' => $p->id,
            'tipo' => $r->tipo,
            'recurso' => $r->descripcion,
            'detalle' => $r->detalle,
            // En «%MO» es el porcentaje por el metrado, y el precio, la mano de obra de la partida.
            'cantidad' => $cantidad,
            'unidad' => $r->unidad,
            'en_horas' => $porHora,
            'cuadrilla' => $cuadrilla,
            'horas_cuadrilla' => $cuadrilla !== null && $porHora ? Apu::redondear(bcdiv($cantidad, $cuadrilla, 12), 4) : null,
            'precio' => $r->precio,
            'parcial' => Apu::redondear(bcmul(bcmul($r->cantidad, $metrado, 14), $r->precio, 14), 4),
        ];
    }
}
