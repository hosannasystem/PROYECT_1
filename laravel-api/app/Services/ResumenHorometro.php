<?php

namespace App\Services;

use App\Models\Equipo;
use App\Models\EquipoAsignacion;
use App\Models\EquipoParte;
use App\Models\EquipoParteTiempo;
use App\Models\Proyecto;
use Illuminate\Support\Collection;

/**
 * «Resumen de horómetro» de un equipo pesado: una fila por día, con el turno
 * día y el de noche al lado. Es la base para valorizar al proveedor, por eso:
 * - Solo cuentan los partes APROBADOS; «aviso» dice cuáles faltan.
 * - Horas productivas = horómetro menos el tiempo no productivo con el motor
 *   encendido. Con el motor apagado el horómetro no avanza: no se resta, solo
 *   se anota en las observaciones.
 * - Si hubo paradas en medio del turno, el día lleva varias filas, para que
 *   cada inicial y final sea el que se leyó.
 */
class ResumenHorometro
{
    public const TITULO = 'RESUMEN DE PARTE DIARIO';

    private const MAX_AVISO = 8;

    /**
     * Sin equipo, «resumen» es null. Cada fila de un turno: [horómetro inicial,
     * final, total, productivo inicial, final, total, no productivo inicial,
     * final, total, observaciones].
     */
    public static function ver(Proyecto $p, mixed $desde, mixed $hasta, mixed $equipoId): ?array
    {
        $e = ConsultasEquipos::equipo($p, $equipoId);
        if ($e === null) {
            return null;
        }
        if ($e->tipo !== 'pesado') {
            ConsultasEquipos::error('equipo_id', 'El resumen de horómetro es para equipos pesados.');
        }
        [$desde, $hasta] = ConsultasEquipos::fechas($desde, $hasta, true);
        $todos = EquipoParte::where('proyecto_id', $p->id)->where('equipo_id', $e->id)->whereBetween('fecha', [$desde, $hasta])
            ->with('tiempos')->orderBy('fecha')->orderBy('turno')->get();
        [$partes, $faltan] = $todos->partition(fn (EquipoParte $x) => $x->aprobado_en !== null);
        $porDia = $partes->groupBy(fn (EquipoParte $x) => $x->fecha->toDateString());
        // Un solo mes: el número del día, como en la hoja; si no, día y mes.
        $formato = substr($desde, 0, 7) === substr($hasta, 0, 7) ? 'j' : 'd/m';
        $dias = [];
        for ($d = $desde; $d <= $hasta; $d = date('Y-m-d', strtotime("$d +1 day"))) {
            $turnos = collect(['dia', 'noche'])->map(fn ($t) => ($x = ($porDia[$d] ?? collect())->firstWhere('turno', $t)) ? self::filas($x) : []);
            $dias[] = [
                'fecha' => $d, 'dia' => date($formato, strtotime($d)),
                'filas' => collect(range(0, max(1, $turnos->max(fn ($f) => count($f))) - 1))->map(fn ($i) => ['dia' => $turnos[0][$i] ?? null, 'noche' => $turnos[1][$i] ?? null])->all(),
            ];
        }

        return [
            'titulo' => self::TITULO,
            'tipo' => Equipo::TIPOS[$e->tipo], 'equipo' => PartesEquipos::nombreEquipo($e), 'codigo' => $e->codigo,
            'proveedor' => $e->proveedor, 'proveedor_ruc' => $e->proveedor_ruc,
            'desde' => $desde, 'hasta' => $hasta,
            'dias' => $dias,
            'partes' => $partes->count(),
            'totales' => [
                'dia' => self::totales($partes->where('turno', 'dia')), 'noche' => self::totales($partes->where('turno', 'noche')), 'ambos' => self::totales($partes),
            ],
            'aviso' => self::aviso($faltan),
        ];
    }

    /** @return list<list<mixed>> */
    private static function filas(EquipoParte $p): array
    {
        $muertos = $p->tiempos->flatMap(fn (EquipoParteTiempo $t) => collect($t->tramos)->map(fn ($x) => [(float) $x[0], (float) $x[1], $t->nombre]))
            ->sortBy(fn ($x) => $x[0])->values()->all();
        $productivos = self::productivos($p->lectura_inicial, $p->lectura_final, $muertos);
        $apagado = $p->tiempos->filter(fn (EquipoParteTiempo $t) => $t->apagado() > 0)
            ->map(fn (EquipoParteTiempo $t) => "{$t->nombre}: ".ConsultasEquipos::leer($t->apagado(), 'minutos').' h (MOTOR APAGADO)')->implode('. ');
        $filas = [];
        for ($i = 0; $i < max(1, count($muertos), count($productivos)); $i++) {
            [$si, $no] = [$productivos[$i] ?? null, $muertos[$i] ?? null];
            $filas[] = [
                ...($i === 0 ? [$p->lectura_inicial, $p->lectura_final, $p->total()] : [null, null, null]),
                ...($si ? [$si[0], $si[1], round($si[1] - $si[0], 2)] : [null, null, null]),
                ...($no ? [$no[0], $no[1], round($no[1] - $no[0], 2)] : [null, null, null]),
                implode('. ', array_filter([$no ? "{$no[2]} (MOTOR ENCENDIDO)" : null, $i === 0 ? $apagado : null])),
            ];
        }

        return $filas;
    }

    /** Lo que queda del horómetro al quitar los tiempos muertos. */
    private static function productivos(?float $inicial, ?float $final, array $muertos): array
    {
        if ($inicial === null || $final === null) {
            return [];
        }
        $r = [];
        foreach ([...$muertos, [$final, $final]] as $m) {
            if (round($m[0] - $inicial, 2) > 0) {
                $r[] = [$inicial, $m[0]];
            }
            $inicial = max($inicial, $m[1]);
        }

        return $r;
    }

    /** Las mismas horas que muestra cada parte (EquipoParte::resumenHoras). */
    private static function totales(Collection $partes): array
    {
        $h = $partes->map(fn (EquipoParte $p) => $p->resumenHoras());

        return [
            'horometro' => round($partes->sum(fn (EquipoParte $p) => $p->total()), 2),
            'productivas' => round($h->sum('productivas'), 2), 'no_productivas' => round($h->sum('encendido'), 2),
        ];
    }

    /** Partes de ese equipo que faltan aprobar en esas fechas, en una frase; null si no falta ninguno. */
    public static function sinAprobar(Proyecto $p, int $equipoId, string $desde, string $hasta): ?string
    {
        return self::aviso(EquipoParte::where('proyecto_id', $p->id)->where('equipo_id', $equipoId)->whereBetween('fecha', [$desde, $hasta])->whereNull('aprobado_en')->orderBy('fecha')->orderBy('turno')->get());
    }

    private static function aviso(Collection $faltan): ?string
    {
        if ($faltan->isEmpty()) {
            return null;
        }
        $n = $faltan->count();
        $cuales = $faltan->take(self::MAX_AVISO)->map(fn (EquipoParte $x) => $x->fecha->format('d/m/Y').' turno '.EquipoAsignacion::TURNOS[$x->turno])->implode(', ');

        return ($n === 1 ? 'No se cuenta 1 parte que falta aprobar' : "No se cuentan $n partes que faltan aprobar").": $cuales".($n > self::MAX_AVISO ? ' y '.($n - self::MAX_AVISO).' más' : '').'.';
    }
}
