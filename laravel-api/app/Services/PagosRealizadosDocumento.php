<?php

namespace App\Services;

use App\Models\Empresa;
use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\Response;

/** Los comprobantes ya pagados (PagosTesoreria::pagadosCompleto) en Excel, uno por fila con su pago y su detracción. No se guarda en el servidor. */
class PagosRealizadosDocumento
{
    /** Más comprobantes no caben en la memoria del servidor: se pide por fechas. */
    public const MAX = 3000;

    public function __construct(private ConsultaEquiposDocumento $tablas) {}

    public function excel(Empresa $empresa, array $d): Response
    {
        set_time_limit(180);
        $libro = new Spreadsheet;
        $c = fn (string $clase) => fn (string $titulo, int $ancho = 8) => ['titulo' => $titulo, 'ancho' => $ancho, 'clase' => $clase];
        [$t, $fecha, $s, $n] = [$c('texto'), $c('fecha'), $c('dinero'), $c('numero')];
        $total = fn (int $antes, bool $cuenta, callable $sumas) => $d['totales']->map(fn ($x) => ['TOTAL', ...array_fill(0, $antes, null), $x['moneda'], ...($cuenta ? [$x['comprobantes']] : []), ...$sumas($x)])->all();
        $proveedores = $d['data']->groupBy(fn ($x) => $x['moneda'].'|'.$x['ruc'])->map(function (Collection $x) {
            [$pago, $detraccion] = [round($x->sum('pagos.proveedor.monto'), 2), round($x->sum('pagos.detraccion.monto'), 2)];

            return ['moneda' => $x[0]['moneda'], 'proveedor' => $x[0]['proveedor'], 'ruc' => $x[0]['ruc'], 'n' => $x->count(), 'monto' => round($x->sum('monto'), 2), 'pago' => $pago, 'detraccion' => $detraccion, 'total' => round($pago + $detraccion, 2)];
        })->sortBy([['moneda', 'asc'], ['total', 'desc']])->values();
        // Monto, fecha, a qué cuenta, de cuál salió y su número.
        $pago = fn (?array $p) => $p === null ? [null, null, null, null, null] : [$p['monto'], $p['fecha'], trim("{$p['banco']} {$p['cuenta']}"), $p['sale_de'], $p['operacion']];

        $hojas = [
            'PAGADOS' => [[$t('N.º DE PROGRAMACIÓN'), $t('PROVEEDOR', 22), $t('RUC', 7), $t('TIPO DE COMPROBANTE', 9), $t('COMPROBANTE'), $t('ORDEN', 9), $t('PROYECTO'), $t('GLOSA', 24), $fecha('VENCE', 7), $t('MONEDA', 5), $s('MONTO DE COMPROBANTE', 9),
                $s('PAGADO AL PROVEEDOR', 9), $fecha('FECHA DE PAGO', 7), $t('PAGADO EN', 16), $t('SALIÓ DE', 10), $t('N.º DE OPERACIÓN', 9),
                $s('DETRACCIÓN PAGADA', 9), $fecha('FECHA DE DETRACCIÓN', 8), $t('DETRACCIÓN PAGADA EN', 16), $t('DETRACCIÓN SALIÓ DE', 10), $t('N.º DE CONSTANCIA', 9), $s('TOTAL PAGADO', 9)],
                $d['data']->map(fn ($x) => [$x['programacion']['numero'], $x['proveedor'], $x['ruc'], $x['tipo'], "{$x['serie']}-{$x['numero']}", "{$x['orden']['tipo']} {$x['orden']['numero']}", $x['proyecto'] ?? 'CORPORATIVO', $x['glosa_completa'], $x['vencimiento'], $x['moneda'], $x['monto'],
                    ...$pago($x['pagos']['proveedor']), ...$pago($x['pagos']['detraccion']), round(($x['pagos']['proveedor']['monto'] ?? 0) + ($x['pagos']['detraccion']['monto'] ?? 0), 2)])->all(),
                $total(8, false, fn ($x) => [$x['monto'], $x['pago'], null, null, null, null, $x['detraccion'], null, null, null, null, $x['total']])],
            'POR PROVEEDOR' => [[$t('PROVEEDOR', 26), $t('RUC'), $t('MONEDA', 5), $n('COMPROBANTES', 9), $s('MONTO DE COMPROBANTE', 9), $s('PAGADO AL PROVEEDOR', 9), $s('DETRACCIÓN PAGADA', 9), $s('TOTAL PAGADO', 9)],
                $proveedores->map(fn ($x) => [$x['proveedor'], $x['ruc'], $x['moneda'], $x['n'], $x['monto'], $x['pago'], $x['detraccion'], $x['total']])->all(), $total(1, true, fn ($x) => [$x['monto'], $x['pago'], $x['detraccion'], $x['total']])],
        ];
        foreach ($hojas as $nombre => [$columnas, $filas, $pie]) {
            $h = ($nombre === 'PAGADOS' ? $libro->getActiveSheet() : $libro->createSheet())->setTitle($nombre);
            foreach ([$nombre === 'PAGADOS' ? 'COMPROBANTES PAGADOS A PROVEEDORES' : 'PAGADO A CADA PROVEEDOR', "{$empresa->razon_social} · RUC {$empresa->ruc}", $d['filtros']] as $i => $texto) {
                $h->setCellValueExplicit('A'.($f = $i + 1), $texto, DataType::TYPE_STRING);
                $h->getStyle("A$f")->getFont()->setBold(true)->setSize($i ? 11 : 14);
            }
            $this->tablas->tabla($h, $f + 2, $columnas, $filas, $pie);
            $h->getPageSetup()->setOrientation('landscape')->setFitToWidth(1)->setFitToHeight(0);
        }

        return response()->streamDownload(fn () => (new Xlsx($libro))->save('php://output'), "pagados-{$d['hoy']}.xlsx", ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }
}
