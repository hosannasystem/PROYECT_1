<?php

namespace App\Services;

use App\Models\Empresa;
use Illuminate\Support\Carbon;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Chart\Chart;
use PhpOffice\PhpSpreadsheet\Chart\DataSeries;
use PhpOffice\PhpSpreadsheet\Chart\DataSeriesValues;
use PhpOffice\PhpSpreadsheet\Chart\Legend;
use PhpOffice\PhpSpreadsheet\Chart\PlotArea;
use PhpOffice\PhpSpreadsheet\Chart\Title;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/** Lo común de los reportes de una obra entre dos fechas (gastos, valorizado…): cabecera, cuadros y gráficos del Excel. */
abstract class ReporteObraDocumento
{
    protected static function nombre(string $que, array $d): string
    {
        return "reporte-$que-".preg_replace('/[^A-Za-z0-9_-]+/', '-', $d['proyecto']['codigo'])."-{$d['desde']}-al-{$d['hasta']}";
    }

    /** @return array{nombre: string, contenido: string} */
    protected static function guardar(Spreadsheet $libro, string $nombre): array
    {
        $libro->setActiveSheetIndex(0);
        ob_start();
        try {
            (new Xlsx($libro))->setIncludeCharts(true)->save('php://output');
        } finally {
            $contenido = ob_get_clean();
        }
        $libro->disconnectWorksheets();

        return ['nombre' => "$nombre.xlsx", 'contenido' => $contenido];
    }

    /** 2 → B, 28 → AB. */
    protected static function col(int $n): string
    {
        return Coordinate::stringFromColumnIndex($n);
    }

    protected static function simbolo(array $d): string
    {
        return $d['moneda'] === 'USD' ? 'US$' : 'S/';
    }

    /** «2026-12» → DICIEMBRE 2026; «2026-12-05» → 05/12/2026. */
    protected static function cuando(string $k): string
    {
        return strlen($k) === 10 ? Carbon::parse($k)->format('d/m/Y') : mb_strtoupper(Carbon::parse("$k-01")->locale('es')->isoFormat('MMMM YYYY'));
    }

    /** Título, obra y fechas. Devuelve la fila de los títulos del cuadro. */
    protected static function cabecera(Worksheet $h, Empresa $empresa, array $d, string $titulo, string $ultima, array $anchos, string $valor = 'C'): int
    {
        $h->setShowGridlines(false);
        $h->getColumnDimension('A')->setWidth(1);
        foreach ($anchos as $i => $ancho) {
            $h->getColumnDimension(self::col($i + 2))->setWidth($ancho);
        }
        ReporteDiarioDocumento::logo($h, $empresa, 'B1', 105, 40);
        $h->mergeCells('B1:B2')->mergeCells("C1:{$ultima}2");
        self::texto($h, 'C1', $titulo)->getFont()->setBold(true)->setSize(12);
        $h->getStyle('C1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);
        self::fondo($h, "C1:{$ultima}2", 'FFFF99');
        self::bordes($h, "B1:{$ultima}2");
        $h->getRowDimension(1)->setRowHeight(20);
        $h->getRowDimension(2)->setRowHeight(20);
        foreach (['OBRA' => "{$d['proyecto']['codigo']} — {$d['proyecto']['nombre']}", 'DESDE' => $d['desde'], 'HASTA' => $d['hasta']] as $que => $x) {
            $f = ['OBRA' => 4, 'DESDE' => 5, 'HASTA' => 6][$que];
            self::texto($h, "B$f", "$que:")->getFont()->setBold(true);
            if ($que === 'OBRA') {
                self::texto($h, "$valor$f", $x);
            } else {
                $h->setCellValue("$valor$f", Date::PHPToExcel($x))->getStyle("$valor$f")->getNumberFormat()->setFormatCode('dd/mm/yyyy');
                $h->getStyle("$valor$f")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
            }
        }
        $h->getPageSetup()->setPaperSize(PageSetup::PAPERSIZE_A4)->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)->setFitToWidth(1)->setFitToHeight(0);
        ReporteDiarioDocumento::pie($h);

        return 8;
    }

    /** @param  array{0: string, 1: string}  $donde  @param  array<string, string>  $series  celda del nombre => valores */
    protected static function grafico(Worksheet $h, string $titulo, array $donde, string $categorias, array $series, int $n, ?array $colores = null, string $formato = '#,##0'): void
    {
        $colores ??= count($series) > 1 ? ['A5B4FC', '4F46E5'] : ['4F46E5'];
        $valores = [];
        foreach (array_values($series) as $i => $ref) {
            $valores[] = (new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_NUMBER, $ref, $formato, $n))->setFillColor($colores[$i]);
        }
        $serie = new DataSeries(DataSeries::TYPE_BARCHART, DataSeries::GROUPING_CLUSTERED, array_keys($valores),
            array_map(fn ($c) => new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, $c, null, 1), array_keys($series)),
            [new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, $categorias, null, $n)], $valores, DataSeries::DIRECTION_COL);
        $g = new Chart('g'.$h->getParent()->getIndex($h), new Title($titulo), count($series) > 1 ? new Legend(Legend::POSITION_BOTTOM, null, false) : null, new PlotArea(null, [$serie]));
        $g->setTopLeftPosition($donde[0]);
        $g->setBottomRightPosition($donde[1]);
        $h->addChart($g);
    }

    protected static function titulos(Worksheet $h, int $f, array $titulos): void
    {
        foreach (array_values($titulos) as $i => $t) {
            self::texto($h, self::col($i + 2).$f, $t);
        }
        $rango = "B$f:".self::col(count($titulos) + 1).$f;
        $s = $h->getStyle($rango);
        $s->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        self::fondo($h, $rango, '1F497D');
        self::bordes($h, $rango);
        $s->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setWrapText(true);
        $h->getRowDimension($f)->setRowHeight(28);
    }

    protected static function cuadro(Worksheet $h, string $todo, string $total, string $montos): void
    {
        self::bordes($h, $todo);
        $h->getStyle($total)->getFont()->setBold(true);
        self::fondo($h, $total, 'F2F2F2');
        $h->getStyle($montos)->getNumberFormat()->setFormatCode('#,##0.00');
    }

    /** Siempre como texto: lo que empieza con «=» no es una fórmula. */
    protected static function texto(Worksheet $h, string $celda, ?string $t)
    {
        return $h->setCellValueExplicit($celda, (string) $t, DataType::TYPE_STRING)->getStyle($celda);
    }

    protected static function fondo(Worksheet $h, string $rango, string $color): void
    {
        $h->getStyle($rango)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($color);
    }

    protected static function bordes(Worksheet $h, string $rango): void
    {
        $h->getStyle($rango)->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        $h->getStyle($rango)->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);
    }
}
