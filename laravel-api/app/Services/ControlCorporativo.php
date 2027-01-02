<?php

namespace App\Services;

use App\Models\Apu;
use App\Models\Orden;
use App\Models\PresupuestoCorporativo;
use App\Models\PresupuestoCorporativoPartida;
use App\Models\TipoCambio;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Lo presupuestado contra lo gastado en los presupuestos corporativos.
 * - Gastado: órdenes aprobadas o enviadas. En trámite: las que todavía no se
 *   aprueban y lo recibido que espera su orden.
 * - Todo en soles y con IGV, como el presupuesto. Una orden en dólares usa el
 *   tipo de cambio de su fecha; sin él, su monto no se sabe (null).
 * - La orden que hace pasar una partida la decide el gerente.
 */
class ControlCorporativo
{
    /** El cuadro de un presupuesto: cada partida con sus compras. */
    public static function de(PresupuestoCorporativo $p): array
    {
        $p->loadMissing('grupos.partidas.unidad:id,abreviatura');
        $compras = self::compras($p->empresa_id, $p->grupos->flatMap->partidas->pluck('id'))->groupBy('partida_id');
        $grupos = $p->grupos->values()->map(function ($g, $i) use ($compras) {
            $partidas = $g->partidas->values()->map(function ($x, $j) use ($compras, $i) {
                $suyas = $compras->get($x->id, collect());

                return ['id' => $x->id, 'item' => ($i + 1).'.'.($j + 1), 'nombre' => $x->descripcion, 'unidad' => $x->unidad?->abreviatura, 'cantidad' => $x->cantidad]
                    + self::saldo($x->total, $suyas) + ['compras' => $suyas->values()];
            });

            return ['id' => $g->id, 'item' => (string) ($i + 1), 'nombre' => $g->nombre, 'partidas' => $partidas] + self::saldo($g->total, $partidas->flatMap(fn ($x) => $x['compras']));
        });

        return ['grupos' => $grupos, 'total' => self::saldo($p->total, $compras->flatten(1))];
    }

    /** Gastado, en trámite y saldo de cada presupuesto, para la lista. @return Collection<int, array<string, mixed>> por id */
    public static function resumen(Collection $presupuestos): Collection
    {
        $de = PresupuestoCorporativoPartida::whereIn('presupuesto_corporativo_id', $presupuestos->pluck('id'))->pluck('presupuesto_corporativo_id', 'id');
        $compras = $presupuestos->isEmpty() ? collect() : self::compras($presupuestos->first()->empresa_id, $de->keys())->groupBy(fn ($c) => $de[$c['partida_id']]);

        return $presupuestos->keyBy('id')->map(fn ($p) => self::saldo($p->total, $compras->get($p->id, collect())));
    }

    /**
     * Las partidas que esa orden hace pasar de lo presupuestado, contando lo ya
     * gastado. «pasa» = null si falta el tipo de cambio para saberlo.
     *
     * @param  bool  $bloquear  dentro de una transacción: así dos órdenes no usan el mismo saldo a la vez
     * @return list<array{partida_id: int, codigo: string, item: string, nombre: string, presupuestado: float, gastado: float, orden: ?float, pasa: ?float}>
     */
    public static function excede(Orden $orden, bool $bloquear = false): array
    {
        $ids = DB::table('orden_items as oi')->join('requerimiento_items as i', 'i.id', '=', 'oi.requerimiento_item_id')
            ->where('oi.orden_id', $orden->id)->where('oi.vigente', true)->whereNotNull('i.corporativo_partida_id')->distinct()->pluck('i.corporativo_partida_id');
        if ($ids->isEmpty()) {
            return [];
        }
        if ($bloquear) {
            PresupuestoCorporativo::whereIn('id', PresupuestoCorporativoPartida::whereIn('id', $ids)->select('presupuesto_corporativo_id'))->orderBy('id')->lockForUpdate()->get();
        }
        $compras = self::compras($orden->empresa_id, $ids)->groupBy('partida_id');

        return PresupuestoCorporativoPartida::whereIn('id', $ids)->with(['grupo:id,nombre,orden', 'presupuesto'])->get()
            ->sortBy(fn ($x) => [$x->presupuesto_corporativo_id, $x->grupo->orden, $x->orden])->map(function ($x) use ($compras, $orden) {
                [$suyas, $otras] = $compras[$x->id]->partition(fn ($c) => $c['orden_id'] === $orden->id);
                $gastado = self::suma($otras->where('gastado', true));
                $esta = $suyas->contains('monto', null) ? null : self::suma($suyas);

                return ['partida_id' => $x->id, 'codigo' => $x->presupuesto->codigo, 'item' => $x->item, 'nombre' => $x->descripcion, 'presupuestado' => $x->total, 'gastado' => $gastado,
                    'orden' => $esta, 'pasa' => $esta === null ? null : round($gastado + $esta - $x->total, 2)];
            })->filter(fn ($x) => $x['pasa'] === null || $x['pasa'] > 0)->values()->all();
    }

    /** @return array{presupuestado: float, gastado: float, en_tramite: float, saldo: float, sin_orden: int, sin_cambio: int} */
    private static function saldo(float $presupuestado, Collection $compras): array
    {
        $gastado = self::suma($compras->where('gastado', true));
        $tramite = self::suma($compras->where('gastado', false));

        return ['presupuestado' => $presupuestado, 'gastado' => $gastado, 'en_tramite' => $tramite, 'saldo' => round($presupuestado - $gastado - $tramite, 2),
            'sin_orden' => $compras->where('estado', 'sin_orden')->count(), // pedido, todavía sin precio
            'sin_cambio' => $compras->where('estado', '<>', 'sin_orden')->whereNull('monto')->count()];
    }

