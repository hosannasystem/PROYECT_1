<?php

namespace App\Services;

use App\Models\Apu;
use App\Models\ContratoAlquilerItem;
use App\Models\EquipoParte;
use App\Models\EquipoParteTiempo;
use App\Models\Proyecto;
use App\Models\ValorizacionProveedor;
use App\Models\ValorizacionProveedorItem;

/**
 * Calcula la valorización de equipos, con las dos hojas del modelo: «equipos»
 * (horas, disponibilidad y monto de cada uno) y «resumen» (contratado,
 * acumulado anterior, periodo actual y acumulado actual).
 *
 *   trabajadas = horómetro − calentamiento − mantenimiento y otros no productivos
 *     ± otras consideraciones en horas
 *   horas a pagar = horas mínimas a pagar, si se digitaron; si no, las pagadas
 *     (que son las trabajadas, salvo que se corrijan)
 *   monto = horas a pagar × tarifa del contrato (sin IGV)
 *   penalidad = % del monto según la disponibilidad
 *   a facturar = total − penalidad ± consideraciones en monto + adelanto − amortización;  + IGV = a pagar
 */
class HojaValorizacionProveedor
{
    /** Disponibilidad menor que => % de penalidad (tabla de la hoja modelo). */
    public const PENALIDADES = [[80, 7.5], [85, 5], [90, 2.5]];

    private const CALENTAMIENTO = 'CE';

    private const MESES = ['Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Setiembre', 'Octubre', 'Noviembre', 'Diciembre'];

    public static function calcular(ValorizacionProveedor $v): array
    {
        $c = $v->contrato->loadMissing(['items.equipo.dato', 'moneda']);
        [$desde, $hasta] = [$v->desde->toDateString(), $v->hasta->toDateString()];
        $dias = (int) $v->desde->diffInDays($v->hasta) + 1;
        $anteriores = ValorizacionProveedor::where('contrato_alquiler_id', $c->id)->where('estado', 'aprobada')->where('numero', '<', $v->numero)->orderBy('numero')->with('items')->get();
        // Lo cobrado antes de usar el sistema está en la primera (que puede ser esta).
        $inicio = $anteriores->first() ?? $v;
        $equipos = $c->items->map(fn (ContratoAlquilerItem $i) => self::equipo($v->proyecto, $i, $v->items->firstWhere('contrato_alquiler_item_id', $i->id), $desde, $hasta, $dias))->all();
        $filas = $c->items->map(function (ContratoAlquilerItem $i, int $k) use ($anteriores, $inicio, $equipos) {
            $antes = $inicio->items->firstWhere('contrato_alquiler_item_id', $i->id);
            $mias = $anteriores->flatMap(fn ($a) => $a->hoja['equipos'])->where('item_id', $i->id);
            $ant = ['cantidad' => round(($antes?->anterior_horas ?? 0) + $mias->sum('horas'), 2), 'monto' => round(($antes?->anterior_monto ?? 0) + $mias->sum('monto'), 2)];
            $act = ['cantidad' => $equipos[$k]['horas'], 'monto' => $equipos[$k]['monto']];

            return [
                'item_id' => $i->id, 'concepto' => $i->concepto, 'unidad' => ContratoAlquilerItem::UNIDAD,
                'contratado' => ['cantidad' => (float) $i->cantidad, 'precio' => (float) $i->precio, 'monto' => $i->total()],
                'anterior' => $ant, 'actual' => $act,
                'acumulado' => ['cantidad' => round($ant['cantidad'] + $act['cantidad'], 2), 'monto' => round($ant['monto'] + $act['monto'], 2)],
            ];
        })->all();

        $igv = (float) $c->igv;
        $m = $c->montos();
        $actual = self::pie(array_sum(array_column($equipos, 'monto')), array_sum(array_column($equipos, 'penalidad')), array_sum(array_column($equipos, 'ajuste_monto')), $v->adelanto, $v->amortizacion, $igv);
        $anterior = self::pie($inicio->items->sum('anterior_monto'), 0, 0, $inicio->anterior_adelanto, $inicio->anterior_amortizacion, $igv);
        foreach ($anteriores as $a) {
            $anterior = self::sumar($anterior, $a->hoja['pie']['actual']);
        }

        return [
            'numero' => $v->numero, 'fecha' => $v->fecha->toDateString(), 'desde' => $desde, 'hasta' => $hasta, 'dias' => $dias,
            'periodo' => self::MESES[$v->hasta->month - 1].'-'.$v->hasta->format('y'),
            'contrato' => $c->only(['numero', 'proveedor', 'proveedor_ruc', 'descripcion']) + ['desde' => $c->desde->toDateString(), 'hasta' => $c->hasta->toDateString(), 'moneda' => $c->moneda->codigo, 'simbolo' => $c->moneda->simbolo, 'igv' => $igv],
            'equipos' => $equipos,
            'resumen' => $filas,
            'pie' => [
                'contratado' => ['total' => $m['total'], 'penalidad' => 0.0, 'ajustes' => 0.0, 'adelanto' => $m['adelanto'], 'amortizacion' => $m['amortizacion'], 'facturar' => $m['facturar'], 'igv' => $m['igv'], 'pagar' => $m['pagar']],
                'anterior' => $anterior, 'actual' => $actual, 'acumulado' => self::sumar($anterior, $actual),
            ],
            'avisos' => self::avisos($equipos, $filas),
        ];
    }

