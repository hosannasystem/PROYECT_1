<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * «Deuda a prestamistas», en «Pagos por realizar»: las cuotas de todos los
 * préstamos, una por una. Se pagan y se anulan con Prestamos.
 */
class DeudaPrestamistas
{
    public const POR_PAGINA = 30;

    /** Filtros de lo que falta pagar => cómo se leen. */
    public const FILTROS = ['vencidas' => 'Vencidas', 'hoy' => 'Para hoy', 'semana' => 'Próximos 7 días'];

    /** @param array{vista: string, filtro: ?string, buscar: ?string} $f */
    public static function lista(int $empresaId, array $f, int $pagina): array
    {
        $totales = self::totales($empresaId, $f);
        $total = (int) $totales->sum('cuotas');
        $pagina = max(1, min($pagina, (int) ceil($total / self::POR_PAGINA)));

        return ['data' => self::filas(self::base($empresaId, $f)->forPage($pagina, self::POR_PAGINA)), 'total' => $total, 'pagina' => $pagina, 'por_pagina' => self::POR_PAGINA, 'totales' => $totales, 'resumen' => self::resumen($empresaId, $f['buscar']),
            // Sin la búsqueda: lo que se lee en la pestaña.
            'deuda' => self::totales($empresaId, ['vista' => 'pendientes', 'filtro' => null, 'buscar' => null])];
    }

    /** Todo lo encontrado, para el Excel y el PDF. */
    public static function completo(int $empresaId, array $f): array
    {
        return ['data' => self::filas(self::base($empresaId, $f)), 'totales' => self::totales($empresaId, $f), 'hoy' => CuentasEmpresa::hoy(), 'pagadas' => $f['vista'] === 'pagadas',
            'filtros' => collect([$f['filtro'] ? self::FILTROS[$f['filtro']] : null, $f['buscar'] ? "Búsqueda: {$f['buscar']}" : null])->filter()->join('  |  ')];
    }

    public static function cuantas(int $empresaId, array $f): int
    {
        return self::base($empresaId, $f)->count();
    }

    /** k cuota, p préstamo, c quien presta, m moneda y x su pago. Por pagar: primero la que vence antes; pagadas: primero la última. */
    private static function base(int $empresaId, array $f): Builder
    {
        $hoy = CuentasEmpresa::hoy();
        $dia = fn (int $n) => Carbon::parse($hoy)->addDays($n)->toDateString();
        $q = DB::table('prestamo_cuotas as k')->join('prestamos as p', 'p.id', '=', 'k.prestamo_id')->join('clientes as c', 'c.id', '=', 'p.cliente_id')->join('monedas as m', 'm.id', '=', 'p.moneda_id')
            ->leftJoin('movimientos_cuenta as x', fn ($j) => $j->on('x.prestamo_cuota_id', '=', 'k.id')->whereNull('x.anulado_en'))
            ->where('p.empresa_id', $empresaId)->whereNull('p.anulado_en')
            ->when($f['buscar'], fn ($q, $t) => $q->whereRaw("concat_ws(' | ', c.razon_social, c.documento, p.descripcion, p.fin, x.operacion) ilike ?", ['%'.addcslashes($t, '%_\\').'%']));
        if ($f['vista'] === 'pagadas') {
            return $q->whereNotNull('x.id')->orderByDesc('x.fecha')->orderByDesc('x.id');
        }

        return $q->whereNull('x.id')
            ->when($f['filtro'] === 'vencidas', fn ($q) => $q->where('k.vencimiento', '<', $hoy))
            ->when($f['filtro'] === 'hoy', fn ($q) => $q->where('k.vencimiento', $hoy))
            ->when($f['filtro'] === 'semana', fn ($q) => $q->whereBetween('k.vencimiento', [$dia(1), $dia(Prestamos::DIAS)]))
            ->orderBy('k.vencimiento')->orderBy('k.prestamo_id')->orderBy('k.numero');
    }

    private static function filas(Builder $q): Collection
    {
        $hoy = Carbon::parse(CuentasEmpresa::hoy());

        return $q->leftJoin('cuentas_empresa as e', 'e.id', '=', 'x.cuenta_empresa_id')->leftJoin('monedas as me', 'me.id', '=', 'e.moneda_id')
            ->selectRaw("k.*, p.descripcion, p.fin, c.tipo as quien, c.documento, c.razon_social, m.simbolo, x.id as pago, x.fecha, x.monto as salio, x.operacion, x.registrado_nombre, e.banco || ' ' || e.numero as cuenta, me.simbolo as simbolo_cuenta, (select count(*) from prestamo_cuotas as t where t.prestamo_id = k.prestamo_id) as cuotas")->get()
            ->map(fn ($k) => ['id' => $k->id, 'prestamo_id' => $k->prestamo_id, 'numero' => $k->numero, 'cuotas' => (int) $k->cuotas, 'vencimiento' => $k->vencimiento, 'dias' => $k->pago === null ? (int) $hoy->diffInDays(Carbon::parse($k->vencimiento)) : null,
                'quien' => $k->quien, 'documento' => $k->documento, 'prestamista' => $k->razon_social, 'descripcion' => $k->descripcion, 'fin' => $k->fin,
                'moneda' => $k->simbolo, 'monto' => (float) $k->monto, 'interes' => (float) $k->interes, 'total' => round($k->monto + $k->interes, 2),
                'pago' => $k->pago === null ? null : ['fecha' => $k->fecha, 'monto' => (float) $k->salio, 'moneda' => $k->simbolo_cuenta, 'cuenta' => $k->cuenta, 'operacion' => $k->operacion, 'por' => $k->registrado_nombre]]);
    }

    /** Por moneda. */
    private static function totales(int $empresaId, array $f): Collection
    {
        return self::base($empresaId, $f)->reorder()->groupBy('m.simbolo')->orderBy('m.simbolo')->selectRaw('m.simbolo as moneda, count(*) as cuotas, sum(k.monto) as monto, sum(k.interes) as interes, sum(k.monto + k.interes) as total')->get()
            ->map(fn ($x) => ['moneda' => $x->moneda, 'cuotas' => (int) $x->cuotas, 'monto' => (float) $x->monto, 'interes' => (float) $x->interes, 'total' => (float) $x->total]);
    }

    /** Lo que falta pagar en cada filtro, por moneda: '' es todo. */
    private static function resumen(int $empresaId, ?string $buscar): array
    {
        return collect(['', ...array_keys(self::FILTROS)])->mapWithKeys(fn ($k) => [$k => self::totales($empresaId, ['vista' => 'pendientes', 'filtro' => $k ?: null, 'buscar' => $buscar])])->all();
    }
}
