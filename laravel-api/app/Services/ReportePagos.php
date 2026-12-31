<?php

namespace App\Services;

use App\Models\CuentaEmpleado;
use App\Models\Orden;
use App\Models\PagoProveedor;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * «Reporte de pagos»: lo que Tesorería pagó a los proveedores entre dos
 * fechas (lo anulado no cuenta), con totales por proveedor y por proyecto y
 * las detracciones aparte. Nunca suma monedas distintas. Lo ven Tesorería,
 * Contabilidad, el gerente y el administrador corporativo; no muestra saldos.
 */
class ReportePagos
{
    /** Lo más largo que se pide de una vez. */
    public const DIAS = 366;

    public const POR_PAGINA = 50;

    /** Qué se pagó => cómo se lee. */
    public const PAGOS = [PagoProveedor::PROVEEDOR => 'AL PROVEEDOR', PagoProveedor::DETRACCION => 'DETRACCIÓN'];

    public static function ve(User|CuentaEmpleado $quien): bool
    {
        return CuentasEmpresa::ve($quien) || ($quien instanceof CuentaEmpleado && $quien->usaModulo('contabilidad'));
    }

    /**
     * Los totales son siempre de todo lo encontrado. Con $pagina, «data» trae solo esa página (la pantalla); sin ella, todo (Excel y PDF).
     *
     * @param array{desde: string, hasta: string, proveedor_id: ?int, proyecto_id: ?int, cuenta_id: ?int, tipo: ?string, pago: ?string, buscar: ?string} $f  0 en proyecto o cuenta = los que no tienen
     */
    public static function ver(int $empresaId, array $f, ?int $pagina = null): array
    {
        $pagos = self::base($empresaId)->whereBetween('g.fecha', [$f['desde'], $f['hasta']])
            ->when($f['proveedor_id'], fn ($q, $id) => $q->where('k.proveedor_id', $id))
            ->when($f['tipo'], fn ($q, $t) => $q->where('k.tipo_comprobante', $t))
            ->when($f['pago'], fn ($q, $t) => $q->where('g.tipo', $t))
            ->when(trim((string) $f['buscar']), fn ($q, $t) => self::buscar($q, $t))
            ->when($f['proyecto_id'] !== null, fn ($q) => $f['proyecto_id'] ? $q->where('o.proyecto_id', $f['proyecto_id']) : $q->whereNull('o.proyecto_id'))
            ->when($f['cuenta_id'] !== null, fn ($q) => $f['cuenta_id'] ? $q->where('g.cuenta_empresa_id', $f['cuenta_id']) : $q->whereNull('g.cuenta_empresa_id'))
            ->orderBy('g.fecha')->orderBy('g.id')
            ->selectRaw('g.id, g.fecha, g.tipo, g.monto, g.banco, g.cuenta, g.operacion, g.monto_cuenta, g.registrado_nombre, k.tipo_comprobante, k.serie, k.numero, k.orden_id, k.glosa, k.proveedor_id, p.razon_social, p.ruc, m.simbolo, o.correlativo, o.anio, t.abreviatura, o.proyecto_id, y.codigo as proyecto, y.nombre as proyecto_nombre, c.banco as de_banco, c.numero as de_numero, c.moneda_id as de_moneda, k.moneda_id, mc.simbolo as de_simbolo')
            ->get();
        $filas = $pagos->map(fn ($x) => [
                'id' => $x->id, 'fecha' => $x->fecha, 'tipo' => $x->tipo, 'pago' => self::PAGOS[$x->tipo],
                'proveedor_id' => $x->proveedor_id, 'proveedor' => $x->razon_social, 'ruc' => $x->ruc, 'comprobante' => "$x->tipo_comprobante $x->serie-$x->numero", 'tipo_comprobante' => $x->tipo_comprobante, 'serie_numero' => "$x->serie-$x->numero",
                'orden' => trim($x->abreviatura.' '.($x->correlativo === null ? '' : Orden::formatoNumero($x->correlativo, $x->anio))),
                'orden_id' => $x->orden_id, 'glosa' => $x->glosa,
                'proyecto_id' => $x->proyecto_id, 'proyecto' => $x->proyecto ?? 'SIN PROYECTO', 'proyecto_nombre' => $x->proyecto_nombre,
                'operacion' => $x->operacion, 'destino' => trim("$x->banco $x->cuenta"), 'sale_de' => $x->de_banco === null ? null : "$x->de_banco $x->de_numero",
                'moneda' => $x->simbolo, 'monto' => (float) $x->monto,
                // Solo si la cuenta es en otra moneda: cuánto salió de verdad.
                'salio' => $x->de_moneda !== null && $x->de_moneda !== $x->moneda_id ? "$x->de_simbolo ".number_format((float) $x->monto_cuenta, 2) : null,
                'por' => $x->registrado_nombre,
            ]);

        $total = $filas->count();
        $pagina = $pagina === null ? null : max(1, min($pagina, (int) ceil($total / self::POR_PAGINA)));

        return ['desde' => $f['desde'], 'hasta' => $f['hasta'], 'data' => self::conGlosa($pagina === null ? $filas : $filas->forPage($pagina, self::POR_PAGINA)->values()),
            'total' => $total, 'pagina' => $pagina, 'por_pagina' => self::POR_PAGINA,
            'totales' => self::sumar($filas, ['moneda']),
            'proveedores' => self::sumar($filas, ['moneda', 'proveedor_id'], ['proveedor', 'ruc']),
            'proyectos' => self::sumar($filas, ['moneda', 'proyecto_id'], ['proyecto', 'proyecto_nombre'])];
    }