    private static function equipo(Proyecto $p, ContratoAlquilerItem $i, ?ValorizacionProveedorItem $d, string $desde, string $hasta, int $dias): array
    {
        $h = self::horas($p, $i->equipo_id, $desde, $hasta);
        $calentamiento = $d?->calentamiento ?? $h['calentamiento'];
        $mantenimiento = $d?->mantenimiento ?? $h['mantenimiento'];
        $trabajadas = round($h['horometro'] - $calentamiento - $mantenimiento + self::ajuste($d, 'horas'), 2);
        $pagadas = $d?->horas_pagadas ?? $trabajadas;
        $horas = round($d?->horas_minimas_pagar ?? $pagadas, 2);
        $no = (float) ($d?->dias_no_disponibles ?? 0);
        $si = round($dias - $no, 2);
        $disponibilidad = round($si * 100 / $dias, 4);
        $pct = collect(self::PENALIDADES)->first(fn ($x) => $disponibilidad < $x[0])[1] ?? 0;
        $monto = self::por($horas, (float) $i->precio);
        $penalidad = self::por($monto, $pct / 100);
        $ajuste = self::ajuste($d, 'monto');

        return [
            'item_id' => $i->id, 'codigo' => $i->equipo->codigo, 'equipo' => PartesEquipos::nombreEquipo($i->equipo), 'precio' => (float) $i->precio,
            'horas_minimas' => $i->horas_minimas === null ? null : (float) $i->horas_minimas,
            'dias' => $dias, 'dias_no_disponibles' => $no, 'dias_disponibles' => $si, 'disponibilidad' => $disponibilidad,
            // Las mínimas son al mes: en un periodo corto, la parte que le toca.
            'minimas_equivalentes' => $i->horas_minimas === null ? null : round((float) $i->horas_minimas * $si / ($dias >= 28 ? $dias : 30), 2),
            'inicial' => $h['inicial'], 'final' => $h['final'], 'horometro' => $h['horometro'], 'partes' => $h['partes'],
            'calentamiento' => $calentamiento, 'mantenimiento' => $mantenimiento, 'trabajadas' => $trabajadas, 'pagadas' => $pagadas,
            // Lo que decía el sistema antes de corregirlo, para quien aprueba.
            'sistema' => ['calentamiento' => $h['calentamiento'], 'mantenimiento' => $h['mantenimiento'], 'pagadas' => $trabajadas],
            'minimas_pagar' => $d?->horas_minimas_pagar, 'horas' => $horas,
            'monto' => $monto, 'penalidad_pct' => $pct, 'penalidad' => $penalidad, 'ajuste_monto' => $ajuste, 'neto' => round($monto - $penalidad + $ajuste, 2),
            'consideraciones' => $d?->consideraciones ?? [],
            'observacion' => $d?->observacion, 'aviso_partes' => $h['aviso'], 'salto' => $h['salto'],
        ];
    }

