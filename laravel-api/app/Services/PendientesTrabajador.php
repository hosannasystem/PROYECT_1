<?php

namespace App\Services;

use App\Models\ValeEntrada;
use App\Models\ValeSalida;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * «Herramientas por devolver»: lo que cada persona (trabajador o staff) tiene en su poder de
 * los vales de salida RETORNABLES, con filtros comunes (buscar, solo
 * vencidas, almacén) para el área, el almacenero y Recursos Humanos.
 */
class PendientesTrabajador
{
    /** Reglas de los filtros de la consulta. */
    public const REGLAS = [
        'buscar' => ['nullable', 'string', 'max:100'],
        'vencidas' => ['nullable', 'boolean'],
        'almacen_id' => ['nullable', 'integer'],
        'trabajador_id' => ['nullable', 'integer'],
    ];

    /** Respuesta JSON de la consulta: trabajadores (con sus filas) y totales. */
    public static function respuesta(Builder $salidas, Request $request, ?array $trabajadorIds = null): array
    {
        if ($request->query('almacen_id')) {
            $salidas->where('almacen_id', (int) $request->query('almacen_id'));
        }
        if ($request->query('trabajador_id')) {
            $trabajadorIds = array_values(array_intersect($trabajadorIds ?? [(int) $request->query('trabajador_id')], [(int) $request->query('trabajador_id')]));
        }
        $filas = self::filtrar(ValeEntrada::pendientesDe($salidas, $trabajadorIds), $request);
        $grupos = ValeEntrada::agruparPorTrabajador($filas);

        return [
            'data' => $grupos,
            'totales' => [
                'trabajadores' => $grupos->count(),
                'herramientas' => $filas->count(),
                'por_devolver' => round($filas->sum('por_devolver'), 3),
                'en_tramite' => round($filas->sum('en_tramite'), 3),
                'vencidas' => $filas->where('dias_atraso', '>', 0)->count(),
            ],
            'hoy' => now()->setTimezone(\App\Models\Requerimiento::ZONA)->toDateString(),
        ];
    }

    /** Busca por trabajador (código o nombre), herramienta, código de inventario o N.° de vale. */
    public static function filtrar(Collection $filas, Request $request): Collection
    {
        if ($request->boolean('vencidas')) {
            $filas = $filas->where('dias_atraso', '>', 0);
        }
        if ($t = mb_strtoupper(trim((string) $request->query('buscar')))) {
            $filas = $filas->filter(fn ($f) => collect([$f['trabajador_codigo'], $f['trabajador_nombre'], $f['descripcion'], $f['codigo'], $f['codigo_inventario'], $f['vale_numero']])
                ->contains(fn ($v) => $v !== null && str_contains(mb_strtoupper((string) $v), $t)));
        }

        return $filas->values();
    }

    /** Cuánto tiene cada trabajador en su poder: [trabajador_id => [tiene, vencidas]]. */
    public static function totalesPorTrabajador(int $empresaId, array $trabajadorIds): array
    {
        if ($trabajadorIds === []) {
            return [];
        }
        $filas = ValeEntrada::pendientesDe(ValeSalida::where('empresa_id', $empresaId), $trabajadorIds);

        return $filas->groupBy('trabajador_id')->map(fn ($g) => [
            'tiene' => round($g->sum('tiene'), 3),
            'herramientas' => $g->count(),
            'vencidas' => $g->where('dias_atraso', '>', 0)->count(),
        ])->all();
    }
}
