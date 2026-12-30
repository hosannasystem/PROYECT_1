<?php

namespace App\Services;

use Illuminate\Support\Carbon;

/** Reparte un monto entre días sin perder ni un céntimo: lo redondeado se acumula. */
class RepartoPorDias
{
    /** Por igual entre todos los días. @return array<string, string> monto por fecha */
    public static function entre(string $monto, string $desde, string $hasta): array
    {
        $pesos = [];
        for ($d = Carbon::parse($desde), $fin = Carbon::parse($hasta); $d <= $fin; $d->addDay()) {
            $pesos[$d->toDateString()] = 1.0;
        }

        return self::segun($monto, $pesos);
    }

    /**
     * Según el peso de cada día.
     *
     * @param  array<string, float>  $pesos  por fecha
     * @return array<string, string>
     */
    public static function segun(string $monto, array $pesos): array
    {
        ksort($pesos);
        $total = array_sum($pesos);
        if ($total <= 0) {
            return [];
        }
        $centimos = (int) round((float) $monto * 100);
        [$van, $peso, $r] = [0, 0.0, []];
        foreach ($pesos as $fecha => $p) {
            $peso += $p;
            $hasta = (int) round($centimos * $peso / $total);
            $r[$fecha] = bcdiv((string) ($hasta - $van), '100', 2);
            $van = $hasta;
        }

        return $r;
    }

    /** @param  array<string, string>  $a  @param  array<string, string>  $b  @return array<string, string> */
    public static function sumar(array $a, array $b): array
    {
        foreach ($b as $fecha => $monto) {
            $a[$fecha] = bcadd($a[$fecha] ?? '0', $monto, 2);
        }

        return $a;
    }

    public static function total(array $dias): string
    {
        return array_reduce($dias, fn ($s, $x) => bcadd($s, $x, 2), '0.00');
    }
}