    /** Suma de las otras consideraciones en 'horas' o en 'monto', con su signo. */
    private static function ajuste(?ValorizacionProveedorItem $d, string $sobre): float
    {
        return round(collect($d?->consideraciones)->sum(function ($c) use ($sobre) {
            [$que, $signo] = ValorizacionProveedorItem::CONSIDERACIONES[$c['tipo']];

            return $que === $sobre ? $signo * $c['cantidad'] : 0;
        }), 2);
    }

    /** Horas de los partes APROBADOS (las mismas del resumen de horómetro). */
    private static function horas(Proyecto $p, int $equipoId, string $desde, string $hasta): array
    {
        $partes = EquipoParte::where('proyecto_id', $p->id)->where('equipo_id', $equipoId)->whereBetween('fecha', [$desde, $hasta])->whereNotNull('aprobado_en')
            ->with('tiempos')->orderBy('fecha')->orderBy('turno')->get();
        $tiempos = $partes->flatMap->tiempos;
        $encendido = fn ($x) => round($x->sum(fn (EquipoParteTiempo $t) => EquipoParteTiempo::encendido($t->tramos)), 2);
        $calentamiento = $encendido($tiempos->where('codigo', self::CALENTAMIENTO));
        $horometro = round($partes->sum(fn (EquipoParte $x) => $x->total() ?? 0), 2);
        [$inicial, $final] = [$partes->first()?->lectura_inicial, $partes->last()?->lectura_final];

        return [
            'inicial' => $inicial, 'final' => $final, 'horometro' => $horometro, 'partes' => $partes->count(),
            'calentamiento' => $calentamiento, 'mantenimiento' => round($encendido($tiempos) - $calentamiento, 2),
            // Horas que avanzó el horómetro entre un parte y otro, sin parte aprobado.
            'salto' => $inicial === null || $final === null ? 0.0 : round($final - $inicial - $horometro, 2),
            'aviso' => ResumenHorometro::sinAprobar($p, $equipoId, $desde, $hasta),
        ];
    }

    private static function avisos(array $equipos, array $filas): array
    {
        $r = [];
        foreach ($equipos as $k => $e) {
            if ($e['aviso_partes']) {
                $r[] = "{$e['codigo']}: {$e['aviso_partes']} Si después se aprueban, ya no entrarán en esta valorización ni en la siguiente.";
            }
            if ($e['partes'] === 0) {
                $r[] = "{$e['codigo']}: no tiene partes aprobados en el periodo.";
            }
            if (abs($e['salto']) >= 0.01) {
                $r[] = "{$e['codigo']}: entre los partes, el horómetro salta ".number_format($e['salto'], 2).' h que no están en ningún parte aprobado. No se pagan.';
            }
            if ($filas[$k]['acumulado']['cantidad'] > $filas[$k]['contratado']['cantidad']) {
                $r[] = "{$e['codigo']}: el acumulado (".number_format($filas[$k]['acumulado']['cantidad'], 2).' h) pasa de las horas contratadas ('.number_format($filas[$k]['contratado']['cantidad'], 2).' h).';
            }
        }

        return $r;
    }

    private static function pie(float $total, float $penalidad, float $ajustes, float $adelanto, float $amortizacion, float $igv): array
    {
        $facturar = round($total - $penalidad + $ajustes + $adelanto - $amortizacion, 2);
        $i = self::por($facturar, $igv / 100);

        return ['total' => round($total, 2), 'penalidad' => round($penalidad, 2), 'ajustes' => round($ajustes, 2), 'adelanto' => $adelanto, 'amortizacion' => $amortizacion, 'facturar' => $facturar, 'igv' => $i, 'pagar' => round($facturar + $i, 2)];
    }

    private static function sumar(array $a, array $b): array
    {
        return collect($a)->map(fn ($x, $k) => round($x + $b[$k], 2))->all();
    }

    private static function por(float $a, float $b): float
    {
        $menos = $a < 0; // Apu::redondear es para montos positivos
        $r = (float) Apu::redondear(bcmul(number_format(abs($a), 4, '.', ''), number_format($b, 6, '.', ''), 8), 2);

        return $menos ? -$r : $r;
    }
}
