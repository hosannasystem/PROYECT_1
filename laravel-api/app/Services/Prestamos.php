<?php

namespace App\Services;

use App\Models\Cliente;
use App\Models\CuentaEmpleado;
use App\Models\CuentaEmpresa;
use App\Models\MovimientoCuenta;
use App\Models\Prestamo;
use App\Models\PrestamoCuota;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * «Préstamos»: lo que una caja o un socio le prestó a la empresa. Lo recibido
 * entra a una cuenta como ABONO y cada cuota pagada sale como CARGO. TOTAL
 * DEUDA = montos + intereses de todas las cuotas.
 */
class Prestamos
{
    public const POR_PAGINA = 50;

    /** Lo más que baja en un Excel. */
    public const MAX = 1000;

    public const MAX_CUOTAS_EXCEL = 5000;

    public const MAX_CUOTAS = 120;

    /** «Por vencer» = en estos días. */
    public const DIAS = 7;

    /** estado => cómo se lee */
    public const ESTADOS = ['al_dia' => 'AL DÍA', 'por_vencer' => 'POR VENCER', 'vencido' => 'VENCIDO', 'pagado' => 'PAGADO', 'anulado' => 'ANULADO'];

    /** @param array{desde: ?string, hasta: ?string, estado: ?string, buscar: ?string} $f */
    public static function lista(int $empresaId, array $f, int $pagina): array
    {
        $total = self::base($empresaId, $f)->count();
        $pagina = max(1, min($pagina, (int) ceil($total / self::POR_PAGINA)));

        return ['data' => self::filas(self::base($empresaId, $f)->forPage($pagina, self::POR_PAGINA), ($pagina - 1) * self::POR_PAGINA), 'total' => $total, 'pagina' => $pagina, 'por_pagina' => self::POR_PAGINA,
            'totales' => self::totales($empresaId, $f), 'avisos' => self::avisos($empresaId)];
    }

    /** Todo lo encontrado y sus cuotas, para el Excel. */
    public static function completo(int $empresaId, array $f): array
    {
        if (($n = self::base($empresaId, $f)->count()) > self::MAX) {
            throw ValidationException::withMessages(['desde' => ["Son $n préstamos, demasiados para un solo Excel (máximo ".self::MAX.'). Elige menos días.']]);
        }
        if (($n = (int) self::base($empresaId, $f)->reorder()->sum('q.cuotas')) > self::MAX_CUOTAS_EXCEL) {
            throw ValidationException::withMessages(['desde' => ["Son $n cuotas, demasiadas para un solo Excel (máximo ".self::MAX_CUOTAS_EXCEL.'). Elige menos días.']]);
        }
        $dia = fn (string $x) => Carbon::parse($x)->format('d/m/Y');
        $filas = self::filas(self::base($empresaId, $f), 0);

        return ['data' => $filas, 'cuotas' => self::cuotas($filas->pluck('id')->all())->groupBy('prestamo_id'), 'totales' => self::totales($empresaId, $f),
            'filtros' => collect([$f['desde'] ? "Recibido del {$dia($f['desde'])} al {$dia($f['hasta'])}" : 'Todas las fechas', $f['estado'] ? 'Estado: '.self::ESTADOS[$f['estado']] : null, $f['buscar'] ? "Búsqueda: {$f['buscar']}" : null])->filter()->join('  |  ')];
    }

    /** Uno, con sus cuotas y de qué cuenta se recibió. */
    public static function detalle(int $empresaId, int $id): array
    {
        $p = self::filas(self::base($empresaId, ['estado' => null, 'desde' => null, 'hasta' => null, 'buscar' => null])->where('p.id', $id), 0)->first() ?? abort(404, 'Ese préstamo no existe o está anulado.');
        $r = MovimientoCuenta::where('prestamo_id', $id)->whereNull('anulado_en')->first();

        return ['prestamo' => $p, 'cuotas' => self::cuotas([$id]), 'recibido' => $r ? ['cuenta_empresa_id' => $r->cuenta_empresa_id, 'cuenta' => CuentaEmpresa::find($r->cuenta_empresa_id)->corta, 'monto_cuenta' => (float) $r->monto, 'operacion' => $r->operacion] : null];
    }

