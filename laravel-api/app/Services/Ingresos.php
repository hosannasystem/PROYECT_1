<?php

namespace App\Services;

use App\Models\Cliente;
use App\Models\CuentaEmpleado;
use App\Models\Ingreso;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * «Ingresos»: las ventas de la empresa. Los totales son de todo lo
 * encontrado, no solo de la página, y nunca suman monedas distintas ni lo
 * anulado.
 */
class Ingresos
{
    public const POR_PAGINA = 50;

    /** Lo más que baja en un Excel. */
    public const MAX = 3000;

    /** estado => cómo se lee. Vencido = pendiente con la fecha de vencimiento ya pasada. */
    public const ESTADOS = ['pendiente' => 'PENDIENTE', 'vencido' => 'VENCIDO', 'anulado' => 'ANULADO'];

    /** @param array{desde: ?string, hasta: ?string, tipo: ?string, estado: ?string, buscar: ?string} $f */
    public static function lista(int $empresaId, array $f, int $pagina): array
    {
        $total = self::base($empresaId, $f)->count();
        $pagina = max(1, min($pagina, (int) ceil($total / self::POR_PAGINA)));

        return ['data' => self::filas(self::base($empresaId, $f)->forPage($pagina, self::POR_PAGINA), ($pagina - 1) * self::POR_PAGINA), 'total' => $total, 'pagina' => $pagina, 'por_pagina' => self::POR_PAGINA, 'totales' => self::totales($empresaId, $f)];
    }

    /** Todo lo encontrado, para el Excel. */
    public static function completo(int $empresaId, array $f): array
    {
        if (($n = self::base($empresaId, $f)->count()) > self::MAX) {
            throw ValidationException::withMessages(['desde' => ["Son $n ingresos, demasiados para un solo Excel (máximo ".self::MAX.'). Elige menos días.']]);
        }
        $dia = fn (string $x) => Carbon::parse($x)->format('d/m/Y');

        return ['data' => self::filas(self::base($empresaId, $f), 0), 'totales' => self::totales($empresaId, $f),
            'clientes' => self::base($empresaId, $f)->reorder()->whereNull('i.anulado_en')->groupBy('c.id', 'm.simbolo')->orderBy('m.simbolo')->orderByRaw('sum(i.total) desc')
                ->selectRaw('c.razon_social as cliente, c.documento, m.simbolo as moneda, '.self::SUMAS)->get()->map(self::suma(...)),
            'filtros' => collect([$f['desde'] ? "Emitido del {$dia($f['desde'])} al {$dia($f['hasta'])}" : 'Todas las fechas', $f['tipo'] ? Ingreso::TIPOS[$f['tipo']] : null, $f['estado'] ? 'Estado: '.self::ESTADOS[$f['estado']] : null, $f['buscar'] ? "Búsqueda: {$f['buscar']}" : null])->filter()->join('  |  ')];
    }

    /** @param array $d lo ya validado por el controlador */
    public static function guardar(User|CuentaEmpleado $u, ?int $id, array $d): Ingreso
    {
        return DB::transaction(function () use ($u, $id, $d) {
            // De a uno: así dos personas no guardan la misma factura a la vez.
            DB::table('empresas')->where('id', $u->empresa_id)->lockForUpdate()->first();
            $i = $id === null ? new Ingreso : self::buscar($u->empresa_id, $id);
            abort_if($i->anulado_en !== null, 409, 'Este ingreso está anulado: no se modifica.');
            $cliente = Cliente::where('empresa_id', $u->empresa_id)->find($d['cliente_id']);
            if ($cliente === null || (! $cliente->activo && $cliente->id !== $i->cliente_id)) {
                self::error('cliente_id', 'Elige un cliente activo.');
            }
            if ($d['serie'] !== null && Ingreso::where('empresa_id', $u->empresa_id)->where('serie', $d['serie'])->where('numero', $d['numero'])->whereNull('anulado_en')->when($id, fn ($q) => $q->whereKeyNot($id))->exists()) {
                self::error('numero', "La factura {$d['serie']}-{$d['numero']} ya está registrada.");
            }
            $nombre = AccesoIngresos::nombre($u);
            $i->forceFill($d + ['actualizado_nombre' => $nombre] + ($i->exists ? [] : ['empresa_id' => $u->empresa_id, 'registrado_nombre' => $nombre]))->save();

            return $i;
        });
    }

