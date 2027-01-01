<?php

namespace App\Services;

use App\Models\Comprobante;
use App\Models\CuentaEmpleado;
use App\Models\CuentaEmpresa;
use App\Models\Empleado;
use App\Models\MovimientoCuenta;
use App\Models\PagoProveedor;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Cuentas bancarias de la empresa y sus saldos. Las crean y corrigen el
 * gerente y el administrador corporativo; Tesorería las ve y registra lo que
 * entra y sale. Lo que pasa de una a otra: TransferenciasCuenta.
 * Saldo = saldo inicial + lo que se movió desde esa fecha: lo escrito a mano
 * lo cobrado a clientes y los préstamos (movimientos_cuenta) y los pagos a proveedores (pagos_proveedor). Lo
 * anterior a esa fecha ya está dentro del saldo inicial y no se cuenta.
 */
class CuentasEmpresa
{
    /** Lo que entró y lo que se usó (en positivo) de los movimientos. */
    private const SUMAS = 'coalesce(sum(importe) filter (where importe > 0), 0) as entro, coalesce(-sum(importe) filter (where importe < 0), 0) as usado, count(*) as n';

    /** Crea y corrige las cuentas (y su saldo inicial). */
    public static function administra(User|CuentaEmpleado $quien): bool
    {
        return $quien->empresa_id !== null && ($quien instanceof User
            || AprobacionPrecios::administradoresCorporativos($quien->empresa_id)->where('cuenta_empleado_id', $quien->id)->exists());
    }

    /** Registra ingresos, egresos y pagos. */
    public static function edita(User|CuentaEmpleado $quien): bool
    {
        return $quien instanceof CuentaEmpleado && $quien->usaModulo('tesoreria');
    }

    public static function ve(User|CuentaEmpleado $quien): bool
    {
        return $quien->empresa_id !== null && (self::edita($quien) || self::administra($quien));
    }

    public static function tesorero(CuentaEmpleado $cuenta): Empleado
    {
        return $cuenta->empleadosActivos()->whereHas('area', fn ($q) => $q->whereJsonContains('modulos', 'tesoreria'))->orderBy('id')->firstOrFail();
    }

    /** Todas las cuentas con su saldo de hoy: primero las activas, en el orden en que se crearon. */
    public static function lista(int $empresaId): Collection
    {
        $cuentas = CuentaEmpresa::where('empresa_id', $empresaId)->with('moneda:id,codigo,simbolo')->orderByDesc('activo')->orderBy('id')->get();
        $movido = DB::query()->fromSub(self::movimientos($empresaId), 'm')->groupBy('cuenta_id')->selectRaw('cuenta_id, '.self::SUMAS)->get()->keyBy('cuenta_id');

        return $cuentas->map(fn (CuentaEmpresa $c) => self::datos($c, $movido[$c->id] ?? null));
    }

    public static function saldo(CuentaEmpresa $c): float
    {
        return round((float) $c->saldo_inicial + (float) DB::query()->fromSub(self::movimientos($c->empresa_id, $c->id), 'm')->sum('importe'), 2);
    }

