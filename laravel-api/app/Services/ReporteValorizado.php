<?php

namespace App\Services;

use App\Models\Presupuesto;
use App\Models\Proyecto;
use App\Models\Valorizacion;
use Illuminate\Support\Collection;

/**
 * Reporte de lo valorizado de una obra entre dos fechas, sin IGV y con las
 * mismas cuentas de «Valorización».
 * - Una valorización entra entera, en la fecha en que cierra su periodo.
 * - Contra ella va lo gastado en sus mismas fechas (ReporteGastos); lo gastado
 *   antes de la primera entra en ella. Lo de después de la última espera a la
 *   que sigue y se dice aparte.
 * - «Neto» es lo valorizado más los reajustes y menos los deductivos: los
 *   adelantos y la retención no cambian lo que se gana, solo cuándo se cobra.
 */
class ReporteValorizado
{
    private const CERO = '0.00';

    private const PAGO = ['valorizacion', 'reajustes', 'directo', 'materiales', 'deductivos', 'neta', 'igv', 'total', 'retencion', 'cancelar'];

    /** @return ?array<string, mixed>  null si la obra no tiene presupuesto */
    public static function de(Proyecto $proyecto, ?string $desde = null, ?string $hasta = null): ?array
    {
        $presupuesto = Presupuesto::where('proyecto_id', $proyecto->id)->first();
        if (! $presupuesto) {
            return null;
        }
        $todas = Valorizacion::where('proyecto_id', $proyecto->id)->orderBy('numero')->get();
        $hoy = now('America/Lima')->toDateString();
        $hasta ??= max($desde ?? $hoy, $hoy, $todas->last()?->hasta->toDateString() ?? $hoy);
        $desde ??= min($hasta, $todas->first()?->desde->toDateString() ?? substr($hoy, 0, 8).'01');

        $van = $todas->filter(fn (Valorizacion $v) => $v->hasta->toDateString() <= $hasta)->values();
        $en = $van->filter(fn (Valorizacion $v) => $v->hasta->toDateString() >= $desde)->values();
        $control = ControlGasto::de($proyecto)->movimientos();
        $gasto = $control['movimientos']->where('gastado', true);
        $pagos = PagoValorizacion::todas($proyecto, $presupuesto, $van);
        $avance = collect(ProgramadoEjecutado::de($proyecto, $presupuesto, $van, $pagos))->keyBy('id');
        $filas = self::filas($van, $pagos, $avance, $gasto);
        $suyas = $filas->whereIn('id', $en->pluck('id'))->values();
        $contrato = $presupuesto->resumen()['subtotal'];
        $ultima = $filas->last();
        $acumulado = $ultima['acumulado'] ?? self::CERO;
        // Lo que todavía no entra en ninguna valorización.
        $corte = $van->last()?->hasta->toDateString() ?? '0000-00-00';
        $espera = fn (iterable $xs) => self::suma(collect($xs)->filter(fn ($x) => $x['fecha'] > $corte && $x['fecha'] <= $hasta), 'monto');

        return [
            'proyecto' => $proyecto->only(['id', 'codigo', 'nombre']), 'moneda' => $presupuesto->moneda, 'desde' => $desde, 'hasta' => $hasta,
            'total' => ['contrato' => $contrato, 'periodo' => self::suma($suyas, 'valorizado'), 'acumulado' => $acumulado, 'saldo' => bcsub($contrato, $acumulado, 2),
                'avance' => bccomp($contrato, '0', 2) > 0 ? round((float) $acumulado * 100 / (float) $contrato, 2) : null,
                'neto' => $ultima['neto_acumulado'] ?? self::CERO, 'gastado' => $ultima['gastado_acumulado'] ?? self::CERO, 'resultado' => $ultima['resultado_acumulado'] ?? self::CERO],
            'valorizaciones' => $suyas,
            'pago' => array_map(fn ($c) => self::suma($suyas->pluck('pago'), $c), array_combine(self::PAGO, self::PAGO)),
            'adelantos' => collect(PagoValorizacion::condiciones($proyecto, $pagos)['adelantos'])->filter(fn ($a) => bccomp($a['recibido'], '0', 2) > 0)->values(),
            'partidas' => self::partidas($proyecto, $presupuesto, $van, $en),
            'avisos' => ['hay' => $todas->count(), 'sin_cerrar' => $en->whereNull('cerrado_en')->pluck('numero')->values(), 'sin_cronograma' => $avance->isEmpty(), 'sin_gastos' => $presupuesto->gastos_total === null,
                'gasto_espera' => $espera($gasto), 'avance_espera' => $espera(AvanceReal::de($proyecto, $presupuesto->partidas()->get())['dias']), 'corte' => $van->isEmpty() ? null : $corte,
                'sin_cambio' => $control['sin_cambio']->filter(fn ($f) => $f <= $corte)->count(),
                'sin_planilla' => collect($control['resumen']['planillas']['faltan'] ?? [])->filter(fn ($q) => $q <= $corte)->values()],
        ];
    }

