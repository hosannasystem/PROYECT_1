<?php

namespace App\Services;

use App\Models\Comprobante;
use App\Models\CuentaBancariaProveedor;
use App\Models\CuentaEmpleado;
use App\Models\CuentaEmpresa;
use App\Models\PagoProveedor;
use App\Models\ProgramacionPago;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * «Pagar a proveedores» de Tesorería: los pagos que programó Logística
 * (PagosProveedores). El tesorero puede ponerles otra fecha con un
 * comentario y registra lo pagado: al proveedor y, aparte, su detracción.
 * El comprobante queda pagado cuando ya no falta ninguna de las dos.
 */
class PagosTesoreria
{
    public const POR_PAGINA = 30;

    /** Lo programado que falta pagar, primero lo más antiguo. */
    public static function pendientes(int $empresaId, string $buscar = '', ?string $tipo = null): array
    {
        $filas = PagosProveedores::filas(PagosProveedores::base($empresaId)->when($tipo, fn ($q, $t) => $q->where('tipo_comprobante', $t))->whereHas('programacion', fn ($q) => $q->whereNull('pagado_en'))->get(), $empresaId, $buscar)
            ->sortBy([['fecha_pago', 'asc'], ['id', 'asc']])->values();
        $hoy = PagosProveedores::hoy();

        return ['data' => $filas, 'hoy' => $hoy, 'tipos' => PagosProveedores::tiposComprobante($empresaId), 'totales' => $filas->groupBy('moneda')->sortKeys()->map(function (Collection $f, string $moneda) use ($hoy) {
            $suma = fn (Collection $x, string $campo) => ['monto' => round($x->sum($campo), 2), 'cantidad' => $x->where($campo, '>', 0)->count()];

            return ['moneda' => $moneda, 'hoy' => $suma($f->where('fecha_pago', '<=', $hoy), 'por_pagar'), 'total' => $suma($f, 'por_pagar'), 'detraccion' => $suma($f, 'detraccion_por_pagar')];
        })->values()];
    }

    /** Los mismos filtros de la pantalla «Pagar a proveedores» => cómo se leen. */
    public const FILTROS = ['atrasados' => 'Atrasados', 'hoy' => 'Para hoy', 'semana' => 'Próximos 7 días', 'detraccion' => 'Detracciones por pagar'];

    /** Lo pendiente con el filtro elegido y sus sumas (por moneda, y por proveedor), para el Excel y el PDF. */
    public static function porPagar(int $empresaId, string $buscar, ?string $filtro, ?string $tipo = null): array
    {
        $hoy = PagosProveedores::hoy();
        $semana = Carbon::parse($hoy)->addDays(7)->toDateString();
        $filas = self::pendientes($empresaId, $buscar, $tipo)['data']->filter(fn ($f) => match ($filtro) {
            'atrasados' => $f['por_pagar'] > 0 && $f['fecha_pago'] < $hoy,
            'hoy' => $f['por_pagar'] > 0 && $f['fecha_pago'] === $hoy,
            'semana' => $f['por_pagar'] > 0 && $f['fecha_pago'] > $hoy && $f['fecha_pago'] <= $semana,
            'detraccion' => $f['detraccion_por_pagar'] > 0,
            default => true,
        })->values();
        $sumar = fn (array $por, array $datos) => $filas->groupBy(fn ($f) => implode('|', array_map(fn ($c) => $f[$c], $por)))->map(function (Collection $x) use ($datos) {
            [$pago, $detraccion] = [round($x->sum('por_pagar'), 2), round($x->sum('detraccion_por_pagar'), 2)];

            return array_intersect_key($x->first(), array_flip($datos)) + ['comprobantes' => $x->count(), 'monto' => round($x->sum('monto'), 2), 'por_pagar' => $pago, 'detraccion' => $detraccion, 'saldo' => round($pago + $detraccion, 2)];
        });

        return ['hoy' => $hoy, 'data' => $filas,
            'filtros' => collect([$filtro ? self::FILTROS[$filtro] : null, $tipo ? "Tipo de comprobante: $tipo" : null, trim($buscar) === '' ? null : 'Búsqueda: '.trim($buscar)])->filter()->join('  |  '),
            'totales' => $sumar(['moneda'], ['moneda'])->sortBy('moneda')->values(),
            'proveedores' => $sumar(['moneda', 'ruc'], ['moneda', 'ruc', 'proveedor'])->sortBy([['moneda', 'asc'], ['saldo', 'desc']])->values()];
    }

