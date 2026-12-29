<?php

namespace App\Services;

use App\Models\Cronograma;
use App\Models\Presupuesto;
use App\Models\Proyecto;
use Illuminate\Validation\ValidationException;

/**
 * El cronograma modificado en pantalla: cada partida del presupuesto con sus
 * montos por periodo. Pasa las mismas revisiones que el Excel (CronogramaExcel)
 * y devuelve lo mismo. No guarda nada.
 */
class CronogramaPantalla
{
    /**
     * @param  list<mixed>  $escrito  [{ id: partida, montos: { nº de periodo - 1: «1030.42» } }]
     * @param  list<array{desde: string, hasta: string}>  $periodos
     * @param  Cronograma  $actual  el que se modifica
     */
    public static function revisar(array $escrito, array $periodos, Proyecto $proyecto, Presupuesto $presupuesto, Cronograma $actual): array
    {
        $partidas = $presupuesto->partidas()->where('es_titulo', false)->get();
        $montos = self::montos($escrito, count($periodos), $partidas->pluck('id')->flip()->all());
        $filas = [];
        foreach ($partidas as $p) {
            // Las que no valorizan pueden no estar programadas.
            if (empty($montos[$p->id]) && (! $p->valoriza || bccomp($p->parcial, '0', 2) <= 0)) {
                continue;
            }
            $filas[] = ['fila' => count($filas) + 1, 'item' => $p->item, 'descripcion' => $p->descripcion, 'unidad' => $p->unidad, 'metrado' => (string) $p->metrado, 'parcial' => (string) $p->parcial,
                'montos' => array_map('floatval', $montos[$p->id] ?? []), 'errores' => [], 'avisos' => []];
        }
        $r = CronogramaExcel::unir($filas, $periodos, $proyecto, $presupuesto);

        // Si una partida conserva sus montos, conserva también sus metrados: no se vuelven a redondear.
        $antes = $actual->programado();
        $porId = $partidas->keyBy('id');
        foreach ($r['filas'] as &$f) {
            $id = $f['partida_id'];
            $suyo = $antes->get($id)?->sortKeys()->values();
            if (! $suyo || $f['programado'] === [] || $suyo->count() !== count($f['programado'])) {
                continue;
            }
            $iguales = $suyo->every(fn ($x, $n) => bccomp($x['monto'], array_values($f['programado'])[$n]['monto'], 2) === 0);
            $suma = $suyo->reduce(fn ($s, $x) => bcadd($s, $x['metrado'], 4), '0');
            if ($iguales && bccomp($suma, (string) $porId[$id]->metrado, 4) === 0) {
                $f['programado'] = array_combine(array_keys($f['programado']), $suyo->all());
            }
        }
        unset($f);

        return $r;
    }

    /** @return array<int, array<int, string>> id de la partida => [periodo => monto], sin los ceros y en orden */
    private static function montos(array $escrito, int $periodos, array $partidas): array
    {
        $no = fn (string $m) => throw ValidationException::withMessages(['filas' => [$m]]);
        $r = [];
        foreach ($escrito as $f) {
            $id = is_array($f) ? ($f['id'] ?? null) : null;
            if (! is_int($id) || ! is_array($f['montos'] ?? null)) {
                $no('Los montos no llegaron completos. Vuelve a cargar la página.');
            }
            if (! isset($partidas[$id]) || isset($r[$id])) {
                $no('El presupuesto cambió mientras modificabas el cronograma. Vuelve a cargar la página.');
            }
            $r[$id] = [];
            foreach ($f['montos'] as $i => $monto) {
                if (! is_int($i) || $i < 0 || $i >= $periodos) {
                    $no('Hay montos en un periodo que no existe. Vuelve a cargar la página.');
                }
                if (! (is_string($monto) || is_int($monto)) || ! preg_match('/^\d{1,12}(\.\d{1,2})?$/D', (string) $monto)) {
                    $no('Hay un monto que no es válido: usa números de hasta 2 decimales, sin signo.');
                }
                if (bccomp((string) $monto, '0', 2) > 0) {
                    $r[$id][$i] = (string) $monto;
                }
            }
            ksort($r[$id]);
        }

        return $r;
    }
}