    /** Por proveedor, RUC, comprobante, n.º de operación o n.º de orden. */
    private static function buscar(Builder $q, string $texto): void
    {
        $q->whereRaw("concat_ws(' | ', p.razon_social, p.ruc, k.serie || '-' || k.numero, g.operacion, lpad(o.correlativo::text, greatest(5, length(o.correlativo::text)), '0') || '-' || o.anio) ilike ?", ['%'.addcslashes($texto, '%_\\').'%']);
    }

    /** La glosa que escribió Logística o, si no hay, la que sale de la orden. */
    private static function conGlosa(Collection $filas): Collection
    {
        $ordenes = Orden::with(['tipoOrden:id,nombre', 'items'])->findMany($filas->whereNull('glosa')->pluck('orden_id')->unique())->keyBy('id');

        return $filas->map(fn ($x) => ['glosa' => $x['glosa'] ?? $ordenes->get($x['orden_id'])?->glosa(), 'glosa_completa' => $x['glosa'] ?? $ordenes->get($x['orden_id'])?->glosa(null)] + $x);
    }

    /** Lo que se puede elegir en los filtros: solo proveedores, proyectos y cuentas que ya tienen pagos. */
    public static function opciones(int $empresaId): array
    {
        $de = fn (string $id, string $texto) => self::base($empresaId)->whereNotNull($id)->distinct()->selectRaw("$id as id, $texto as texto")->orderBy('texto')->get();

        return ['tipos' => PagosProveedores::tiposComprobante($empresaId), 'proveedores' => $de('p.id', "p.razon_social || ' · ' || p.ruc"), 'proyectos' => $de('y.id', "y.codigo || ' · ' || y.nombre"), 'cuentas' => $de('c.id', "c.banco || ' · ' || c.numero || ' · ' || mc.simbolo")];
    }

    /** «Proveedor: X · Proyecto: Y» de lo elegido, para el Excel y el PDF. */
    public static function filtros(int $empresaId, array $f): string
    {
        $o = self::opciones($empresaId);
        $texto = fn (string $lista, ?int $id, string $sin) => $id === null ? null : ($id === 0 ? $sin : $o[$lista]->firstWhere('id', $id)?->texto ?? '—');

        return collect(['Proveedor' => $f['proveedor_id'] ? $texto('proveedores', $f['proveedor_id'], '') : null, 'Tipo de comprobante' => $f['tipo'], 'Pago' => self::PAGOS[$f['pago']] ?? null, 'Proyecto' => $texto('proyectos', $f['proyecto_id'], 'SIN PROYECTO'), 'Cuenta' => $texto('cuentas', $f['cuenta_id'], 'SIN CUENTA REGISTRADA'), 'Búsqueda' => trim((string) $f['buscar'])])
            ->filter()->map(fn ($v, $k) => "$k: $v")->join('  |  ');
    }

    public static function subtitulo(array $d): string
    {
        return 'DEL '.Carbon::parse($d['desde'])->format('d/m/Y').' AL '.Carbon::parse($d['hasta'])->format('d/m/Y');
    }

    /** Pagos vigentes de la empresa: g pago, k comprobante, p proveedor, m moneda, o orden, t tipo de orden, y proyecto, c cuenta y mc su moneda. */
    private static function base(int $empresaId): Builder
    {
        return DB::table('pagos_proveedor as g')->join('comprobantes as k', 'k.id', '=', 'g.comprobante_id')->join('proveedores as p', 'p.id', '=', 'k.proveedor_id')->join('monedas as m', 'm.id', '=', 'k.moneda_id')
            ->join('ordenes as o', 'o.id', '=', 'k.orden_id')->leftJoin('tipos_orden as t', 't.id', '=', 'o.tipo_orden_id')->leftJoin('proyectos as y', 'y.id', '=', 'o.proyecto_id')
            ->leftJoin('cuentas_empresa as c', 'c.id', '=', 'g.cuenta_empresa_id')->leftJoin('monedas as mc', 'mc.id', '=', 'c.moneda_id')
            ->where('g.empresa_id', $empresaId)->whereNull('g.anulado_en');
    }

    /** Sumas por moneda y por lo que se pida; en cada moneda, primero lo que más se pagó. */
    private static function sumar(Collection $filas, array $por, array $datos = []): Collection
    {
        $suma = fn (Collection $x) => (float) $x->reduce(fn ($t, $f) => bcadd($t, number_format($f['monto'], 2, '.', ''), 2), '0.00');

        return $filas->groupBy(fn ($f) => implode('|', array_map(fn ($c) => $f[$c], $por)))->map(function (Collection $x) use ($suma, $datos) {
            [$detraccion, $proveedor] = $x->partition(fn ($f) => $f['tipo'] === PagoProveedor::DETRACCION);

            return array_intersect_key($x->first(), array_flip(['moneda', ...$datos])) + ['pagos' => $x->count(), 'al_proveedor' => $suma($proveedor), 'detraccion' => $suma($detraccion), 'total' => $suma($x)];
        })->sortBy([['moneda', 'asc'], ['total', 'desc']])->values();
    }
}