    /**
     * @param array $d lo ya validado por el controlador: los datos del préstamo, sus «cuotas» y dónde entró (cuenta_empresa_id, monto_cuenta, operacion)
     * @param bool $otro ya dijo que no es el mismo abono que se le mostró
     */
    public static function guardar(User|CuentaEmpleado $u, ?int $id, array $d, bool $otro): Prestamo
    {
        $cuotas = array_values($d['cuotas']);
        $entrada = ['cuenta_empresa_id' => (int) $d['cuenta_empresa_id'], 'operacion' => $d['operacion'], 'monto_cuenta' => $d['monto_cuenta']];
        $d = array_intersect_key($d, array_flip(['cliente_id', 'moneda_id', 'descripcion', 'fin', 'tiempo', 'fecha', 'monto']));
        self::cuadran($cuotas, $d);

        return DB::transaction(function () use ($u, $id, $d, $cuotas, $entrada, $otro) {
            $p = $id === null ? new Prestamo : self::buscar($u->empresa_id, $id);
            abort_if($p->anulado_en !== null, 409, 'Este préstamo está anulado: no se modifica.');
            $quien = Cliente::where('empresa_id', $u->empresa_id)->whereIn('tipo', Prestamo::PRESTAN)->find($d['cliente_id']);
            if ($quien === null || (! $quien->activo && $quien->id !== $p->cliente_id)) {
                self::error('cliente_id', 'Elige un prestamista activo.');
            }
            $pagadas = $p->exists ? self::cuotas([$id])->where('pagada', true) : collect();
            if ($pagadas->isNotEmpty() && (int) $d['moneda_id'] !== $p->moneda_id) {
                self::error('moneda_id', 'Ya tiene cuotas pagadas: su moneda no se cambia.');
            }
            foreach ($pagadas as $x) {
                $n = $cuotas[$x['numero'] - 1] ?? null;
                if ($n === null || $n['vencimiento'] !== $x['vencimiento'] || round((float) $n['monto'], 2) !== $x['monto'] || round((float) $n['interes'], 2) !== $x['interes']) {
                    self::error('cuotas', "La cuota {$x['numero']} ya está pagada: para cambiarla, anula antes su pago.");
                }
                if ($x['pago']['fecha'] < $d['fecha']) {
                    self::error('fecha', "No puede ser después del pago de la cuota {$x['numero']}.");
                }
            }
            $nombre = AccesoIngresos::nombre($u);
            $p->forceFill($d + ['actualizado_nombre' => $nombre] + ($p->exists ? [] : ['empresa_id' => $u->empresa_id, 'registrado_nombre' => $nombre]))->save();
            $hay = $p->cuotas()->get()->keyBy('numero');
            foreach ($cuotas as $i => $x) {
                ($hay[$i + 1] ?? new PrestamoCuota)->forceFill(['prestamo_id' => $p->id, 'numero' => $i + 1, 'vencimiento' => $x['vencimiento'], 'monto' => $x['monto'], 'interes' => $x['interes']])->save();
            }
            $p->cuotas()->where('numero', '>', count($cuotas))->delete();
            self::recibir($p, $entrada, $nombre, $otro);
            self::conceptos($p, count($cuotas));

            return $p;
        });
    }

    public static function anular(User|CuentaEmpleado $u, int $id, string $motivo): void
    {
        DB::transaction(function () use ($u, $id, $motivo) {
            $p = self::buscar($u->empresa_id, $id);
            abort_if($p->anulado_en !== null, 409, 'Este préstamo ya está anulado.');
            abort_if(self::cuotas([$id])->contains('pagada', true), 409, 'Este préstamo ya tiene cuotas pagadas: para anularlo, anula antes sus pagos.');
            $anulado = ['anulado_en' => now(), 'anulado_motivo' => $motivo, 'anulado_nombre' => AccesoIngresos::nombre($u)];
            $p->forceFill($anulado)->save();
            MovimientoCuenta::where('prestamo_id', $id)->whereNull('anulado_en')->get()->each(fn ($m) => $m->forceFill($anulado)->save());
        });
    }

