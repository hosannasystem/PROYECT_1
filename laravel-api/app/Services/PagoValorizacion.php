<?php

namespace App\Services;

use App\Models\Apu;
use App\Models\ContratoPago;
use App\Models\Empleado;
use App\Models\Orden;
use App\Models\Presupuesto;
use App\Models\Proyecto;
use App\Models\Valorizacion;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Cuánto se paga de cada valorización:
 *
 *   valorización (subtotal de MontosValorizacion) + reajustes = bruta
 *   − adelantos − deductivos = neta (base imponible)
 *   + IGV = total;  − retención (% de la neta, sin IGV) = total a cancelar
 *
 * Cada adelanto se descuenta en proporción a lo valorizado: se propone lo que
 * debería ir descontado hasta esa valorización menos lo ya descontado, así al
 * 100 % queda devuelto. La propuesta no pasa de lo que se cobra: lo que no
 * alcance se propone en la siguiente. Control de proyecto puede escribir otro monto. Nunca se
 * descuenta más de lo recibido. Al cerrar quedan fijos los descuentos y el
 * porcentaje de retención.
 */
class PagoValorizacion
{
    private const CERO = '0.00';

    private const ADELANTOS = ['directo', 'materiales'];

    /**
     * El pago de todas las valorizaciones, de la 1 a la última.
     *
     * @return Collection<int, array<string, mixed>> por id de la valorización
     */
    public static function todas(Proyecto $proyecto, Presupuesto $presupuesto, Collection $todas): Collection
    {
        if ($todas->isEmpty()) {
            return collect();
        }
        $condicion = ContratoPago::de($proyecto);
        $montos = MontosValorizacion::de($proyecto, $presupuesto, $todas, $todas->last())['por_valorizacion'];
        $total = $presupuesto->resumen()['subtotal'];
        $acumulado = self::CERO;
        $descontado = array_fill_keys(self::ADELANTOS, self::CERO);
        $filas = collect();
        foreach ($todas as $v) {
            $subtotal = $montos[$v->id]['subtotal'];
            $acumulado = bcadd($acumulado, $subtotal, 2);
            $fija = $v->cerrado_en !== null && $v->retencion_porcentaje !== null;
            $f = ['valorizacion' => $subtotal, 'reajustes' => $v->reajustes, 'bruta' => bcadd($subtotal, $v->reajustes, 2), 'deductivos' => $v->deductivos,
                'reajustes_motivo' => $v->reajustes_motivo, 'deductivos_motivo' => $v->deductivos_motivo];
            // Lo que queda por cobrar después de lo escrito a mano: hasta ahí se propone.
            $libre = bcsub(bcsub($f['bruta'], $f['deductivos'], 2), bcadd($v->descuento_directo ?? '0', $v->descuento_materiales ?? '0', 2), 2);
            foreach (self::ADELANTOS as $a) {
                $recibido = $condicion->{"adelanto_$a"};
                $queda = self::positivo(bcsub($recibido, $descontado[$a], 2));
                $toca = bccomp($total, '0', 2) > 0 ? Apu::redondear(bcdiv(bcmul($recibido, $acumulado, 8), $total, 12), 2) : self::CERO;
                $f["propuesto_$a"] = self::menor(self::menor($queda, self::positivo(bcsub($toca, $descontado[$a], 2))), self::positivo(bcadd($libre, $v->{"descuento_$a"} ?? '0', 2)));
                $f["escrito_$a"] = $v->{"descuento_$a"};
                $f[$a] = $fija ? $v->{"amortizacion_$a"} : self::menor($queda, $v->{"descuento_$a"} ?? $f["propuesto_$a"]);
                $descontado[$a] = bcadd($descontado[$a], $f[$a], 2);
                $libre = $f["escrito_$a"] === null ? bcsub($libre, $f[$a], 2) : $libre;
            }
            $f['descuentos'] = bcadd(bcadd($f['directo'], $f['materiales'], 2), $f['deductivos'], 2);
            $f['neta'] = bcsub($f['bruta'], $f['descuentos'], 2);
            $base = self::positivo($f['neta']);
            $f['igv'] = Apu::redondear(bcmul($base, (string) Orden::IGV, 6), 2);
            $f['total'] = bcadd($f['neta'], $f['igv'], 2);
            $f['retencion_porcentaje'] = $fija ? $v->retencion_porcentaje : $condicion->retencion;
            $f['retencion'] = Apu::redondear(bcdiv(bcmul($base, $f['retencion_porcentaje'], 6), '100', 8), 2);
            $f['cancelar'] = bcsub($f['total'], $f['retencion'], 2);
            $filas[$v->id] = ['id' => $v->id, 'numero' => $v->numero] + $f;
        }

        return $filas;
    }

    /** Las condiciones de la obra y cuánto de cada adelanto ya se descontó. @param  Collection<int, array<string, mixed>>  $pagos  de todas() */
    public static function condiciones(Proyecto $proyecto, Collection $pagos): array
    {
        $c = ContratoPago::de($proyecto);

        return ['retencion' => $c->retencion, 'registradas' => $c->exists, 'actualizado_nombre' => $c->actualizado_nombre,
            'adelantos' => array_map(function (string $a) use ($c, $pagos) {
                $descontado = $pagos->reduce(fn ($t, $f) => bcadd($t, $f[$a], 2), self::CERO);

                return ['clave' => $a, 'recibido' => $c->{"adelanto_$a"}, 'descontado' => $descontado, 'saldo' => bcsub($c->{"adelanto_$a"}, $descontado, 2)];
            }, self::ADELANTOS)];
    }