    private static function suma(Collection $compras): float
    {
        return round($compras->sum('monto'), 2);
    }

    /** Lo pedido con esas partidas (menos lo rechazado y anulado), una fila por orden, por guía sin orden, o sola si todavía no tiene. */
    private static function compras(int $empresaId, Collection $partidas): Collection
    {
        if ($partidas->isEmpty()) {
            return collect();
        }
        $filas = DB::table('requerimiento_items as i')->join('requerimientos as r', 'r.id', '=', 'i.requerimiento_id')
            ->leftJoin('unidades_medida as u', 'u.id', '=', 'i.unidad_medida_id')
            ->leftJoin('orden_items as oi', fn ($j) => $j->on('oi.requerimiento_item_id', '=', 'i.id')->where('oi.vigente', true))
            ->leftJoin('ordenes as o', 'o.id', '=', 'oi.orden_id')->leftJoin('tipos_orden as t', 't.id', '=', 'o.tipo_orden_id')
            ->leftJoin('monedas as m', 'm.id', '=', 'o.moneda_id')->leftJoin('proveedores as pr', 'pr.id', '=', 'o.proveedor_id')
            ->where('r.empresa_id', $empresaId)->whereIn('i.corporativo_partida_id', $partidas)->whereNotIn('r.estado', PedidoPorPartida::NO_CUENTAN)
            ->orderBy('r.fecha')->orderBy('i.id')->orderBy('oi.id')
            ->get(['i.id', 'i.corporativo_partida_id', 'i.descripcion', 'i.cantidad', 'u.abreviatura as unidad', 'r.correlativo', 'r.codigo_area', 'r.anio', 'r.fecha', 'r.area_nombre',
                'oi.cantidad as orden_cantidad', 'oi.total', 'o.id as orden_id', 'o.correlativo as orden_correlativo', 'o.anio as orden_anio', 'o.fecha as orden_fecha', 'o.estado',
                'o.incluye_igv', 't.abreviatura as tipo', 'm.codigo as moneda', 'pr.razon_social as proveedor']);
        $recibidos = $filas->isEmpty() ? collect() : OrdenDesdeRecepcion::sinOrden($empresaId);
        // Las que el gerente aprobó a sabiendas de que pasaban: «orden|partida» => quién.
        $pasadas = DB::table('orden_aprobaciones')->whereIn('orden_id', $filas->pluck('orden_id')->filter()->unique())->where('quien', Orden::MODO_GERENTE)->whereNotNull('pasa_presupuesto')
            ->get(['orden_id', 'nombre', 'pasa_presupuesto'])->flatMap(fn ($a) => collect(json_decode($a->pasa_presupuesto, true))->mapWithKeys(fn ($x) => [$a->orden_id.'|'.$x['partida_id'] => $a->nombre]));
        $cambios = [];
        $soles = function (string $total, bool $conIgv, string $moneda, string $fecha) use ($empresaId, &$cambios): ?float {
            $monto = $conIgv ? $total : bcmul($total, bcadd('1', (string) Orden::IGV, 2), 8);
            if ($moneda !== 'PEN') {
                $cambio = $moneda === 'USD' ? ($cambios[$fecha] ??= TipoCambio::vigente($empresaId, $fecha)?->valor) : null;
                if ($cambio === null || bccomp($cambio, '0', 3) <= 0) {
                    return null;
                }
                $monto = bcmul($monto, $cambio, 8);
            }

            return (float) Apu::redondear($monto, 2);
        };

        return $filas->groupBy('id')->flatMap(function (Collection $suyas) use ($recibidos, $soles, $pasadas) {
            $l = $suyas[0];
            $base = ['partida_id' => $l->corporativo_partida_id, 'requerimiento' => ControlGasto::numeroRequerimiento($l), 'fecha' => $l->fecha, 'area' => $l->area_nombre, 'descripcion' => $l->descripcion, 'unidad' => $l->unidad];
            $salen = $suyas->whereNotNull('orden_id')->map(fn ($o) => $base + [
                'cantidad' => (float) $o->orden_cantidad, 'orden_id' => $o->orden_id, 'orden' => trim($o->tipo.' '.Orden::formatoNumero($o->orden_correlativo, $o->orden_anio)),
                'guia' => null, 'proveedor' => $o->proveedor, 'estado' => $o->estado, 'estado_texto' => Orden::ESTADOS[$o->estado],
                'gastado' => in_array($o->estado, ControlGasto::GASTADO, true), 'monto' => $soles($o->total, $o->incluye_igv, trim($o->moneda), $o->orden_fecha),
                'paso' => $pasadas->get($o->orden_id.'|'.$o->corporativo_partida_id),
            ])->concat($recibidos->get($l->id, collect())->map(fn ($g) => $base + [
                'cantidad' => (float) $g->cantidadParaOrden(), 'orden_id' => null, 'orden' => null, 'guia' => $g->envio->guia, 'proveedor' => $g->envio->proveedor?->razon_social,
                'estado' => 'recibido', 'estado_texto' => 'Recibido, sin orden', 'gastado' => false,
                'monto' => $soles(Apu::redondear(bcmul($g->cantidadParaOrden(), $g->precio, 8), 2), $g->envio->incluye_igv, $g->envio->moneda->codigo, $g->listoDesde()->copy()->setTimezone('America/Lima')->toDateString()),
            ]));

            return $salen->isNotEmpty() ? $salen->values() : [$base + ['cantidad' => (float) $l->cantidad, 'orden_id' => null, 'orden' => null, 'guia' => null, 'proveedor' => null,
                'estado' => 'sin_orden', 'estado_texto' => 'Sin orden todavía', 'gastado' => false, 'monto' => null]];
        })->values();
    }
}
