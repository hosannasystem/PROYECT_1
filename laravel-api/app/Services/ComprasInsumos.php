<?php

namespace App\Services;

use App\Models\ApuComplemento;
use App\Models\Orden;
use App\Models\Presupuesto;
use App\Models\PresupuestoPartida;
use App\Models\RequerimientoItemReparto;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Cada material del presupuesto: lo previsto en los APUs contra lo pedido en los
 * requerimientos y lo comprado, en la unidad del APU. Solo cantidades: los
 * precios de compra se ven en «Control del gasto».
 * - Pedido: todos los requerimientos, menos los rechazados y anulados.
 * - Comprado: lo pedido que ya tiene una orden aprobada o enviada al proveedor.
 */
class ComprasInsumos
{
    /** estado => cómo se lee. */
    public const ESTADOS = [
        'pasa' => 'Pasa lo presupuestado',
        'sin_pedir' => 'Sin pedir',
        'falta_pedir' => 'Falta pedir',
        'falta_comprar' => 'Falta comprar',
        'completo' => 'Completo',
    ];

    /** Se pide con 3 decimales: menos de una milésima es solo redondeo. */
    private const MILESIMA = '0.001';

    /** @return array{filas: list<array<string, mixed>>, fuera: list<array<string, mixed>>} */
    public static function de(Presupuesto $presupuesto): array
    {
        $partidas = $presupuesto->partidas()->where('es_titulo', false)->with('apu.recursos')->get();
        $complementos = ApuComplemento::whereIn('presupuesto_partida_id', $partidas->pluck('id'))->orderBy('orden')->get()->groupBy('presupuesto_partida_id');
        $lineas = self::lineas($partidas->pluck('id'));
        $porPartida = $lineas->whereNotNull('insumo_clave')->groupBy(['presupuesto_partida_id', 'insumo_clave']);

        $sueltas = $partidas->flatMap(function (PresupuestoPartida $p) use ($complementos, $porPartida) {
            $pedidos = $porPartida[$p->id] ?? collect();
            // Si la partida no se valoriza no hay nada previsto: solo sale lo que ya se pidió.
            $previstos = $p->valoriza ? ApuComplemento::dePartida($p, $complementos[$p->id] ?? collect())->whereNotNull('necesita')
                ->keyBy(fn (array $x) => ApuComplemento::clave($x['insumo'], $x['unidad'])) : collect();

            // Un material con detalles ya no se pide: solo sale si se pidió antes.
            return $previstos->reject(fn (array $x, string $clave) => $x['reemplazado'] && ! isset($pedidos[$clave]))->keys()->concat($pedidos->keys())->unique()->map(function (string $clave) use ($p, $previstos, $pedidos) {
                $x = $previstos[$clave] ?? null;
                $suyos = $pedidos[$clave] ?? collect();
                $pedido = self::sumar($suyos, 'en_apu');
                $tope = match (true) {
                    ! $x => '0.0000',
                    $x['detalle'] => $pedido, // solo detalle: no tiene tope
                    default => PedidoPorPartida::previsto($x),
                };

                return [
                    'clave' => $clave, 'insumo' => $x['insumo'] ?? $suyos[0]->insumo, 'unidad' => $x['unidad'] ?? $suyos[0]->insumo_unidad,
                    'partida_id' => $p->id, 'item' => $p->item, 'descripcion' => $p->descripcion,
                    'previsto' => match (true) {
                        ! $x => '0.0000',
                        $x['detalle'] => $x['referencia'],
                        $x['reemplazado'] => $pedido,
                        default => $x['necesita'],
                    }, 'tope' => $tope, 'pedido' => $pedido, 'comprado' => self::sumar($suyos, 'comprado'),
                    'pasa' => self::hay(bcsub($pedido, $tope, 4)),
                    'pedidos' => $suyos->map(fn (object $l) => self::linea($l, $p))->values(),
                ];
            });
        });

        return [
            'filas' => $sueltas->groupBy('clave')->map(fn (Collection $suyas, string $clave) => self::fila($clave, $suyas))
                ->sortBy(fn (array $f) => $f['clave'], SORT_NATURAL)->values()->all(),
            // Pedido para una partida, pero que no está en su APU.
            'fuera' => $lineas->whereNull('insumo_clave')->map(fn (object $l) => self::linea($l, $partidas->firstWhere('id', $l->presupuesto_partida_id)))->values()->all(),
        ];
    }