    public static function anular(User|CuentaEmpleado $u, int $id, string $motivo): void
    {
        DB::transaction(function () use ($u, $id, $motivo) {
            $i = self::buscar($u->empresa_id, $id);
            abort_if($i->anulado_en !== null, 409, 'Este ingreso ya está anulado.');
            $i->forceFill(['anulado_en' => now(), 'anulado_motivo' => $motivo, 'anulado_nombre' => AccesoIngresos::nombre($u)])->save();
        });
    }

    private static function buscar(int $empresaId, int $id): Ingreso
    {
        return Ingreso::where('empresa_id', $empresaId)->lockForUpdate()->find($id) ?? abort(404, 'Ese ingreso no existe.');
    }

    /** i ingreso, c cliente y m moneda; lo último emitido primero. Sin estado: todo menos lo anulado. */
    private static function base(int $empresaId, array $f): Builder
    {
        return DB::table('ingresos as i')->join('clientes as c', 'c.id', '=', 'i.cliente_id')->join('monedas as m', 'm.id', '=', 'i.moneda_id')->where('i.empresa_id', $empresaId)
            ->when($f['estado'] === 'anulado', fn ($q) => $q->whereNotNull('i.anulado_en'), fn ($q) => $q->whereNull('i.anulado_en'))
            ->when($f['estado'] === 'vencido', fn ($q) => $q->where('i.fecha_vencimiento', '<', PagosProveedores::hoy()))
            ->when($f['tipo'], fn ($q, $t) => $q->where('i.tipo', $t))
            ->when($f['desde'], fn ($q, $d) => $q->where('i.fecha_emision', '>=', $d))
            ->when($f['hasta'], fn ($q, $d) => $q->where('i.fecha_emision', '<=', $d))
            ->when($f['buscar'], fn ($q, $t) => $q->whereRaw("concat_ws(' | ', c.razon_social, c.documento, i.descripcion, i.serie || '-' || i.numero) ilike ?", ['%'.addcslashes($t, '%_\\').'%']))
            ->orderByDesc('i.fecha_emision')->orderByDesc('i.id');
    }

    private static function filas(Builder $q, int $antes): Collection
    {
        $hoy = PagosProveedores::hoy();

        return $q->selectRaw('i.*, c.documento, c.razon_social, m.simbolo')->get()->map(fn ($i, $n) => [
            'item' => $antes + $n + 1, 'id' => $i->id, 'tipo' => $i->tipo, 'tipo_texto' => Ingreso::TIPOS[$i->tipo], 'descripcion' => $i->descripcion, 'cliente_id' => $i->cliente_id, 'documento' => $i->documento, 'cliente' => $i->razon_social,
            'serie' => $i->serie, 'numero' => $i->numero, 'factura' => $i->serie === null ? null : "$i->serie-$i->numero", 'fecha_emision' => $i->fecha_emision, 'fecha_vencimiento' => $i->fecha_vencimiento,
            'moneda_id' => $i->moneda_id, 'moneda' => $i->simbolo, 'total' => (float) $i->total, 'detraccion' => $i->detraccion === null ? null : (float) $i->detraccion, 'corriente' => round($i->total - $i->detraccion, 2),
            'estado' => $i->anulado_en !== null ? 'anulado' : ($i->fecha_vencimiento !== null && $i->fecha_vencimiento < $hoy ? 'vencido' : 'pendiente'), 'anulado_motivo' => $i->anulado_motivo, 'anulado_nombre' => $i->anulado_nombre,
            'registrado' => $i->registrado_nombre,
        ]);
    }

    private const SUMAS = 'count(*) as n, sum(i.total) as total, sum(coalesce(i.detraccion, 0)) as detraccion';

    private static function totales(int $empresaId, array $f): Collection
    {
        return self::base($empresaId, $f)->reorder()->groupBy('m.simbolo')->orderBy('m.simbolo')->selectRaw('m.simbolo as moneda, '.self::SUMAS)->get()->map(self::suma(...));
    }

    private static function suma(object $x): array
    {
        return ['ingresos' => (int) $x->n, 'total' => (float) $x->total, 'detraccion' => (float) $x->detraccion, 'corriente' => round($x->total - $x->detraccion, 2)] + array_diff_key((array) $x, ['n' => 1]);
    }

    private static function error(string $campo, string $texto): never
    {
        throw ValidationException::withMessages([$campo => [$texto]]);
    }
}
