<?php

namespace App\Services;

use App\Models\Empresa;
use Illuminate\Support\Carbon;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\Response;

/** Lo que Tesorería tiene por pagar (PagosTesoreria::porPagar) en Excel y en PDF. No se guardan en el servidor. */
class PagosPendientesDocumento
{
    /** Con más filas el PDF tarda demasiado: para eso está el Excel. */
    public const MAX_PDF = 500;

    public function __construct(private ConsultaEquiposDocumento $tablas) {}

    public function pdf(Empresa $empresa, array $d): Response
    {
        set_time_limit(120);
        $html = view('documentos.pagos-pendientes', $d + ['empresa' => $empresa, 'logo' => ReporteListadoPdf::logoEnLinea($empresa),
            'm' => fn ($n) => number_format((float) $n, 2), 'f' => fn (string $x) => Carbon::parse($x)->format('d/m/Y'), 'cuando' => fn (string $x) => self::cuando($x, $d['hoy']), 'impreso' => now('America/Lima')->format('d/m/Y H:i')])->render();

        return response(ResumenMetradosDocumento::imprimir($html, true), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => "inline; filename=\"pagos-por-pagar-{$d['hoy']}.pdf\""]);
    }

    public function excel(Empresa $empresa, array $d): Response
    {
        $libro = new Spreadsheet;
        $t = fn (string $titulo, int $ancho) => ['titulo' => $titulo, 'ancho' => $ancho, 'clase' => 'texto'];
        $fecha = fn (string $titulo) => ['titulo' => $titulo, 'ancho' => 7, 'clase' => 'fecha'];
        $sumas = array_map(fn ($titulo) => ['titulo' => $titulo, 'ancho' => 9, 'clase' => 'dinero'], ['MONTO DE COMPROBANTE', 'POR PAGAR AL PROVEEDOR', 'DETRACCIÓN POR PAGAR', 'SALDO A PAGAR']);
        $suma = fn (array $x) => [$x['monto'], $x['por_pagar'], $x['detraccion'], $x['saldo']];
        // Una fila TOTAL por moneda; $antes = columnas vacías entre «TOTAL» y la moneda.
        $total = fn (int $antes, bool $cuenta) => $d['totales']->map(fn ($x) => ['TOTAL', ...array_fill(0, $antes, null), $x['moneda'], ...($cuenta ? [$x['comprobantes']] : []), ...$suma($x)])->all();

        $hojas = [
            'POR PAGAR' => [[$t('N.º DE PROGRAMACIÓN', 8), $fecha('FECHA DE PAGO'), $t('SITUACIÓN', 10), $t('PROVEEDOR', 22), $t('RUC', 7), $t('TIPO DE COMPROBANTE', 9), $t('COMPROBANTE', 8), $t('ORDEN', 9), $t('PROYECTO', 8), $t('GLOSA', 24), $fecha('VENCE'), $t('MONEDA', 5), ...$sumas],
                $d['data']->map(fn ($x) => [$x['programacion']['numero'], $x['fecha_pago'], self::cuando($x['fecha_pago'], $d['hoy']), $x['proveedor'], $x['ruc'], $x['tipo'], "{$x['serie']}-{$x['numero']}", "{$x['orden']['tipo']} {$x['orden']['numero']}", $x['proyecto'] ?? 'CORPORATIVO', $x['glosa_completa'], $x['vencimiento'], $x['moneda'],
                    $x['monto'], $x['por_pagar'], $x['detraccion_por_pagar'], round($x['por_pagar'] + $x['detraccion_por_pagar'], 2)])->all(), $total(10, false)],
            'POR PROVEEDOR' => [[$t('PROVEEDOR', 26), $t('RUC', 8), $t('MONEDA', 5), ['titulo' => 'COMPROBANTES', 'ancho' => 9, 'clase' => 'numero'], ...$sumas],
                $d['proveedores']->map(fn ($x) => [$x['proveedor'], $x['ruc'], $x['moneda'], $x['comprobantes'], ...$suma($x)])->all(), $total(1, true)],
        ];
        foreach ($hojas as $nombre => [$columnas, $filas, $pie]) {
            $h = ($nombre === 'POR PAGAR' ? $libro->getActiveSheet() : $libro->createSheet())->setTitle($nombre);
            foreach (array_values(array_filter([$nombre === 'POR PAGAR' ? 'PAGOS POR PAGAR A PROVEEDORES' : 'POR PAGAR A CADA PROVEEDOR', "{$empresa->razon_social} · RUC {$empresa->ruc}", 'AL '.Carbon::parse($d['hoy'])->format('d/m/Y'), $d['filtros']])) as $i => $texto) {
                $h->setCellValueExplicit('A'.($f = $i + 1), $texto, DataType::TYPE_STRING);
                $h->getStyle("A$f")->getFont()->setBold(true)->setSize($i ? 11 : 14);
            }
            $this->tablas->tabla($h, $f + 2, $columnas, $filas, $pie);
            $h->getPageSetup()->setOrientation('landscape')->setFitToWidth(1)->setFitToHeight(0);
        }

        return response()->streamDownload(fn () => (new Xlsx($libro))->save('php://output'), "pagos-por-pagar-{$d['hoy']}.xlsx", ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    /** «ATRASADO 3 DÍAS», «PARA HOY» o «EN 5 DÍAS», como en la pantalla. */
    private static function cuando(string $fecha, string $hoy): string
    {
        $dias = (int) Carbon::parse($hoy)->diffInDays(Carbon::parse($fecha));
        $texto = abs($dias).(abs($dias) === 1 ? ' DÍA' : ' DÍAS');

        return $dias === 0 ? 'PARA HOY' : ($dias < 0 ? "ATRASADO $texto" : "EN $texto");
    }
}