    private static function fila(string $clave, Collection $suyas): array
    {
        $suma = fn (string $campo) => $suyas->reduce(fn (string $s, array $x) => bcadd($s, $x[$campo], 4), '0.0000');
        [$previsto, $tope, $pedido, $comprado] = array_map($suma, ['previsto', 'tope', 'pedido', 'comprado']);
        $faltaPedir = self::positivo(bcsub($previsto, $pedido, 4));
        $faltaComprar = self::positivo(bcsub($pedido, $comprado, 4));

        return [
            'clave' => $clave, 'insumo' => $suyas[0]['insumo'], 'unidad' => $suyas[0]['unidad'],
            'previsto' => $previsto, 'pedido' => $pedido, 'comprado' => $comprado,
            'falta_pedir' => $faltaPedir, 'falta_comprar' => $faltaComprar,
            'estado' => match (true) {
                self::hay(bcsub($pedido, $tope, 4)) => 'pasa',
                ! self::hay($pedido) => 'sin_pedir',
                self::hay($faltaPedir) => 'falta_pedir',
                self::hay($faltaComprar) => 'falta_comprar',
                default => 'completo',
            },
            // En total alcanza, pero a alguna partida se le cargó de más.
            'pasa_partida' => $suyas->contains('pasa', true),
            'partidas' => $suyas->map(fn (array $x) => array_diff_key($x, array_flip(['clave', 'insumo', 'unidad', 'tope', 'pedidos'])))->values()->all(),
            'pedidos' => $suyas->flatMap(fn (array $x) => $x['pedidos'])->values()->all(),
        ];
    }

    private static function lineas(Collection $partidas): Collection
    {
        // Lo que llegó en varias guías puede tener varias órdenes: sale una línea por orden y lo pedido se cuenta en la primera.
        $vistos = [];

        return DB::query()->fromSub(RequerimientoItemReparto::cargas(), 'c')->join('requerimiento_items as i', 'i.id', '=', 'c.requerimiento_item_id')->join('requerimientos as r', 'r.id', '=', 'i.requerimiento_id')
            ->leftJoin('unidades_medida as u', 'u.id', '=', 'i.unidad_medida_id')
            ->leftJoin('orden_items as oi', fn ($j) => $j->on('oi.requerimiento_item_id', '=', 'i.id')->where('oi.vigente', true))
            ->leftJoin('ordenes as o', 'o.id', '=', 'oi.orden_id')->leftJoin('tipos_orden as t', 't.id', '=', 'o.tipo_orden_id')
            ->whereIn('c.presupuesto_partida_id', $partidas)->whereNull('c.recurso_clave')->whereNotIn('r.estado', PedidoPorPartida::NO_CUENTAN)
            ->orderBy('r.fecha')->orderBy('i.id')->orderBy('c.reparto_id')->orderBy('oi.id')
            ->get(['i.id', 'c.reparto_id', 'c.presupuesto_partida_id', 'c.insumo_clave', 'c.insumo', 'c.insumo_unidad', 'c.equivale', 'i.descripcion', 'c.cantidad', 'c.necesita', 'c.antes', 'i.cantidad as item_cantidad', 'u.abreviatura as unidad',
                'r.correlativo', 'r.codigo_area', 'r.anio', 'r.fecha', 'r.area_nombre', 'oi.cantidad as orden_cantidad',
                'o.correlativo as orden_correlativo', 'o.anio as orden_anio', 'o.estado as orden_estado', 't.abreviatura as orden_tipo'])
            ->each(function (object $l) use (&$vistos) {
                $l->aprobada = in_array($l->orden_estado, ControlGasto::GASTADO, true);
                $carga = $l->id.'|'.$l->reparto_id;
                $l->en_apu = isset($vistos[$carga]) ? '0.0000' : bcmul($l->necesita, $l->equivale ?? '1', 4);
                $vistos[$carga] = true;
                if ($l->orden_cantidad !== null) {
                    $l->orden_cantidad = RequerimientoItemReparto::parte($l, $l->orden_cantidad, 3);
                }
                $l->comprado = $l->aprobada ? bcmul($l->orden_cantidad, $l->equivale ?? '1', 4) : '0.0000';
            });
    }

    private static function linea(object $l, PresupuestoPartida $p): array
    {
        return [
            'requerimiento' => ControlGasto::numeroRequerimiento($l), 'fecha' => $l->fecha, 'area' => $l->area_nombre, 'item' => $p->item,
            'descripcion' => $l->descripcion, 'cantidad' => $l->necesita, 'unidad' => $l->unidad,
            'de' => $l->reparto_id === null ? null : $l->item_cantidad, // el ítem completo, si es para varias partidas
            'orden' => $l->orden_estado === null ? null : ['numero' => $l->orden_tipo.' '.Orden::formatoNumero($l->orden_correlativo, $l->orden_anio),
                'estado_texto' => Orden::ESTADOS[$l->orden_estado], 'aprobada' => $l->aprobada, 'cantidad' => $l->orden_cantidad],
        ];
    }

    private static function sumar(Collection $lineas, string $campo): string
    {
        return $lineas->reduce(fn (string $s, object $l) => bcadd($s, $l->{$campo}, 4), '0.0000');
    }

    private static function hay(string $cantidad): bool
    {
        return bccomp($cantidad, self::MILESIMA, 4) >= 0;
    }

    private static function positivo(string $cantidad): string
    {
        return self::hay($cantidad) ? $cantidad : '0.0000';
    }
}