    /** Los movimientos de una cuenta entre dos fechas, en el orden de su fecha (y, el mismo día, como se registraron), cada uno con el saldo que dejó. */
    public static function detalle(CuentaEmpresa $c, string $desde, string $hasta): array
    {
        $todos = fn () => DB::query()->fromSub(self::movimientos($c->empresa_id, $c->id), 'm');
        $saldo = $anterior = round((float) $c->saldo_inicial + (float) $todos()->where('fecha', '<', $desde)->sum('importe'), 2);
        $filas = $todos()->whereBetween('fecha', [$desde, $hasta])->orderBy('fecha')->orderBy('creado')->orderByRaw("clase = 'pago'")->orderBy('ref')->get();
        $clientes = DB::table('clientes')->whereIntegerInRaw('id', $filas->pluck('cliente_id')->filter()->unique())->pluck('razon_social', 'id');
        $comprobantes = Comprobante::with(['proveedor:id,razon_social', 'orden.tipoOrden:id,nombre', 'orden.items'])->findMany($filas->pluck('comprobante_id')->filter()->unique())->keyBy('id');
        $filas = $filas->map(function ($m) use (&$saldo, $comprobantes, $clientes) {
            $saldo = round($saldo + (float) $m->importe, 2);
            $k = $comprobantes->get($m->comprobante_id);

            return ['clave' => $m->clase.$m->ref, 'clase' => $m->clase, 'id' => $m->ref, 'fecha' => $m->fecha, 'fecha_valor' => $m->fecha_valor ?? $m->fecha, 'origen' => $m->origen, 'referencia' => $m->referencia, 'comision' => (bool) $m->de_transferencia, 'detalle' => $k ? self::concepto($k, $m->detalle) : $m->detalle, 'proveedor' => $k?->proveedor->razon_social ?? $clientes[$m->cliente_id] ?? null, 'desde' => $m->desde, 'operacion' => $m->operacion, 'por' => $m->por,
                'entra' => $m->importe > 0 ? (float) $m->importe : null, 'sale' => $m->importe > 0 ? null : -(float) $m->importe, 'saldo' => $saldo];
        });

        return ['cuenta' => self::datos($c, $todos()->selectRaw(self::SUMAS)->first()), 'desde' => $desde, 'hasta' => $hasta, 'saldo_anterior' => $anterior, 'saldo_final' => $saldo,
            'entra' => round($filas->sum('entra'), 2), 'sale' => round($filas->sum('sale'), 2), 'data' => $filas];
    }

    /** De un pago a proveedor: la glosa de Logística (o la que sale de la orden) y su comprobante. $pago = «PAGO» o «DETRACCIÓN». */
    private static function concepto(Comprobante $k, string $pago): string
    {
        return ($pago === 'PAGO' ? '' : "$pago: ").implode(' - ', array_filter([$k->textoGlosa(), "{$k->tipo_comprobante} {$k->serie}-{$k->numero}"]));
    }

    /** @param array{tipo: string, fecha: string, fecha_valor: ?string, monto: string, concepto: string, operacion: ?string, origen: ?string, referencia: ?string} $d */
    public static function mover(CuentaEmpleado $quien, CuentaEmpresa $c, array $d): MovimientoCuenta
    {
        $e = self::tesorero($quien);
        $m = (new MovimientoCuenta)->forceFill($d + ['empresa_id' => $c->empresa_id, 'cuenta_empresa_id' => $c->id, 'registrado_por' => $e->id, 'registrado_nombre' => $e->nombre_completo]);
        $m->save();

        return $m;
    }

    /** Los ingresos y egresos de un Excel, en el orden en que vienen. Todos con los mismos campos que «mover». */
    public static function moverVarios(CuentaEmpleado $quien, CuentaEmpresa $c, Collection $filas): void
    {
        $e = self::tesorero($quien);
        $comun = ['empresa_id' => $c->empresa_id, 'cuenta_empresa_id' => $c->id, 'registrado_por' => $e->id, 'registrado_nombre' => $e->nombre_completo, 'created_at' => now(), 'updated_at' => now()];
        foreach ($filas->chunk(200) as $x) {
            MovimientoCuenta::insert($x->map(fn ($d) => $d + $comun)->values()->all());
        }
    }

    /**
     * El origen, la referencia y la fecha de valor de un movimiento o de un pago. No cambia montos ni saldos.
     *
     * @param array{fecha_valor?: ?string, origen?: ?string, referencia?: ?string} $datos
     */
    public static function completar(int $empresaId, string $clase, int $id, array $datos): void
    {
        $q = $clase === 'pago' ? PagoProveedor::whereNotNull('cuenta_empresa_id') : MovimientoCuenta::query();
        $m = $q->where('empresa_id', $empresaId)->whereNull('anulado_en')->find($id) ?? abort(404, 'Ese movimiento no existe o está anulado.');
        if (($datos['fecha_valor'] ?? null) === $m->fecha->toDateString()) {
            $datos['fecha_valor'] = null; // la misma de la operación
        }
        $m->forceFill($datos)->save();
    }

