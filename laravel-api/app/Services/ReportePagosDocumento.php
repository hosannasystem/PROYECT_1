<?php

namespace App\Services;

use App\Models\Empresa;
use Illuminate\Support\Carbon;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\Response;

/** El reporte de pagos (ReportePagos) en Excel y en PDF. No se guardan en el servidor. */
class ReportePagosDocumento
{
    /** Con más filas el PDF tarda demasiado y se acaba la memoria: para eso está el Excel. */
    public const MAX_PDF = 500;

    public function __construct(private ConsultaEquiposDocumento $tablas) {}

    public function pdf(Empresa $empresa, array $d, string $filtros): Response
    {
        set_time_limit(120);
        $html = view('documentos.reporte-pagos', $d + ['empresa' => $empresa, 'logo' => ReporteListadoPdf::logoEnLinea($empresa), 'filtros' => $filtros, 'subtitulo' => ReportePagos::subtitulo($d),
            'm' => fn ($n) => number_format((float) $n, 2), 'f' => fn (string $x) => Carbon::parse($x)->format('d/m/Y'), 'impreso' => now('America/Lima')->format('d/m/Y H:i')])->render();

        return response(ResumenMetradosDocumento::imprimir($html, true), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.self::nombre($d).'.pdf"']);
    }

    public function excel(Empresa $empresa, array $d, string $filtros): Response
    {
        $libro = new Spreadsheet;
        $t = fn (string $titulo, int $ancho) => ['titulo' => $titulo, 'ancho' => $ancho, 'clase' => 'texto'];
        $s = fn (string $titulo) => ['titulo' => $titulo, 'ancho' => 9, 'clase' => 'dinero'];
        $sumas = [$s('AL PROVEEDOR'), $s('DETRACCIÓN'), $s('TOTAL PAGADO')];
        $suma = fn (array $x) => [$x['al_proveedor'], $x['detraccion'], $x['total']];
        // Una fila TOTAL por moneda, al pie de cada hoja; $antes = columnas vacías entre «TOTAL» y la moneda.
        $total = fn (int $antes, bool $cuenta) => $d['totales']->map(fn ($x) => ['TOTAL', ...array_fill(0, $antes, null), $x['moneda'], ...($cuenta ? [$x['pagos']] : []), ...$suma($x)])->all();
        $n = ['titulo' => 'PAGOS', 'ancho' => 6, 'clase' => 'numero'];

        $hojas = [
            'PAGOS' => [[['titulo' => 'FECHA', 'ancho' => 6, 'clase' => 'fecha'], $t('PROVEEDOR', 22), $t('RUC', 7), $t('TIPO DE COMPROBANTE', 9), $t('COMPROBANTE', 8), $t('ORDEN', 9), $t('GLOSA', 24), $t('PROYECTO', 7), $t('PAGADO EN', 18), $t('N.º DE OPERACIÓN', 9), $t('SALE DE LA CUENTA', 14), $t('SALIÓ EN OTRA MONEDA', 9), $t('REGISTRÓ', 14), $t('MONEDA', 5), ...$sumas],
                $d['data']->map(fn ($x) => [$x['fecha'], $x['proveedor'], $x['ruc'], $x['tipo_comprobante'], $x['serie_numero'], $x['orden'], $x['glosa_completa'], $x['proyecto'], $x['destino'], $x['operacion'], $x['sale_de'], $x['salio'], $x['por'], $x['moneda'],
                    $x['tipo'] === 'proveedor' ? $x['monto'] : null, $x['tipo'] === 'proveedor' ? null : $x['monto'], $x['monto']])->all(), $total(12, false)],
            'POR PROVEEDOR' => [[$t('PROVEEDOR', 26), $t('RUC', 8), $t('MONEDA', 5), $n, ...$sumas], $d['proveedores']->map(fn ($x) => [$x['proveedor'], $x['ruc'], $x['moneda'], $x['pagos'], ...$suma($x)])->all(), $total(1, true)],
            'POR PROYECTO' => [[$t('PROYECTO', 8), $t('NOMBRE', 34), $t('MONEDA', 5), $n, ...$sumas], $d['proyectos']->map(fn ($x) => [$x['proyecto'], $x['proyecto_nombre'], $x['moneda'], $x['pagos'], ...$suma($x)])->all(), $total(1, true)],
        ];
        foreach ($hojas as $nombre => [$columnas, $filas, $pie]) {
            $h = ($nombre === 'PAGOS' ? $libro->getActiveSheet() : $libro->createSheet())->setTitle($nombre);
            foreach (array_values(array_filter([$nombre === 'PAGOS' ? 'REPORTE DE PAGOS' : "PAGOS $nombre", "{$empresa->razon_social} · RUC {$empresa->ruc}", ReportePagos::subtitulo($d), $filtros])) as $i => $texto) {
                $h->setCellValueExplicit('A'.($f = $i + 1), $texto, DataType::TYPE_STRING);
                $h->getStyle("A$f")->getFont()->setBold(true)->setSize($i ? 11 : 14);
            }
            $this->tablas->tabla($h, $f + 2, $columnas, $filas, $pie);
            $h->getPageSetup()->setOrientation('landscape')->setFitToWidth(1)->setFitToHeight(0);
        }

        return response()->streamDownload(fn () => (new Xlsx($libro))->save('php://output'), self::nombre($d).'.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    private static function nombre(array $d): string
    {
        return "reporte-pagos-{$d['desde']}-a-{$d['hasta']}";
    }
}