    /** Cada valorización con lo programado, lo que se cobra y lo gastado en sus fechas. */
    private static function filas(Collection $van, Collection $pagos, Collection $avance, Collection $gasto): Collection
    {
        [$acumulado, $neto, $gastado, $antes] = [self::CERO, self::CERO, self::CERO, ''];

        return $van->map(function (Valorizacion $v) use ($pagos, $avance, $gasto, &$acumulado, &$neto, &$gastado, &$antes) {
            $p = $pagos[$v->id];
            $a = $avance->get($v->id);
            $hasta = $v->hasta->toDateString();
            $suNeto = bcsub($p['bruta'], $p['deductivos'], 2);
            $suGasto = self::suma($gasto->filter(fn ($m) => $m['fecha'] > $antes && $m['fecha'] <= $hasta), 'monto');
            $antes = $hasta;
            [$acumulado, $neto, $gastado] = [bcadd($acumulado, $p['valorizacion'], 2), bcadd($neto, $suNeto, 2), bcadd($gastado, $suGasto, 2)];

            return ['id' => $v->id, 'numero' => $v->numero, 'desde' => $v->desde->toDateString(), 'hasta' => $hasta, 'estado' => $v->estado(),
                'valorizado' => $p['valorizacion'], 'acumulado' => $acumulado,
                'programado' => $a['programado'] ?? null, 'ejecutado' => $a['ejecutado'] ?? null, 'diferencia' => $a['diferencia'] ?? null,
                'neto' => $suNeto, 'gastado' => $suGasto, 'resultado' => bcsub($suNeto, $suGasto, 2),
                'neto_acumulado' => $neto, 'gastado_acumulado' => $gastado, 'resultado_acumulado' => bcsub($neto, $gastado, 2),
                'pago' => array_intersect_key($p, array_flip(self::PAGO))];
        });
    }

    /** Cada partida, a costo directo: lo valorizado en estas fechas, lo acumulado y lo que falta. Primero, la que más se valorizó. */
    private static function partidas(Proyecto $proyecto, Presupuesto $presupuesto, Collection $van, Collection $en): Collection
    {
        if ($van->isEmpty()) {
            return collect();
        }
        $antes = $en->isEmpty() ? $van : $van->where('numero', '<', $en->first()->numero)->values();
        $previo = $antes->isEmpty() ? collect() : collect(MontosValorizacion::de($proyecto, $presupuesto, $antes, $antes->last())['filas'])->where('es_titulo', false)->pluck('acumulado', 'id');

        return collect(MontosValorizacion::de($proyecto, $presupuesto, $van, $van->last())['filas'])->where('es_titulo', false)
            ->map(fn ($f) => ['id' => $f['id'], 'item' => $f['item'], 'descripcion' => $f['descripcion'], 'unidad' => $f['unidad'], 'presupuesto' => $f['presupuesto'],
                'periodo' => bcsub($f['acumulado'], $previo[$f['id']] ?? self::CERO, 2), 'acumulado' => $f['acumulado'], 'saldo' => $f['saldo'],
                'avance' => bccomp($f['presupuesto'], '0', 2) > 0 ? round((float) $f['acumulado'] * 100 / (float) $f['presupuesto'], 2) : null])
            ->sort(fn ($a, $b) => bccomp($b['periodo'], $a['periodo'], 2) ?: bccomp($b['acumulado'], $a['acumulado'], 2) ?: bccomp($b['saldo'], $a['saldo'], 2))->values();
    }

    private static function suma(iterable $filas, string $campo): string
    {
        return collect($filas)->reduce(fn ($s, $f) => bcadd($s, $f[$campo], 2), self::CERO);
    }
}