    /** Lo ya pagado, primero lo último. */
    public static function pagados(int $empresaId, string $buscar, int $pagina, ?string $tipo = null): array
    {
        $ids = ProgramacionPago::where('empresa_id', $empresaId)->whereNotNull('pagado_en')->pluck('pagado_en', 'comprobante_id');
        $filas = PagosProveedores::filas(PagosProveedores::base($empresaId)->when($tipo, fn ($q, $t) => $q->where('tipo_comprobante', $t))->whereIn('id', $ids->keys())->get(), $empresaId, $buscar)->sortByDesc(fn ($f) => [$f['pagos']['proveedor']['fecha'], $f['id']])->values();

        return ['data' => $filas->forPage($pagina, self::POR_PAGINA)->values(), 'tipos' => PagosProveedores::tiposComprobante($empresaId), 'total' => $filas->count(), 'por_pagina' => self::POR_PAGINA];
    }

    public static function reprogramar(CuentaEmpleado $cuenta, int $id, string $fecha, string $comentario): array
    {
        if ($fecha < PagosProveedores::hoy()) {
            throw ValidationException::withMessages(['fecha' => ['La nueva fecha no puede ser anterior a hoy.']]);
        }
        $quien = CuentasEmpresa::tesorero($cuenta);
        DB::transaction(function () use ($cuenta, $id, $fecha, $comentario, $quien) {
            [$c, $p] = self::programado($cuenta->empresa_id, $id);
            abort_if($c->pagoVigente(PagoProveedor::PROVEEDOR) !== null, 409, 'Ya se pagó al proveedor: no hay nada que reprogramar.');
            $p->forceFill(['reprogramada_para' => $fecha, 'comentario' => $comentario, 'reprogramada_en' => now(), 'reprogramada_por' => $quien->id, 'reprogramada_nombre' => $quien->nombre_completo])->save();
        });

        return PagosProveedores::una($id);
    }

    /** @param array{tipo: string, fecha: string, banco: string, cuenta: ?string, operacion: string, cuenta_empresa_id: ?int, monto_cuenta: ?string} $d */
    public static function pagar(CuentaEmpleado $cuenta, int $id, array $d): array
    {
        if ($d['fecha'] > PagosProveedores::hoy()) {
            throw ValidationException::withMessages(['fecha' => ['La fecha de pago no puede ser futura.']]);
        }
        $quien = CuentasEmpresa::tesorero($cuenta);
        DB::transaction(function () use ($cuenta, $id, $d, $quien) {
            [$c, $p] = self::programado($cuenta->empresa_id, $id);
            if ($d['fecha'] < $c->fecha_emision->toDateString()) {
                throw ValidationException::withMessages(['fecha' => ['La fecha de pago no puede ser anterior a la emisión del comprobante ('.$c->fecha_emision->format('d/m/Y').').']]);
            }
            $detraccion = $d['tipo'] === PagoProveedor::DETRACCION;
            abort_if($detraccion && $c->detraccion === null, 409, 'Este comprobante no lleva detracción.');
            abort_if($c->pagoVigente($d['tipo']) !== null, 409, $detraccion ? 'La detracción ya está pagada.' : 'Ya se pagó al proveedor.');
            $monto = $detraccion ? $c->detraccion : ($c->corriente ?? $c->monto);
            (new PagoProveedor)->forceFill(self::deDonde($c, $d, (string) $monto) + $d + ['empresa_id' => $c->empresa_id, 'comprobante_id' => $c->id, 'monto' => $monto,
                'registrado_por' => $quien->id, 'registrado_nombre' => $quien->nombre_completo])->save();
            self::actualizar($c, $p);
        });

        return PagosProveedores::una($id);
    }

