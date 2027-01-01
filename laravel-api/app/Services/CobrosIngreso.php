<?php

namespace App\Services;

use App\Models\CuentaEmpleado;
use App\Models\CuentaEmpresa;
use App\Models\MovimientoCuenta;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Los pagos de los clientes: lo corriente y la detracción por separado, en
 * una o varias partes. Cada uno es un ingreso (ABONO) de la cuenta donde
 * entró, así que su saldo sube solo; al anularlo, vuelve a como estaba.
 */
class CobrosIngreso
{
    /** parte => cómo se lee */
    public const PARTES = ['corriente' => 'CORRIENTE', 'detraccion' => 'DETRACCIÓN'];

    /** El ingreso, sus pagos y las cuentas donde puede entrar el dinero. */
    public static function detalle(int $empresaId, int $id): array
    {
        $i = Ingresos::una($empresaId, $id);

        return ['ingreso' => $i, 'partes' => self::PARTES,
            'pagos' => DB::table('movimientos_cuenta as x')->join('cuentas_empresa as c', 'c.id', '=', 'x.cuenta_empresa_id')->join('monedas as m', 'm.id', '=', 'c.moneda_id')
                ->where('x.ingreso_id', $id)->whereNull('x.anulado_en')->orderBy('x.fecha')->orderBy('x.id')
                ->selectRaw("x.id, x.cobro_parte, x.cobro_monto, x.fecha, x.monto, x.operacion, x.registrado_nombre, c.banco || ' ' || c.numero as cuenta, c.moneda_id, m.simbolo")->get()
                ->map(fn ($x) => ['id' => $x->id, 'parte' => $x->cobro_parte, 'monto' => (float) $x->cobro_monto, 'fecha' => $x->fecha, 'cuenta' => $x->cuenta, 'operacion' => $x->operacion, 'por' => $x->registrado_nombre,
                    'entro' => $x->moneda_id === $i['moneda_id'] ? null : (float) $x->monto, 'entro_moneda' => $x->simbolo]),
            'cuentas' => CuentasEmpresa::lista($empresaId)->where('activo', true)->map(fn ($c) => array_intersect_key($c, array_flip(['id', 'banco', 'numero', 'tipo', 'moneda_id', 'moneda', 'moneda_codigo', 'saldo', 'saldo_fecha'])))->values()];
    }

    /**
     * @param array{parte: string, monto: string, fecha: string, cuenta_empresa_id: int, monto_cuenta: ?string, operacion: string} $d
     * @param bool $otro ya dijo que no es el mismo abono que se le mostró
     */
    public static function registrar(User|CuentaEmpleado $u, int $id, array $d, bool $otro): CuentaEmpresa
    {
        if ($d['fecha'] > CuentasEmpresa::hoy()) {
            self::error('fecha', 'La fecha no puede ser futura.');
        }

        return DB::transaction(function () use ($u, $id, $d, $otro) {
            $i = Ingresos::buscar($u->empresa_id, $id);
            abort_if($i->anulado_en !== null, 409, 'Este ingreso está anulado.');
            $detraccion = $d['parte'] === 'detraccion';
            abort_if($detraccion && $i->detraccion === null, 409, 'Este ingreso no lleva detracción.');
            $falta = round(($detraccion ? (float) $i->detraccion : $i->total - $i->detraccion) - (float) MovimientoCuenta::where('ingreso_id', $id)->where('cobro_parte', $d['parte'])->whereNull('anulado_en')->sum('cobro_monto'), 2);
            abort_if($falta <= 0, 409, $detraccion ? 'La detracción ya está pagada.' : 'Lo corriente ya está pagado.');
            if (round((float) $d['monto'], 2) > $falta) {
                self::error('monto', 'Es más de lo que falta: '.number_format($falta, 2).'.');
            }
            // De a uno por cuenta: así dos personas no registran el mismo abono a la vez.
            $c = CuentaEmpresa::where('empresa_id', $u->empresa_id)->where('activo', true)->with('moneda')->lockForUpdate()->find($d['cuenta_empresa_id']) ?? self::error('cuenta_empresa_id', 'Elige una cuenta activa de la empresa.');
            $entra = $c->moneda_id === $i->moneda_id ? $d['monto'] : ($d['monto_cuenta'] ?? self::error('monto_cuenta', 'Escribe cuánto entró a la cuenta, porque es en otra moneda.'));
            if (! $otro) {
                self::parecido($c, $d, $entra);
            }
            $factura = $i->serie === null ? '' : " - FACTURA {$i->serie}-{$i->numero}";
            $antes = $detraccion ? 'DETRACCIÓN: ' : '';
            (new MovimientoCuenta)->forceFill(['empresa_id' => $u->empresa_id, 'cuenta_empresa_id' => $c->id, 'tipo' => 'ingreso', 'fecha' => $d['fecha'], 'monto' => $entra, 'operacion' => $d['operacion'],
                'concepto' => $antes.mb_substr($i->descripcion, 0, 200 - mb_strlen($antes.$factura)).$factura,
                'ingreso_id' => $id, 'cobro_parte' => $d['parte'], 'cobro_monto' => $d['monto'], 'registrado_nombre' => AccesoIngresos::nombre($u)])->save();

            return $c;
        });
    }

    public static function anular(User|CuentaEmpleado $u, int $id, int $pago, string $motivo): void
    {
        DB::transaction(function () use ($u, $id, $pago, $motivo) {
            Ingresos::buscar($u->empresa_id, $id);
            $m = MovimientoCuenta::where('ingreso_id', $id)->lockForUpdate()->find($pago) ?? abort(404, 'Ese pago no existe.');
            abort_if($m->anulado_en !== null, 409, 'Ese pago ya está anulado.');
            $m->forceFill(['anulado_en' => now(), 'anulado_motivo' => $motivo, 'anulado_nombre' => AccesoIngresos::nombre($u)])->save();
        });
    }

    /** Si el abono ya se anotó a mano o se subió del Excel del banco, registrarlo otra vez duplicaría el saldo. */
    private static function parecido(CuentaEmpresa $c, array $d, string $entra): void
    {
        $m = MovimientoCuenta::where('cuenta_empresa_id', $c->id)->where('tipo', 'ingreso')->whereNull('anulado_en')->where('monto', $entra)
            ->where(fn ($q) => $q->where('operacion', $d['operacion'])->orWhere(fn ($q) => $q->where('fecha', $d['fecha'])->whereNull('ingreso_id')))->first();
        if ($m !== null) {
            abort(response()->json(['parecido' => $m->ingreso_id === null ? 'suelto' : 'cobro', 'message' => "En {$c->banco} {$c->numero} ya hay un abono igual: {$m->fecha->format('d/m/Y')} · {$m->concepto} · {$c->moneda->simbolo} ".number_format((float) $m->monto, 2).' · operación '.($m->operacion ?? '—').'.'], 409));
        }
    }

    private static function error(string $campo, string $texto): never
    {
        throw ValidationException::withMessages([$campo => [$texto]]);
    }
}
