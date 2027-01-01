<?php

namespace App\Services;

use App\Models\Empresa;
use Illuminate\Support\Carbon;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\Response;

/** Las cuotas de los préstamos (DeudaPrestamistas::completo) en Excel y, lo que falta pagar, en PDF. No se guardan en el servidor. */
class DeudaPrestamistasDocumento
{
    /** Con más filas el PDF tarda demasiado: para eso está el Excel. */
    public const MAX_PDF = 500;

    public const MAX_EXCEL = 5000;

    public function __construct(private ConsultaEquiposDocumento $tablas) {}

    public function pdf(Empresa $empresa, array $d): Response
    {
        set_time_limit(120);
        $html = view('documentos.deuda-prestamistas', $d + ['empresa' => $empresa, 'logo' => ReporteListadoPdf::logoEnLinea($empresa), 'm' => fn ($n) => number_format((float) $n, 2), 'f' => fn (string $x) => Carbon::parse($x)->format('d/m/Y'),
            'cuando' => fn (string $x) => PagosPendientesDocumento::cuando($x, $d['hoy']), 'impreso' => now('America/Lima')->format('d/m/Y H:i')])->render();

        return response(ResumenMetradosDocumento::imprimir($html, true), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => "inline; filename=\"deuda-a-prestamistas-{$d['hoy']}.pdf\""]);
    }

    public function excel(Empresa $empresa, array $d): Response
    {
        $libro = new Spreadsheet;
        $t = fn (string $titulo, int $ancho, string $clase = 'texto') => ['titulo' => $titulo, 'ancho' => $ancho, 'clase' => $clase];
        $columnas = [$t('VENCE', 8, 'fecha'), $t($d['pagadas'] ? 'ESTADO' : 'SITUACIÓN', 11), $t('PRESTAMISTA', 24), $t('DNI O RUC', 9), $t('TIPO', 12), $t('PRÉSTAMO', 24), $t('DESCRIPCIÓN DE FIN', 20), $t('CUOTA', 8), $t('MONEDA', 5), $t('MONTO', 9, 'dinero'), $t('INTERÉS', 9, 'dinero'), $t($d['pagadas'] ? 'TOTAL DE LA CUOTA' : 'TOTAL A PAGAR', 9, 'dinero'),
            ...($d['pagadas'] ? [$t('FECHA DE PAGO', 8, 'fecha'), $t('CUENTA', 16), $t('N.º DE OPERACIÓN', 10), $t('MONEDA DE LA CUENTA', 7), $t('SALIÓ DE LA CUENTA', 9, 'dinero'), $t('REGISTRÓ', 16)] : [])];
        $filas = $d['data']->map(fn ($x) => [$x['vencimiento'], $d['pagadas'] ? 'PAGADA' : PagosPendientesDocumento::cuando($x['vencimiento'], $d['hoy']), $x['prestamista'], $x['documento'], $x['quien'] === 'CAJA' ? 'CAJA' : 'OTROS PRESTAMISTAS', $x['descripcion'], $x['fin'], "{$x['numero']} DE {$x['cuotas']}", $x['moneda'], $x['monto'], $x['interes'], $x['total'],
            ...($d['pagadas'] ? [$x['pago']['fecha'], $x['pago']['cuenta'], $x['pago']['operacion'], $x['pago']['moneda'], $x['pago']['monto'], $x['pago']['por']] : [])])->all();
        $pie = $d['totales']->map(fn ($x) => ['TOTAL', null, null, null, null, null, null, null, $x['moneda'], $x['monto'], $x['interes'], $x['total']])->all();

        $h = $libro->getActiveSheet()->setTitle($d['pagadas'] ? 'PAGADAS' : 'POR PAGAR');
        foreach (array_values(array_filter([$d['pagadas'] ? 'CUOTAS PAGADAS A PRESTAMISTAS' : 'DEUDA A PRESTAMISTAS', "{$empresa->razon_social} · RUC {$empresa->ruc}", 'AL '.Carbon::parse($d['hoy'])->format('d/m/Y'), $d['filtros']])) as $i => $texto) {
            $h->setCellValueExplicit('A'.($f = $i + 1), $texto, DataType::TYPE_STRING);
            $h->getStyle("A$f")->getFont()->setBold(true)->setSize($i ? 11 : 14);
        }
        $this->tablas->tabla($h, $f + 2, $columnas, $filas, $pie);
        $h->getPageSetup()->setOrientation('landscape')->setFitToWidth(1)->setFitToHeight(0);

        return response()->streamDownload(fn () => (new Xlsx($libro))->save('php://output'), 'deuda-a-prestamistas.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }
}