    /** De qué cuenta de la empresa sale. Si es en otra moneda, el tesorero escribe cuánto salió. */
    private static function deDonde(Comprobante $c, array $d, string $monto): array
    {
        $activas = CuentaEmpresa::where('empresa_id', $c->empresa_id)->where('activo', true);
        if (! $d['cuenta_empresa_id']) {
            // Mientras la empresa no registre sus cuentas, se paga sin decir de cuál.
            return $activas->exists() ? throw ValidationException::withMessages(['cuenta_empresa_id' => ['Elige de qué cuenta sale el dinero.']]) : ['cuenta_empresa_id' => null, 'monto_cuenta' => null];
        }
        $cuenta = $activas->find($d['cuenta_empresa_id']) ?? throw ValidationException::withMessages(['cuenta_empresa_id' => ['Esa cuenta no está activa.']]);
        if ($cuenta->moneda_id !== $c->moneda_id && ! $d['monto_cuenta']) {
            throw ValidationException::withMessages(['monto_cuenta' => ['Escribe cuánto salió de la cuenta, porque es en otra moneda.']]);
        }

        return ['cuenta_empresa_id' => $cuenta->id, 'monto_cuenta' => $cuenta->moneda_id === $c->moneda_id ? $monto : $d['monto_cuenta']];
    }

    /** Se registró mal: queda anulado con su motivo y el comprobante vuelve a los pendientes. */
    public static function anular(CuentaEmpleado $cuenta, int $id, string $tipo, string $motivo): array
    {
        $quien = CuentasEmpresa::tesorero($cuenta);
        DB::transaction(function () use ($cuenta, $id, $tipo, $motivo, $quien) {
            [$c, $p] = self::programado($cuenta->empresa_id, $id);
            $pago = $c->pagoVigente($tipo) ?? abort(409, 'Ese pago no está registrado.');
            $pago->forceFill(['anulado_en' => now(), 'anulado_motivo' => $motivo, 'anulado_nombre' => $quien->nombre_completo])->save();
            self::actualizar($c, $p);
        });

        return PagosProveedores::una($id);
    }

    /** De dónde sale (las cuentas de la empresa) y a dónde va: las del proveedor en la moneda del comprobante; para la detracción, la de detracciones. */
    public static function cuentas(int $empresaId, int $id): array
    {
        $c = PagosProveedores::buscar($empresaId, $id);
        $todas = $c->proveedor->cuentasBancarias()->with('moneda:id,simbolo')->get();
        $fila = fn (CuentaBancariaProveedor $x) => ['id' => $x->id, 'banco' => $x->banco, 'tipo' => $x->nomenclatura, 'cuenta' => $x->numero_cuenta, 'cci' => $x->cci];
        [$detraccion, $normales] = $todas->partition(fn ($x) => $x->nomenclatura === 'DETRACCIÓN');

        return ['empresa' => CuentasEmpresa::lista($empresaId)->where('activo', true)->map(fn ($x) => ['misma_moneda' => $x['moneda_id'] === $c->moneda_id] + $x)->sortByDesc('misma_moneda')->values(),
            'proveedor' => $normales->where('moneda_id', $c->moneda_id)->map($fila)->values(),
            // Si no la registró en sus cuentas, la que puso en el comprobante.
            'detraccion' => $detraccion->isNotEmpty() ? $detraccion->map($fila)->values()
                : ($c->detraccion_cuenta ? [['id' => 0, 'banco' => 'BANCO DE LA NACIÓN', 'tipo' => 'DETRACCIÓN', 'cuenta' => $c->detraccion_cuenta, 'cci' => null]] : [])];
    }

    /** @return array{0: Comprobante, 1: ProgramacionPago} */
    private static function programado(int $empresaId, int $id): array
    {
        $c = PagosProveedores::buscar($empresaId, $id, true);

        return [$c, $c->programacion ?? abort(409, 'Logística quitó la programación de este pago.')];
    }

    private static function actualizar(Comprobante $c, ProgramacionPago $p): void
    {
        $c->unsetRelation('pagos');
        $completo = $c->pagoVigente(PagoProveedor::PROVEEDOR) !== null && ($c->detraccion === null || $c->pagoVigente(PagoProveedor::DETRACCION) !== null);
        $p->forceFill(['pagado_en' => $completo ? Carbon::now() : null])->save();
    }
}