    /**
     * @param array{fecha: string, cuenta_empresa_id: int, monto_cuenta: ?string, operacion: string} $d
     */
    public static function pagar(User|CuentaEmpleado $u, int $id, int $numero, array $d, bool $otro): CuentaEmpresa
    {
        return DB::transaction(function () use ($u, $id, $numero, $d, $otro) {
            $p = self::buscar($u->empresa_id, $id);
            abort_if($p->anulado_en !== null, 409, 'Este préstamo está anulado.');
            $k = $p->cuotas()->where('numero', $numero)->first() ?? abort(404, 'Esa cuota no existe.');
            abort_if(MovimientoCuenta::where('prestamo_cuota_id', $k->id)->whereNull('anulado_en')->exists(), 409, "La cuota $numero ya está pagada.");
            if ($d['fecha'] < $p->fecha->toDateString()) {
                self::error('fecha', "El préstamo se recibió el {$p->fecha->format('d/m/Y')}: no puede ser antes.");
            }
            $c = self::cuenta($p, (int) $d['cuenta_empresa_id']);
            $misma = $c->moneda_id === $p->moneda_id;
            $sale = $d['monto_cuenta'] ?? ($misma ? $k->total() : self::error('monto_cuenta', 'Escribe cuánto salió de la cuenta, porque es en otra moneda.'));
            // Puede salir más (la mora), pero no menos.
            if ($misma && round((float) $sale, 2) < (float) $k->total()) {
                self::error('monto_cuenta', 'Es menos que la cuota: '.number_format((float) $k->total(), 2).'.');
            }
            if (! $otro) {
                CuentasEmpresa::parecido($c, 'egreso', $d['fecha'], $sale, $d['operacion']);
            }
            (new MovimientoCuenta)->forceFill(['empresa_id' => $p->empresa_id, 'cuenta_empresa_id' => $c->id, 'tipo' => 'egreso', 'fecha' => $d['fecha'], 'monto' => $sale, 'operacion' => $d['operacion'], 'concepto' => 'CUOTA',
                'prestamo_cuota_id' => $k->id, 'registrado_nombre' => AccesoIngresos::nombre($u)])->save();
            self::conceptos($p, $p->cuotas()->count());

            return $c;
        });
    }

    public static function anularPago(User|CuentaEmpleado $u, int $id, int $numero, string $motivo): void
    {
        DB::transaction(function () use ($u, $id, $numero, $motivo) {
            $k = self::buscar($u->empresa_id, $id)->cuotas()->where('numero', $numero)->first() ?? abort(404, 'Esa cuota no existe.');
            $m = MovimientoCuenta::where('prestamo_cuota_id', $k->id)->whereNull('anulado_en')->first() ?? abort(409, 'Esa cuota no está pagada.');
            $m->forceFill(['anulado_en' => now(), 'anulado_motivo' => $motivo, 'anulado_nombre' => AccesoIngresos::nombre($u)])->save();
        });
    }

    /** Las cuotas suman el préstamo y van en orden de fecha. */
    private static function cuadran(array $cuotas, array $d): void
    {
        $antes = $d['fecha'];
        foreach ($cuotas as $i => $x) {
            $n = $i + 1;
            if ($x['vencimiento'] < $antes) {
                self::error('cuotas', $i ? "La cuota $n vence antes que la cuota $i." : 'La primera cuota vence antes de recibir el préstamo.');
            }
            if ((float) $x['monto'] + (float) $x['interes'] <= 0) {
                self::error('cuotas', "La cuota $n no tiene monto.");
            }
            $antes = $x['vencimiento'];
        }
        $suma = round(array_sum(array_column($cuotas, 'monto')), 2);
        if ($suma !== round((float) $d['monto'], 2)) {
            self::error('cuotas', 'Los montos de las cuotas (sin interés) suman '.number_format($suma, 2).' y el préstamo es de '.number_format((float) $d['monto'], 2).'.');
        }
    }

