<?php

namespace App\Services;

use App\Models\Apu;
use App\Models\ApuRecurso;
use App\Models\Presupuesto;
use App\Models\PresupuestoPartida;

/**
 * «Insumos por partida»: cada recurso de cada APU por el metrado de su partida.
 * No se guarda: se calcula siempre desde los APUs, así que cambia solo cuando
 * se modifica un APU o un metrado.
 */
class InsumosPartida
{
    /** @return array{moneda: string, total: string, sin_apu: array{cuantas: int, monto: string}, partidas: list<array<string, mixed>>, insumos: list<array<string, mixed>>} */
    public static function de(Presupuesto $presupuesto): array
    {
        $todas = $presupuesto->partidas()->with('apu.recursos')->get();
        $grupos = $todas->filter(fn (PresupuestoPartida $p) => ! str_contains((string) $p->item, '.'))
            ->mapWithKeys(fn (PresupuestoPartida $p) => ['g'.$p->item => trim($p->item.' '.$p->descripcion)]);
        [$conApu, $sinApu] = $todas->where('es_titulo', false)->partition(fn (PresupuestoPartida $p) => $p->apu !== null);
        $sinApu = $sinApu->where('valoriza', true);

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
            'insumos' => $conApu->flatMap(fn (PresupuestoPartida $p) => $p->apu->recursos->map(fn (ApuRecurso $r) => self::fila($p, $r)))->values()->all(),
        ];
    }

    /** Las reglas de la hoja: cantidad × metrado, horas por cuadrilla = horas ÷ cuadrilla y parcial = cantidad × precio. */
    private static function fila(PresupuestoPartida $p, ApuRecurso $r): array
    {
        $metrado = (string) ($p->metrado ?? '0');
        $cantidad = Apu::redondear(bcmul($r->cantidad, $metrado, 14), 6);
        $porHora = Apu::enHoras($r->unidad);
        $cuadrilla = in_array($r->tipo, ['mano_obra', 'equipo'], true) && $r->cuadrilla !== null && bccomp($r->cuadrilla, '0', 4) > 0 ? $r->cuadrilla : null;

        return [
            'id' => $r->id,
            'partida_id' => $p->id,
            'tipo' => $r->tipo,
            'recurso' => $r->descripcion,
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