    /** Un ingreso o egreso lo anula Tesorería; una transferencia, quien puede hacerlas, y se va con su comisión. */
    public static function anular(User|CuentaEmpleado $quien, int $id, string $motivo): void
    {
        DB::transaction(function () use ($quien, $id, $motivo) {
            $m = MovimientoCuenta::where('empresa_id', $quien->empresa_id)->lockForUpdate()->find($id) ?? abort(404, 'Ese movimiento no existe.');
            abort_if($m->anulado_en !== null, 409, 'Ese movimiento ya está anulado.');
            abort_if($m->ingreso_id !== null, 409, 'Es el pago de un cliente: se anula desde «Ingresos».');
            abort_if($m->prestamo_id !== null || $m->prestamo_cuota_id !== null, 409, 'Es de un préstamo: se anula desde «Préstamos».');
            abort_if($m->transferencia_id !== null, 409, 'Esta comisión se anula junto con su transferencia.');
            $m->tipo === 'transferencia' ? TransferenciasCuenta::exigir($quien) : abort_unless(self::edita($quien), 403, 'Los ingresos y egresos los anula Tesorería.');
            MovimientoCuenta::where('id', $m->id)->orWhere('transferencia_id', $m->id)->get()->each(fn ($x) => $x->forceFill(['anulado_en' => now(), 'anulado_motivo' => $motivo, 'anulado_nombre' => TransferenciasCuenta::firma($quien)['registrado_nombre']])->save());
        });
    }

    /** Aviso si la cuenta quedó en rojo (no se bloquea: puede faltar registrar un ingreso). */
    public static function aviso(CuentaEmpresa $c): ?string
    {
        $saldo = self::saldo($c);

        return $saldo < 0 ? "La cuenta {$c->corta} queda con saldo negativo: {$c->moneda->simbolo} ".number_format($saldo, 2).'. Revisa si falta registrar un ingreso.' : null;
    }

    /** Si ese abono o cargo ya se anotó a mano o se subió del Excel del banco, registrarlo otra vez cambiaría el saldo dos veces: se pregunta. */
    public static function parecido(CuentaEmpresa $c, string $tipo, string $fecha, string $monto, string $operacion): void
    {
        $suelto = fn ($q) => $q->whereNull('ingreso_id')->whereNull('prestamo_id')->whereNull('prestamo_cuota_id');
        $m = MovimientoCuenta::where('cuenta_empresa_id', $c->id)->where('tipo', $tipo)->whereNull('anulado_en')->where('monto', $monto)
            ->where(fn ($q) => $q->where('operacion', $operacion)->orWhere(fn ($q) => $q->where('fecha', $fecha)->where($suelto)))->first();
        if ($m !== null) {
            $que = $tipo === 'ingreso' ? 'abono' : 'cargo';
            abort(response()->json(['parecido' => $m->ingreso_id ?? $m->prestamo_id ?? $m->prestamo_cuota_id ? 'enlazado' : 'suelto',
                'message' => "En {$c->banco} {$c->numero} ya hay un $que igual: {$m->fecha->format('d/m/Y')} · {$m->concepto} · {$c->moneda->simbolo} ".number_format((float) $m->monto, 2).' · operación '.($m->operacion ?? '—').'.'], 409));
        }
    }

    public static function hoy(): string
    {
        return PagosProveedores::hoy();
    }