    /** El abono de lo recibido. Si se corrige dónde, cuándo o cuánto entró, el anterior queda anulado y se registra otro. */
    private static function recibir(Prestamo $p, array $e, string $nombre, bool $otro): void
    {
        $ya = MovimientoCuenta::where('prestamo_id', $p->id)->whereNull('anulado_en')->lockForUpdate()->first();
        $c = self::cuenta($p, $e['cuenta_empresa_id'], $ya?->cuenta_empresa_id);
        $misma = $c->moneda_id === $p->moneda_id;
        $entra = $e['monto_cuenta'] ?? ($misma ? (string) $p->monto : self::error('monto_cuenta', 'Escribe cuánto entró a la cuenta, porque es en otra moneda.'));
        // Puede entrar menos (la caja descuenta gastos), pero no más.
        if ($misma && round((float) $entra, 2) > (float) $p->monto) {
            self::error('monto_cuenta', 'No puede entrar más que el préstamo.');
        }
        if ($ya !== null) {
            if ($ya->cuenta_empresa_id === $c->id && $ya->fecha->equalTo($p->fecha) && round((float) $ya->monto, 2) === round((float) $entra, 2) && $ya->operacion === $e['operacion']) {
                return;
            }
            $ya->forceFill(['anulado_en' => now(), 'anulado_motivo' => 'SE CORRIGIÓ EL PRÉSTAMO', 'anulado_nombre' => $nombre])->save();
        }
        if (! $otro) {
            CuentasEmpresa::parecido($c, 'ingreso', $p->fecha->toDateString(), (string) $entra, $e['operacion']);
        }
        (new MovimientoCuenta)->forceFill(['empresa_id' => $p->empresa_id, 'cuenta_empresa_id' => $c->id, 'tipo' => 'ingreso', 'fecha' => $p->fecha, 'monto' => $entra, 'operacion' => $e['operacion'], 'concepto' => 'PRÉSTAMO', 'prestamo_id' => $p->id, 'registrado_nombre' => $nombre])->save();
    }

    /** Lo que se lee en los movimientos de la cuenta, al día con la descripción y el número de cuotas. */
    private static function conceptos(Prestamo $p, int $n): void
    {
        $de = fn (string $que) => mb_substr("$que: $p->descripcion", 0, 200);
        MovimientoCuenta::where('prestamo_id', $p->id)->whereNull('anulado_en')->update(['concepto' => $de('PRÉSTAMO')]);
        foreach (MovimientoCuenta::whereNull('movimientos_cuenta.anulado_en')->join('prestamo_cuotas as k', 'k.id', '=', 'movimientos_cuenta.prestamo_cuota_id')->where('k.prestamo_id', $p->id)->pluck('k.numero', 'movimientos_cuenta.id') as $id => $numero) {
            MovimientoCuenta::whereKey($id)->update(['concepto' => $de("CUOTA $numero DE $n")]);
        }
    }

    /** Una cuenta activa (o la que ya tenía). Queda reservada: de a un movimiento por cuenta. */
    private static function cuenta(Prestamo $p, int $id, ?int $actual = null): CuentaEmpresa
    {
        $c = CuentaEmpresa::where('empresa_id', $p->empresa_id)->with('moneda')->lockForUpdate()->find($id);

        return $c !== null && ($c->activo || $c->id === $actual) ? $c : self::error('cuenta_empresa_id', 'Elige una cuenta activa de la empresa.');
    }

    private static function buscar(int $empresaId, int $id): Prestamo
    {
        return Prestamo::where('empresa_id', $empresaId)->lockForUpdate()->find($id) ?? abort(404, 'Ese préstamo no existe.');
    }