    /** @param  array<string, mixed>  $x  retencion, adelanto_directo, adelanto_materiales */
    public static function guardarCondiciones(Empleado $quien, Proyecto $proyecto, array $x): void
    {
        $pone = ['retencion' => self::monto($x['retencion'] ?? null, 'retencion')];
        if (bccomp($pone['retencion'], '100', 2) > 0) {
            self::error('retencion', 'La retención va de 0 a 100 %.');
        }
        foreach (self::ADELANTOS as $a) {
            $pone["adelanto_$a"] = self::monto($x["adelanto_$a"] ?? null, "adelanto_$a");
            // Lo de las cerradas ya no cambia.
            $fijo = Valorizacion::where('proyecto_id', $proyecto->id)->whereNotNull('cerrado_en')->sum("amortizacion_$a");
            if (bccomp($pone["adelanto_$a"], bcadd((string) $fijo, '0', 2), 2) < 0) {
                self::error("adelanto_$a", 'En las valorizaciones cerradas ya se descontaron '.number_format((float) $fijo, 2).': el adelanto no puede ser menor.');
            }
        }
        ContratoPago::de($proyecto)->forceFill($pone + ['actualizado_por' => $quien->id, 'actualizado_nombre' => mb_strtoupper($quien->nombre_completo)])->save();
    }

    /**
     * Los descuentos y reajustes escritos en una valorización abierta, ya revisados. Con directo o materiales en null vale lo propuesto.
     *
     * @param  array<string, mixed>  $x  directo, materiales, deductivos, deductivos_motivo, reajustes, reajustes_motivo
     * @return array<string, ?string>
     */
    public static function revisar(array $x): array
    {
        $pone = [];
        foreach (self::ADELANTOS as $a) {
            $pone["descuento_$a"] = ($x[$a] ?? null) === null ? null : self::monto($x[$a], $a);
        }
        foreach (['deductivos', 'reajustes'] as $c) {
            $pone[$c] = self::monto($x[$c] ?? '0', $c, $c === 'reajustes');
            $motivo = is_string($x["{$c}_motivo"] ?? null) ? trim((string) preg_replace('/\s+/u', ' ', $x["{$c}_motivo"])) : '';
            $hay = bccomp($pone[$c], '0', 2) !== 0;
            if ($hay && ($motivo === '' || mb_strlen($motivo) > 500)) {
                self::error("{$c}_motivo", $motivo === '' ? 'Escribe el motivo de los '.$c.'.' : 'El motivo puede tener hasta 500 letras.');
            }
            $pone["{$c}_motivo"] = $hay ? $motivo : null;
        }

        return $pone;
    }

    /** Los límites de lo escrito: no más de lo que queda del adelanto ni de lo que se cobra. */
    public static function exigirPosible(Proyecto $proyecto, Presupuesto $presupuesto, Collection $todas, Valorizacion $v): void
    {
        $f = self::todas($proyecto, $presupuesto, $todas)[$v->id];
        foreach (self::ADELANTOS as $a) {
            if ($f["escrito_$a"] !== null && bccomp($f["escrito_$a"], $f[$a], 2) > 0) {
                self::error($a, 'Como máximo '.number_format((float) $f[$a], 2).': es lo que falta descontar de ese adelanto.');
            }
        }
        if ($aviso = self::noAlcanza($f)) {
            self::error('neta', $aviso);
        }
    }

    /** @param  array<string, mixed>  $f  de todas() */
    public static function noAlcanza(array $f): ?string
    {
        return bccomp($f['neta'], '0', 2) < 0 ? 'Los descuentos ('.number_format((float) $f['descuentos'], 2).') pasan de lo que se cobra en esta valorización ('.number_format((float) $f['bruta'], 2).'). Baja alguno y descuenta el resto en la siguiente.' : null;
    }

    /** Lo que se guarda al cerrar. @return array<string, string> */
    public static function porCerrar(array $f): array
    {
        return ['amortizacion_directo' => $f['directo'], 'amortizacion_materiales' => $f['materiales'], 'retencion_porcentaje' => $f['retencion_porcentaje']];
    }

    private static function monto(mixed $n, string $campo, bool $negativo = false): string
    {
        $n = is_scalar($n) ? trim((string) $n) : '';
        if (! preg_match($negativo ? '/^-?\d{1,12}(\.\d{1,2})?$/D' : '/^\d{1,12}(\.\d{1,2})?$/D', $n)) {
            self::error($campo, 'Escribe un número con 2 decimales como máximo. Si no hay, escribe 0.');
        }

        return bcadd($n, '0', 2);
    }

    private static function menor(string $a, string $b): string
    {
        return bccomp($a, $b, 2) < 0 ? $a : $b;
    }

    private static function positivo(string $n): string
    {
        return bccomp($n, '0', 2) > 0 ? $n : self::CERO;
    }

    private static function error(string $campo, string $mensaje): never
    {
        throw ValidationException::withMessages([$campo => [$mensaje]]);
    }
}
