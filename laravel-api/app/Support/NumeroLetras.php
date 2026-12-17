<?php

namespace App\Support;

/**
 * Monto en letras para las órdenes: «SON: CUATRO CON 00/100 SOLES».
 */
class NumeroLetras
{
    private const UNIDADES = ['', 'UNO', 'DOS', 'TRES', 'CUATRO', 'CINCO', 'SEIS', 'SIETE', 'OCHO', 'NUEVE',
        'DIEZ', 'ONCE', 'DOCE', 'TRECE', 'CATORCE', 'QUINCE', 'DIECISÉIS', 'DIECISIETE', 'DIECIOCHO', 'DIECINUEVE',
        'VEINTE', 'VEINTIUNO', 'VEINTIDÓS', 'VEINTITRÉS', 'VEINTICUATRO', 'VEINTICINCO', 'VEINTISÉIS', 'VEINTISIETE', 'VEINTIOCHO', 'VEINTINUEVE'];

    private const DECENAS = ['', '', '', 'TREINTA', 'CUARENTA', 'CINCUENTA', 'SESENTA', 'SETENTA', 'OCHENTA', 'NOVENTA'];

    private const CENTENAS = ['', 'CIENTO', 'DOSCIENTOS', 'TRESCIENTOS', 'CUATROCIENTOS', 'QUINIENTOS', 'SEISCIENTOS',
        'SETECIENTOS', 'OCHOCIENTOS', 'NOVECIENTOS'];

    /** Nombre de la moneda en plural, por su código. */
    public const MONEDAS = ['PEN' => 'SOLES', 'USD' => 'DÓLARES AMERICANOS', 'EUR' => 'EUROS'];

    /** «SON: CUATRO CON 00/100 SOLES». */
    public static function monto(float $monto, string $codigoMoneda, ?string $nombreMoneda = null): string
    {
        $centavos = (int) round($monto * 100);
        $entero = intdiv($centavos, 100);
        $resto = $centavos % 100;
        $moneda = self::MONEDAS[$codigoMoneda] ?? mb_strtoupper($nombreMoneda ?? $codigoMoneda);

        return 'SON: '.self::entero($entero).' CON '.str_pad((string) $resto, 2, '0', STR_PAD_LEFT).'/100 '.$moneda;
    }

    /** Número entero en letras (0 a 999 999 999 999). */
    public static function entero(int $n): string
    {
        if ($n === 0) {
            return 'CERO';
        }
        $partes = [];
        $milesMillon = intdiv($n, 1000000000);
        $millones = intdiv($n % 1000000000, 1000000);
        $miles = intdiv($n % 1000000, 1000);
        $resto = $n % 1000;
        $millonesTotal = $milesMillon * 1000 + $millones;
        if ($millonesTotal > 0) {
            $partes[] = $millonesTotal === 1 ? 'UN MILLÓN' : self::hastaMillon($millonesTotal, true).' MILLONES';
        }
        if ($miles > 0) {
            $partes[] = $miles === 1 ? 'MIL' : self::centenas($miles, true).' MIL';
        }
        if ($resto > 0) {
            $partes[] = self::centenas($resto, false);
        }

        return implode(' ', $partes);
    }

    private static function hastaMillon(int $n, bool $apocope): string
    {
        $miles = intdiv($n, 1000);
        $resto = $n % 1000;
        $partes = [];
        if ($miles > 0) {
            $partes[] = $miles === 1 ? 'MIL' : self::centenas($miles, true).' MIL';
        }
        if ($resto > 0) {
            $partes[] = self::centenas($resto, $apocope);
        }

        return implode(' ', $partes);
    }

    /** 1 a 999. Con apócope: «UN», «VEINTIÚN», «TREINTA Y UN» (antes de MIL / MILLONES). */
    private static function centenas(int $n, bool $apocope): string
    {
        if ($n === 100) {
            return 'CIEN';
        }
        $c = intdiv($n, 100);
        $d = $n % 100;
        $partes = [];
        if ($c > 0) {
            $partes[] = self::CENTENAS[$c];
        }
        if ($d > 0) {
            if ($d < 30) {
                $t = self::UNIDADES[$d];
                if ($apocope) {
                    $t = $d === 1 ? 'UN' : ($d === 21 ? 'VEINTIÚN' : $t);
                }
            } else {
                $u = $d % 10;
                $t = self::DECENAS[intdiv($d, 10)].($u ? ' Y '.($apocope && $u === 1 ? 'UN' : self::UNIDADES[$u]) : '');
            }
            $partes[] = $t;
        }

        return implode(' ', $partes);
    }
}