    /** @param object|null $m lo que se movió en la cuenta (SUMAS); null si nada */
    private static function datos(CuentaEmpresa $c, ?object $m): array
    {
        $entro = round((float) ($m->entro ?? 0), 2);
        $usado = round((float) ($m->usado ?? 0), 2);

        return ['id' => $c->id, 'banco' => $c->banco, 'tipo' => $c->tipo, 'numero' => $c->numero, 'cci' => $c->cci, 'corta' => $c->corta, 'moneda_id' => $c->moneda_id, 'moneda' => $c->moneda->simbolo, 'moneda_codigo' => $c->moneda->codigo, 'codigo' => $c->codigo, 'cuenta_contable' => $c->cuenta_contable,
            'saldo_inicial' => (float) $c->saldo_inicial, 'saldo_fecha' => $c->saldo_fecha->toDateString(), 'activo' => $c->activo, 'movimientos' => (int) ($m->n ?? 0),
            // saldo = lo que sobra: el saldo inicial, más lo que entró, menos lo usado.
            'entro' => $entro, 'usado' => $usado, 'saldo' => round((float) $c->saldo_inicial + $entro - $usado, 2),
            'actualizado' => $c->actualizado_nombre];
    }

    /** Todo lo que entró (+) o salió (−) de las cuentas desde la fecha de su saldo inicial. */
    private static function movimientos(int $empresaId, ?int $cuentaId = null): Builder
    {
        $mano = fn (string $cuenta) => DB::table('movimientos_cuenta as x')->join('cuentas_empresa as c', 'c.id', '=', "x.$cuenta")->leftJoin('cuentas_empresa as o', 'o.id', '=', $cuenta === 'destino_id' ? 'x.cuenta_empresa_id' : 'x.destino_id')
            ->leftJoin('ingresos as i', 'i.id', '=', 'x.ingreso_id')->leftJoin('prestamo_cuotas as k', 'k.id', '=', 'x.prestamo_cuota_id')->leftJoin('prestamos as p', fn ($j) => $j->whereRaw('p.id = coalesce(x.prestamo_id, k.prestamo_id)'))
            ->where('x.empresa_id', $empresaId)->whereNull('x.anulado_en')->whereColumn('x.fecha', '>=', 'c.saldo_fecha')->when($cuentaId, fn ($q) => $q->where('c.id', $cuentaId));
        $columnas = 'c.id as cuenta_id, x.id as ref, x.fecha, x.fecha_valor, x.origen, x.referencia, x.operacion, x.registrado_nombre as por, x.created_at as creado';
        $sin = "null::bigint as comprobante_id, coalesce(i.cliente_id, p.cliente_id) as cliente_id, CASE WHEN i.id IS NOT NULL THEN 'ingresos' WHEN p.id IS NOT NULL THEN 'prestamos' END as desde, x.transferencia_id is not null as de_transferencia";

        return $mano('cuenta_empresa_id')->selectRaw("$columnas, $sin, x.tipo as clase, x.concepto || CASE WHEN o.id IS NULL THEN '' ELSE ' (A '||o.banco||' '||o.numero||')' END as detalle, CASE WHEN x.tipo = 'ingreso' THEN x.monto ELSE -x.monto END as importe")
            ->unionAll($mano('destino_id')->selectRaw("$columnas, $sin, 'recibida' as clase, x.concepto || ' (DE '||o.banco||' '||o.numero||')' as detalle, x.monto_destino as importe"))
            ->unionAll(DB::table('pagos_proveedor as x')->join('cuentas_empresa as c', 'c.id', '=', 'x.cuenta_empresa_id')
                ->where('x.empresa_id', $empresaId)->whereNull('x.anulado_en')->whereColumn('x.fecha', '>=', 'c.saldo_fecha')->when($cuentaId, fn ($q) => $q->where('c.id', $cuentaId))
                ->selectRaw("$columnas, x.comprobante_id, null::bigint as cliente_id, null as desde, false as de_transferencia, 'pago' as clase, CASE WHEN x.tipo = 'detraccion' THEN 'DETRACCIÓN' ELSE 'PAGO' END as detalle, -x.monto_cuenta as importe"));
    }

    /** Desde cuándo se muestran los movimientos si no se elige: los últimos 90 días. */
    public static function desdePorDefecto(): string
    {
        return Carbon::parse(self::hoy())->subDays(90)->toDateString();
    }
}