    private static function cuotas(array $ids): Collection
    {
        $hoy = CuentasEmpresa::hoy();

        return DB::table('prestamo_cuotas as k')->leftJoin('movimientos_cuenta as x', fn ($j) => $j->on('x.prestamo_cuota_id', '=', 'k.id')->whereNull('x.anulado_en'))->leftJoin('cuentas_empresa as c', 'c.id', '=', 'x.cuenta_empresa_id')->leftJoin('monedas as m', 'm.id', '=', 'c.moneda_id')
            ->whereIntegerInRaw('k.prestamo_id', $ids)->orderBy('k.prestamo_id')->orderBy('k.numero')
            ->selectRaw("k.*, x.id as pago, x.fecha, x.monto as salio, x.operacion, x.registrado_nombre, c.banco || ' ' || c.numero as cuenta, m.simbolo")->get()
            ->map(fn ($k) => ['prestamo_id' => $k->prestamo_id, 'numero' => $k->numero, 'vencimiento' => $k->vencimiento, 'monto' => (float) $k->monto, 'interes' => (float) $k->interes, 'total' => round($k->monto + $k->interes, 2), 'pagada' => $k->pago !== null,
                'dias' => $k->pago === null ? (int) Carbon::parse($hoy)->diffInDays(Carbon::parse($k->vencimiento)) : null,
                'pago' => $k->pago === null ? null : ['fecha' => $k->fecha, 'monto' => (float) $k->salio, 'moneda' => $k->simbolo, 'cuenta' => $k->cuenta, 'operacion' => $k->operacion, 'por' => $k->registrado_nombre]]);
    }

