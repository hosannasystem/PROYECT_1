<?php

namespace App\Services;

use App\Models\CuentaEmpleado;
use App\Models\CuentaEmpresa;
use App\Models\MovimientoCuenta;
use App\Models\TipoCambio;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * «Pasar entre cuentas»: dinero que sale de una cuenta de la empresa y entra
 * a otra, con su tipo de cambio si son de monedas distintas y, si el banco la
 * cobra, su comisión. El gerente configura quién lo hace.
 */
class TransferenciasCuenta
{
    /** empresas.transferencias_por */
    public const QUIENES = ['gerente', 'ambos', 'tesorero'];

    public static function quien(int $empresaId): string
    {
        return DB::table('empresas')->where('id', $empresaId)->value('transferencias_por');
    }

    public static function puede(User|CuentaEmpleado $u): bool
    {
        if ($u->empresa_id === null) {
            return false;
        }
        $quien = self::quien($u->empresa_id);

        return $u instanceof User ? $quien !== 'tesorero' : $quien !== 'gerente' && CuentasEmpresa::edita($u);
    }

    public static function exigir(User|CuentaEmpleado $u): void
    {
        abort_unless(self::puede($u), 403, match (self::quien($u->empresa_id)) {
            'gerente' => 'El dinero entre cuentas lo pasa solo el gerente.',
            'tesorero' => 'El dinero entre cuentas lo pasa solo el tesorero.',
            default => 'El dinero entre cuentas lo pasan el gerente y el tesorero.',
        });
    }

    /** El tipo de cambio de Contabilidad que vale ese día (soles por dólar), con la fecha en que se registró. */
    public static function sugerido(int $empresaId, string $fecha): ?array
    {
        $t = TipoCambio::vigente($empresaId, $fecha);

        return $t ? ['valor' => (float) $t->valor, 'fecha' => $t->fecha->toDateString()] : null;
    }

    /**
     * @param array{origen_id: int, destino_id: int, fecha: string, fecha_valor: ?string, monto: string, tipo_cambio: ?string, monto_destino: ?string, comision: ?string, concepto: ?string, operacion: ?string, origen: ?string, referencia: ?string} $d
     */
    public static function pasar(User|CuentaEmpleado $u, array $d): CuentaEmpresa
    {
        self::exigir($u);
        $cuentas = CuentaEmpresa::where('empresa_id', $u->empresa_id)->where('activo', true)->with('moneda')->findMany([$d['origen_id'], $d['destino_id']])->keyBy('id');
        $de = $cuentas[$d['origen_id']] ?? self::error('origen_id', 'Elige una cuenta activa de la empresa.');
        $a = $cuentas[$d['destino_id']] ?? self::error('destino_id', 'Elige una cuenta activa de la empresa.');
        if ($de->id === $a->id) {
            self::error('destino_id', 'Elige una cuenta distinta de la que sale.');
        }
        if ($d['fecha'] > CuentasEmpresa::hoy()) {
            self::error('fecha', 'La fecha no puede ser futura.');
        }
        foreach ([$de, $a] as $c) {
            if ($d['fecha'] < $c->saldo_fecha->toDateString()) {
                self::error('fecha', "El saldo inicial de {$c->corta} es del {$c->saldo_fecha->format('d/m/Y')}: lo anterior ya está incluido.");
            }
        }
        [$entra, $cambio] = $de->moneda_id === $a->moneda_id ? [$d['monto'], null] : [self::entra($de, $d), $d['tipo_cambio']];
        $moneda = fn (CuentaEmpresa $c) => ['PEN' => 'SOLES', 'USD' => 'DÓLARES'][$c->moneda->codigo] ?? $c->moneda->nombre;
        $concepto = $d['concepto'] ?? ($cambio === null ? 'TRANSFERENCIA ENTRE CUENTAS' : "CAMBIO DE ".$moneda($de)." A ".$moneda($a)." T.C. ".rtrim(rtrim(number_format((float) $cambio, 6, '.', ''), '0'), '.'));
        $quien = self::firma($u);

        DB::transaction(function () use ($de, $a, $d, $entra, $cambio, $concepto, $quien) {
            $comun = ['empresa_id' => $de->empresa_id, 'cuenta_empresa_id' => $de->id] + array_intersect_key($d, array_flip(['fecha', 'fecha_valor', 'operacion', 'origen', 'referencia'])) + $quien;
            $t = (new MovimientoCuenta)->forceFill(['tipo' => 'transferencia', 'monto' => $d['monto'], 'destino_id' => $a->id, 'monto_destino' => $entra, 'tipo_cambio' => $cambio, 'concepto' => mb_substr($concepto, 0, 200)] + $comun);
            $t->save();
            if ((float) ($d['comision'] ?? 0) > 0) {
                (new MovimientoCuenta)->forceFill(['tipo' => 'egreso', 'monto' => $d['comision'], 'transferencia_id' => $t->id, 'concepto' => "COMISIÓN POR TRANSFERENCIA A {$a->banco} {$a->numero}"] + $comun)->save();
            }
        });

        return $de;
    }

    /** Quién lo registra o lo anula. El gerente no es un empleado: solo queda su nombre. */
    public static function firma(User|CuentaEmpleado $u): array
    {
        if ($u instanceof User) {
            return ['registrado_por' => null, 'registrado_nombre' => $u->name];
        }
        $e = CuentasEmpresa::tesorero($u);

        return ['registrado_por' => $e->id, 'registrado_nombre' => $e->nombre_completo];
    }

    /** Lo que entra a la otra cuenta. Lo escribe quien registra (el banco redondea a su manera), pero debe cuadrar con el tipo de cambio. */
    private static function entra(CuentaEmpresa $de, array $d): string
    {
        if (empty($d['tipo_cambio'])) {
            self::error('tipo_cambio', 'Escribe el tipo de cambio.');
        }
        if (empty($d['monto_destino'])) {
            self::error('monto_destino', 'Escribe cuánto entra a la otra cuenta.');
        }
        // El tipo de cambio dice cuántos soles vale la otra moneda: de soles a dólares se divide.
        $debe = $de->moneda->codigo === 'PEN' ? $d['monto'] / $d['tipo_cambio'] : $d['monto'] * $d['tipo_cambio'];
        if (abs($debe - $d['monto_destino']) > 0.02 + $debe * 0.000002) {
            self::error('monto_destino', 'No cuadra con el tipo de cambio: debería entrar '.number_format($debe, 2).'.');
        }

        return (string) $d['monto_destino'];
    }

    private static function error(string $campo, string $texto): never
    {
        throw ValidationException::withMessages([$campo => [$texto]]);
    }
}
