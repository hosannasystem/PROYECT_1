<?php

namespace App\Services;

use App\Models\Empresa;
use App\Models\Proyecto;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\Response;

/** PDF y Excel del «Resumen de horómetro» (ResumenHorometro::ver), como la hoja modelo. No se guardan en el servidor. */
class ResumenHorometroDocumento
{
    private const AZUL = '002060';

    /** Columna (dentro del turno, desde 0) => color, como en la hoja modelo. */
    private const COLORES = [2 => 'BDD7EE', 5 => 'FFE699', 8 => 'C6E0B4'];

    public function pdf(Proyecto $p, array $r): Response
    {
        set_time_limit(120);
        $empresa = Empresa::findOrFail($p->empresa_id);
        $pdf = Pdf::loadView('documentos.resumen-horometro', [
            'empresa' => $empresa, 'logo' => ReporteListadoPdf::logoEnLinea($empresa), 'proyecto' => $p, 'r' => $r,
            'fecha' => now('America/Lima')->format('d/m/Y H:i'), 'f' => fn (string $d) => date('d/m/Y', strtotime($d)),
        ])->setPaper('a4', 'landscape')->setOption('isFontSubsettingEnabled', true);
        $dompdf = $pdf->getDomPDF();
        $dompdf->render();
        $canvas = $dompdf->getCanvas();
        $canvas->page_text($canvas->get_width() - 100, $canvas->get_height() - 24, 'Página {PAGE_NUM} de {PAGE_COUNT}', $dompdf->getFontMetrics()->getFont('DejaVu Sans'), 6.5, [0.4, 0.4, 0.4]);

        return response($dompdf->output(), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="'.self::nombre($r).'.pdf"', 'Cache-Control' => 'no-store, private, max-age=0']);
    }

    public function excel(Proyecto $p, array $r): Response
    {
        $empresa = Empresa::findOrFail($p->empresa_id);
        $libro = new Spreadsheet;
        self::hoja($libro->getActiveSheet()->setTitle('Resumen de horómetro'), $empresa, $p, $r);

        return response()->streamDownload(fn () => (new Xlsx($libro))->save('php://output'), self::nombre($r).'.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    /** Escribe el resumen en esa hoja (también es el sustento de la valorización a proveedores). */
    public static function hoja(Worksheet $h, Empresa $empresa, Proyecto $p, array $r): void
    {
        $texto = fn (string $celda, mixed $v) => $h->setCellValueExplicit($celda, (string) $v, DataType::TYPE_STRING);
        $azul = function (string $rango) use ($h) {
            $e = $h->getStyle($rango);
            $e->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB(self::AZUL);
            $e->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        };
        $texto('A1', $r['titulo']);
        $h->mergeCells('A1:K1');
        $h->getStyle('A1')->getFont()->setSize(14);
        $h->getStyle('A1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $azul('A1:K1');
        $datos = [
            ['EMPRESA', "{$empresa->razon_social} · RUC {$empresa->ruc}", 'PROYECTO', "{$p->codigo} — {$p->nombre}"],
            ['TIPO', $r['tipo'], 'PROVEEDOR', implode(' · ', array_filter([$r['proveedor'], $r['proveedor_ruc'] ? "RUC {$r['proveedor_ruc']}" : null]))],
            ['EQUIPO', $r['equipo'], 'CÓDIGO', $r['codigo']],
            ['DESDE', date('d/m/Y', strtotime($r['desde'])), 'HASTA', date('d/m/Y', strtotime($r['hasta']))],
        ];
        foreach ($datos as $i => $d) {
            $f = $i + 2;
            foreach (['A', 'B', 'G', 'H'] as $k => $c) {
                $texto("$c$f", $d[$k]);
            }
            $h->mergeCells("B$f:F$f")->mergeCells("H$f:K$f");
            $azul("A$f");
            $azul("G$f");
        }
        if ($r['aviso']) {
            $texto('A6', $r['aviso']);
            $h->getStyle('A6')->getFont()->setBold(true)->getColor()->setRGB('C00000');
        }

        // Día en la columna A y noche en la L: el día y diez columnas cada uno.
        $c = fn (int $inicio, int $i) => Coordinate::stringFromColumnIndex($inicio + $i);
        $f = $primera = 10;
        foreach ($r['dias'] as $d) {
            foreach ($d['filas'] as $n => $fila) {
                foreach ([1 => 'dia', 12 => 'noche'] as $ini => $turno) {
                    if ($n === 0) {
                        ctype_digit($d['dia']) ? $h->setCellValue($c($ini, 0).$f, (int) $d['dia']) : $texto($c($ini, 0).$f, $d['dia']);
                    }
                    foreach ($fila[$turno] ?? [] as $k => $v) {
                        if ($v !== null && $v !== '') {
                            $k === 9 ? $texto($c($ini, $k + 1).$f, $v) : $h->setCellValue($c($ini, $k + 1).$f, $v);
                        }
                    }
                }
                $f++;
            }
        }
        $ultima = $f - 1;
        foreach ([1 => 'DÍA', 12 => 'NOCHE'] as $ini => $turno) {
            $x = fn (int $i) => $c($ini, $i);
            $texto($x(0).'7', 'TURNO');
            $texto($x(1).'7', $turno);
            $h->mergeCells("{$x(1)}7:{$x(10)}7");
            $texto($x(0).'8', 'DÍA');
            $h->mergeCells("{$x(0)}8:{$x(0)}9");
            foreach ([1 => 'HORÓMETRO', 4 => 'HORAS PRODUCTIVAS', 7 => 'TIEMPO NO PRODUCTIVO'] as $i => $t) {
                $texto($x($i).'8', $t);
                $h->mergeCells("{$x($i)}8:{$x($i + 2)}8");
                foreach (['INICIAL', 'FINAL', $i === 1 ? 'TOTAL HORÓMETRO' : 'TOTAL'] as $k => $s) {
                    $texto($x($i + $k).'9', $s);
                }
            }
            $texto($x(10).'8', 'OBSERVACIONES');
            $h->mergeCells("{$x(10)}8:{$x(10)}9");
            $azul("{$x(0)}7:{$x(10)}9");
            $texto($x(0).$f, 'TOTAL');
            foreach (array_keys(self::COLORES) as $i) {
                $h->setCellValue($x($i + 1).$f, "=SUM({$x($i + 1)}$primera:{$x($i + 1)}$ultima)");
            }
            foreach (self::COLORES as $i => $color) {
                $h->getStyle("{$x($i + 1)}$primera:{$x($i + 1)}$f")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($color);
            }
            for ($i = 0; $i <= 10; $i++) {
                $h->getColumnDimension($x($i))->setWidth($i === 10 ? 34 : 12);
            }
            $h->getStyle("{$x(1)}$primera:{$x(9)}$f")->getNumberFormat()->setFormatCode('#,##0.00');
            $h->getStyle("{$x(0)}$primera:{$x(0)}$f")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        }
        $h->getStyle("A7:V$f")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        $h->getStyle("A7:V$f")->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_CENTER);
        $h->getStyle('A7:V9')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $h->getStyle("A$f:V$f")->getFont()->setBold(true);

        // Los dos turnos juntos.
        $g = $f + 2;
        $texto("A$g", 'TOTAL DE LOS DOS TURNOS');
        $h->mergeCells("A$g:D$g");
        $azul("A$g:D$g");
        foreach ([['HORÓMETRO', 'D', 'O', 'BDD7EE'], ['HORAS PRODUCTIVAS', 'G', 'R', 'FFE699'], ['TIEMPO NO PRODUCTIVO', 'J', 'U', 'C6E0B4']] as [$t, $dia, $noche, $color]) {
            $g++;
            $texto("A$g", $t);
            $h->mergeCells("A$g:C$g");
            $h->setCellValue("D$g", "=$dia$f+$noche$f");
            $h->getStyle("D$g")->getNumberFormat()->setFormatCode('#,##0.00');
            $h->getStyle("D$g")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($color);
            $h->getStyle("A$g:D$g")->getFont()->setBold(true);
        }
        $h->getStyle('A'.($f + 2).":D$g")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        $h->freezePane('A10');
        $h->getPageSetup()->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)->setPaperSize(PageSetup::PAPERSIZE_A4)->setFitToWidth(1)->setFitToHeight(0);
    }

    private static function nombre(array $r): string
    {
        return Str::slug("resumen-horometro-{$r['codigo']}-{$r['desde']}-{$r['hasta']}");
    }
}