    /** p préstamo, c la caja o el socio, m moneda y q sus cuotas; lo último recibido primero. Sin estado: todo menos lo anulado. */
    private static function base(int $empresaId, array $f): Builder
    {
        $hoy = CuentasEmpresa::hoy();
        $pronto = Carbon::parse($hoy)->addDays(self::DIAS)->toDateString();
        $cuotas = DB::table('prestamo_cuotas as k')->leftJoin('movimientos_cuenta as x', fn ($j) => $j->on('x.prestamo_cuota_id', '=', 'k.id')->whereNull('x.anulado_en'))->groupBy('k.prestamo_id')
            ->selectRaw('k.prestamo_id, count(*) as cuotas, count(x.id) as pagadas, sum(k.interes) as interes, sum(k.monto + k.interes) as deuda, coalesce(sum(k.monto + k.interes) filter (where x.id is not null), 0) as pagado,
                min(k.vencimiento) filter (where x.id is null) as vence, (array_agg(k.numero order by k.numero) filter (where x.id is null))[1] as proxima, (array_agg(k.monto + k.interes order by k.numero) filter (where x.id is null))[1] as proxima_total');

        return DB::table('prestamos as p')->join('clientes as c', 'c.id', '=', 'p.cliente_id')->join('monedas as m', 'm.id', '=', 'p.moneda_id')->joinSub($cuotas, 'q', 'q.prestamo_id', '=', 'p.id')->where('p.empresa_id', $empresaId)
            ->when($f['estado'] === 'anulado', fn ($q) => $q->whereNotNull('p.anulado_en'), fn ($q) => $q->whereNull('p.anulado_en'))
            ->when($f['estado'] === 'pagado', fn ($q) => $q->whereNull('q.vence'))
            ->when($f['estado'] === 'vencido', fn ($q) => $q->where('q.vence', '<', $hoy))
            ->when($f['estado'] === 'por_vencer', fn ($q) => $q->whereBetween('q.vence', [$hoy, $pronto]))
            ->when($f['estado'] === 'al_dia', fn ($q) => $q->where('q.vence', '>', $pronto))
            ->when($f['desde'], fn ($q, $d) => $q->where('p.fecha', '>=', $d))
            ->when($f['hasta'], fn ($q, $d) => $q->where('p.fecha', '<=', $d))
            ->when($f['buscar'], fn ($q, $t) => $q->whereRaw("concat_ws(' | ', c.razon_social, c.documento, p.descripcion, p.fin) ilike ?", ['%'.addcslashes($t, '%_\\').'%']))
            ->orderByDesc('p.fecha')->orderByDesc('p.id');
    }

    private static function filas(Builder $q, int $antes): Collection
    {
        $hoy = CuentasEmpresa::hoy();
        $pronto = Carbon::parse($hoy)->addDays(self::DIAS)->toDateString();

        return $q->selectRaw('p.*, c.tipo as quien, c.documento, c.razon_social, c.cuenta_banco, c.cuenta_tipo, c.cuenta_numero, c.cuenta_cci, m.simbolo, m.codigo, q.cuotas, q.pagadas, q.interes, q.deuda, q.pagado, q.vence, q.proxima, q.proxima_total')->get()->map(fn ($p, $n) => [
            'item' => $antes + $n + 1, 'id' => $p->id, 'descripcion' => $p->descripcion, 'fin' => $p->fin, 'tiempo' => $p->tiempo, 'fecha' => $p->fecha, 'cliente_id' => $p->cliente_id, 'quien' => $p->quien, 'documento' => $p->documento, 'cliente' => $p->razon_social,
            'moneda_id' => $p->moneda_id, 'moneda' => $p->simbolo, 'moneda_codigo' => $p->codigo, 'monto' => (float) $p->monto, 'interes' => (float) $p->interes, 'deuda' => (float) $p->deuda, 'pagado' => (float) $p->pagado, 'falta' => round($p->deuda - $p->pagado, 2),
            'cuotas' => (int) $p->cuotas, 'pagadas' => (int) $p->pagadas, 'vence' => $p->vence, 'proxima' => $p->proxima, 'proxima_total' => $p->proxima_total === null ? null : (float) $p->proxima_total,
            'estado' => match (true) {
                $p->anulado_en !== null => 'anulado',
                $p->vence === null => 'pagado',
                $p->vence < $hoy => 'vencido',
                $p->vence <= $pronto => 'por_vencer',
                default => 'al_dia',
            }, 'anulado_motivo' => $p->anulado_motivo, 'anulado_nombre' => $p->anulado_nombre, 'registrado' => $p->registrado_nombre,
            'transferir' => $p->cuenta_banco === null ? null : ['banco' => $p->cuenta_banco, 'tipo' => $p->cuenta_tipo, 'numero' => $p->cuenta_numero, 'cci' => $p->cuenta_cci],
        ]);
    }

    private static function totales(int $empresaId, array $f): Collection
    {
        return self::base($empresaId, $f)->reorder()->groupBy('m.simbolo')->orderBy('m.simbolo')->selectRaw('m.simbolo, count(*) as n, sum(p.monto) as monto, sum(q.interes) as interes, sum(q.deuda) as deuda, sum(q.pagado) as pagado')->get()
            ->map(fn ($x) => ['moneda' => $x->simbolo, 'prestamos' => (int) $x->n, 'monto' => (float) $x->monto, 'interes' => (float) $x->interes, 'deuda' => (float) $x->deuda, 'pagado' => (float) $x->pagado, 'falta' => round($x->deuda - $x->pagado, 2)]);
    }

    /** Las cuotas vencidas y las que vencen pronto, de todos los préstamos: por moneda. */
    private static function avisos(int $empresaId): array
    {
        $hoy = CuentasEmpresa::hoy();
        $x = DB::table('prestamo_cuotas as k')->join('prestamos as p', 'p.id', '=', 'k.prestamo_id')->join('monedas as m', 'm.id', '=', 'p.moneda_id')->where('p.empresa_id', $empresaId)->whereNull('p.anulado_en')
            ->where('k.vencimiento', '<=', Carbon::parse($hoy)->addDays(self::DIAS)->toDateString())->whereNotExists(fn ($q) => $q->from('movimientos_cuenta as x')->whereColumn('x.prestamo_cuota_id', 'k.id')->whereNull('x.anulado_en'))
            ->groupByRaw('1, 2')->orderBy('moneda')->selectRaw('k.vencimiento < ? as vencida, m.simbolo as moneda, count(*) as cuotas, sum(k.monto + k.interes) as total', [$hoy])->get()->map(fn ($x) => ['vencida' => $x->vencida, 'moneda' => $x->moneda, 'cuotas' => (int) $x->cuotas, 'total' => (float) $x->total]);

        return ['vencidas' => $x->where('vencida', true)->values(), 'por_vencer' => $x->where('vencida', false)->values()];
    }

    private static function error(string $campo, string $texto): never
    {
        throw ValidationException::withMessages([$campo => [$texto]]);
    }
}
