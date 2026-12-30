<?php

namespace App\Services;

use App\Models\Empresa;
use App\Models\Proyecto;
use Illuminate\Support\Carbon;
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

/** El reporte de gastos (ReporteGastos) en Excel, con sus gráficos, y en PDF. */
class ReporteGastosDocumento
{
    /** Las partidas y proveedores que entran en el PDF; en el Excel van todos. */
    private const EN_PDF = 15;

    /** @return array{nombre: string, contenido: string} */
    public static function pdf(Proyecto $proyecto, array $d): array
    {
        return ['nombre' => self::nombre($d).'.pdf', 'contenido' => ResumenMetradosDocumento::imprimir(self::html($proyecto, $d), true)];
    }

    public static function html(Proyecto $proyecto, array $d): string
    {
        $empresa = Empresa::findOrFail($proyecto->empresa_id);

        return view('documentos.reporte-gastos', $d + [
            'empresa' => $empresa, 'logo' => ReporteListadoPdf::logoEnLinea($empresa), 'simbolo' => self::simbolo($d), 'tope' => self::EN_PDF, 'notas' => self::notas($d),
            'm' => fn ($n) => number_format((float) $n, 2), 'pct' => fn ($n) => $n === null ? '—' : number_format($n, 2).' %',
            'cuando' => fn (string $k) => self::cuando($k), 'f' => fn (string $x) => Carbon::parse($x)->format('d/m/Y'),
        ])->render();
    }

    /** @return array{nombre: string, contenido: string} */
    public static function excel(Proyecto $proyecto, array $d): array
    {
        $empresa = Empresa::findOrFail($proyecto->empresa_id);
        $libro = new Spreadsheet;
        $libro->getDefaultStyle()->getFont()->setName('Arial')->setSize(9);
        $s = self::simbolo($d);
        $cifras = ['PRESUPUESTO' => 'presupuesto', 'GASTADO EN ESTAS FECHAS' => 'periodo', 'GASTADO ACUMULADO' => 'acumulado', 'EN TRÁMITE' => 'tramite'];

        $h = $libro->getActiveSheet()->setTitle('RESUMEN');
        $f = self::cabecera($h, $empresa, $d, 'REPORTE DE GASTOS', 'H', [34, 18, 18, 18, 18, 18, 12]);
        $z = self::contraPresupuesto($h, $f, ["GRUPO ($s)" => 'texto'], $cifras, $d['grupos']);
        foreach (self::notas($d) as $i => $nota) {
            self::texto($h, 'B'.($z + 2 + $i), $nota)->getFont()->setItalic(true);
        }
        $a = $z + 3 + count(self::notas($d));
        if ($d['grupos']->isNotEmpty()) {
            self::grafico($h, 'Presupuesto contra gastado acumulado', ["B$a", 'H'.($a + 18)], "RESUMEN!\$B\$".($f + 1).":\$B\$".($z - 1), ["RESUMEN!\$C\$$f" => "RESUMEN!\$C\$".($f + 1).":\$C\$".($z - 1), "RESUMEN!\$E\$$f" => "RESUMEN!\$E\$".($f + 1).":\$E\$".($z - 1)], $d['grupos']->count());
        }

        $hoja = $d['por'] === 'dia' ? 'POR DÍA' : 'POR MES';
        $h = $libro->createSheet()->setTitle($hoja);
        $grupos = $d['grupos']->filter(fn ($g) => bccomp($g['periodo'], '0', 2) !== 0)->values();
        $ultima = chr(ord('C') + $grupos->count() + 1);
        $f = self::cabecera($h, $empresa, $d, "GASTO $hoja", $ultima, [16, ...array_fill(0, $grupos->count() + 2, 16)], 'C');
        self::titulos($h, $f, [$d['por'] === 'dia' ? 'DÍA' : 'MES', ...$grupos->map(fn ($g) => mb_strtoupper($g['texto']))->all(), "TOTAL ($s)", 'ACUMULADO']);
        $t = $f;
        [$cT, $cA, $cZ] = [chr(ord($ultima) - 1), $ultima, chr(ord($ultima) - 2)];
        $previo = bcsub($d['tiempo'][0]['acumulado'] ?? '0', $d['tiempo'][0]['monto'] ?? '0', 2);
        foreach ($d['tiempo'] as $x) {
            $f++;
            self::texto($h, "B$f", self::cuando($x['clave']));
            foreach ($grupos as $i => $g) {
                $h->setCellValue(chr(ord('C') + $i).$f, (float) ($x['grupos']->{$g['clave']} ?? 0));
            }
            $h->setCellValue("$cT$f", $grupos->isEmpty() ? 0 : "=SUM(C$f:$cZ$f)")->setCellValue("$cA$f", ($f === $t + 1 ? '='.(float) $previo : "=$cA".($f - 1))."+$cT$f");
        }
        $z = $f + 1;
        self::texto($h, "B$z", 'TOTAL');
        foreach (range('C', $cT) as $c) {
            $h->setCellValue("$c$z", "=SUM($c".($t + 1).":$c$f)");
        }
        self::cuadro($h, 'B'.($t + 1).":$ultima$z", "B$z:$ultima$z", 'C'.($t + 1).":$ultima$z");
        $ref = fn (string $c) => "'$hoja'!\$$c\$".($t + 1).":\$$c\$$f";
        self::grafico($h, 'Gasto '.mb_strtolower($hoja), ['B'.($z + 2), ($ultima > 'I' ? $ultima : 'I').($z + 20)], $ref('B'), ["'$hoja'!\$$cT\$$t" => $ref($cT)], $d['tiempo']->count());
        $h->freezePane('C'.($t + 1));

        foreach (['PARTIDAS' => 'partidas', 'GASTOS GENERALES' => 'gastos'] as $nombre => $c) {
            $h = $libro->createSheet()->setTitle($nombre);
            $f = self::cabecera($h, $empresa, $d, $c === 'partidas' ? 'GASTO POR PARTIDA' : 'GASTO POR LÍNEA DE GASTOS GENERALES', 'I', [18, 56, 16, 16, 16, 16, 16, 11]);
            self::contraPresupuesto($h, $f, ['ÍTEM' => 'item', "DESCRIPCIÓN ($s)" => 'descripcion'], $cifras, $d[$c]);
            $h->freezePane('D'.($f + 1));
        }
        self::compras($libro->createSheet()->setTitle('PROVEEDORES'), $empresa, $d, 'COMPRAS POR PROVEEDOR', ['PROVEEDOR' => 'proveedor', 'ÓRDENES' => 'ordenes'], $d['proveedores']);
        self::compras($libro->createSheet()->setTitle('FUERA DE PRESUPUESTO'), $empresa, $d, 'COMPRAS FUERA DE PRESUPUESTO', ['DE DÓNDE SALE' => 'texto', 'COMPRAS' => 'compras'], $d['fuera']);
        $libro->setActiveSheetIndex(0);

        ob_start();
        try {
            (new Xlsx($libro))->setIncludeCharts(true)->save('php://output');
        } finally {
            $contenido = ob_get_clean();
        }
        $libro->disconnectWorksheets();

        return ['nombre' => self::nombre($d).'.xlsx', 'contenido' => $contenido];
    }

    /** @return list<string> lo que hay que saber para leer las cifras */
    private static function notas(array $d): array
    {
        $a = $d['avisos'];

        return array_values(array_filter([
            'Montos sin IGV. El acumulado, lo que está en trámite y el saldo son hasta el '.Carbon::parse($d['hasta'])->format('d/m/Y').'. Las compras van en la fecha de su orden; las planillas se reparten por igual entre los días de su quincena o mes.',
            $a['sin_cambio'] ? "Faltan sumar {$a['sin_cambio']} compras en otra moneda: no hay tipo de cambio de su fecha." : null,
            count($a['sin_planilla']) ? 'La mano de obra de las quincenas sin planilla es un estimado con el precio del APU.' : null,
            $a['personal_en_total'] ? 'El pago del personal de las planillas mensuales está en el total de gastos generales y no en sus líneas.' : null,
        ]));
    }

    private static function nombre(array $d): string
    {
        return 'reporte-gastos-'.preg_replace('/[^A-Za-z0-9_-]+/', '-', $d['proyecto']['codigo'])."-{$d['desde']}-al-{$d['hasta']}";
    }

    private static function simbolo(array $d): string
    {
        return $d['moneda'] === 'USD' ? 'US$' : 'S/';
    }

    /** «2026-12» → DICIEMBRE 2026; «2026-12-05» → 05/12/2026. */
    private static function cuando(string $k): string
    {
        return strlen($k) === 10 ? Carbon::parse($k)->format('d/m/Y') : mb_strtoupper(Carbon::parse("$k-01")->locale('es')->isoFormat('MMMM YYYY'));
    }

    // ───────── Piezas de las hojas ─────────

    /** Título, obra y fechas. Devuelve la fila de los títulos del cuadro. */
    private static function cabecera(Worksheet $h, Empresa $empresa, array $d, string $titulo, string $ultima, array $anchos, string $valor = 'C'): int
    {
        $h->setShowGridlines(false);
        $h->getColumnDimension('A')->setWidth(1);
        foreach ($anchos as $i => $ancho) {
            $h->getColumnDimension(chr(ord('B') + $i))->setWidth($ancho);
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

    /**
     * Un cuadro de lo presupuestado contra lo gastado, con el saldo y el total en fórmulas. Devuelve la fila del total.
     *
     * @param  array<string, string>  $textos  título => campo
     * @param  array<string, string>  $cifras
     */
    private static function contraPresupuesto(Worksheet $h, int $t, array $textos, array $cifras, iterable $filas): int
    {
        self::titulos($h, $t, [...array_keys($textos), ...array_keys($cifras), 'SALDO', '% GASTADO']);
        $c = array_map(fn ($i) => chr(ord('B') + count($textos) + $i), range(0, 5));
        $cierre = fn (int $f) => $h->setCellValue("$c[4]$f", "=$c[0]$f-$c[2]$f-$c[3]$f")->setCellValue("$c[5]$f", "=IF($c[0]$f>0,$c[2]$f/$c[0]$f,\"\")");
        $f = $t;
        foreach ($filas as $x) {
            $f++;
            foreach (array_values($textos) as $i => $campo) {
                self::texto($h, chr(ord('B') + $i).$f, $x[$campo])->getAlignment()->setWrapText(true);
            }
            foreach (array_values($cifras) as $i => $campo) {
                $h->setCellValue($c[$i].$f, (float) $x[$campo]);
            }
            $cierre($f);
            if (bccomp($x['saldo'], '0', 2) < 0) {
                $h->getStyle("$c[4]$f")->getFont()->setBold(true)->getColor()->setRGB('C00000');
            }
        }
        $z = $f + 1;
        self::texto($h, "B$z", 'TOTAL');
        foreach (array_slice($c, 0, 4) as $k) {
            $h->setCellValue("$k$z", $f === $t ? 0 : "=SUM($k".($t + 1).":$k$f)");
        }
        $cierre($z);
        self::cuadro($h, 'B'.($t + 1).":$c[5]$z", "B$z:$c[5]$z", "$c[0]".($t + 1).":$c[4]$z");
        $h->getStyle("$c[5]".($t + 1).":$c[5]$z")->getNumberFormat()->setFormatCode('0.00%');

        return $z;
    }

    private static function compras(Worksheet $h, Empresa $empresa, array $d, string $titulo, array $textos, iterable $filas): void
    {
        $t = self::cabecera($h, $empresa, $d, $titulo, 'E', [60, 14, 22, 22]);
        [$nombre, $cuantas] = array_values($textos);
        self::titulos($h, $t, [...array_keys($textos), 'GASTADO ('.self::simbolo($d).')', 'EN TRÁMITE']);
        $f = $t;
        foreach ($filas as $x) {
            $f++;
            self::texto($h, "B$f", $x[$nombre])->getAlignment()->setWrapText(true);
            $h->setCellValue("C$f", $x[$cuantas])->setCellValue("D$f", (float) $x['gastado'])->setCellValue("E$f", (float) $x['tramite']);
        }
        $z = $f + 1;
        self::texto($h, "B$z", 'TOTAL');
        foreach (['D', 'E'] as $c) {
            $h->setCellValue("$c$z", $f === $t ? 0 : "=SUM($c".($t + 1).":$c$f)");
        }
        self::cuadro($h, 'B'.($t + 1).":E$z", "B$z:E$z", 'D'.($t + 1).":E$z");
    }

    /** @param  array{0: string, 1: string}  $donde  @param  array<string, string>  $series  celda del nombre => valores */
    private static function grafico(Worksheet $h, string $titulo, array $donde, string $categorias, array $series, int $n): void
    {
        $colores = count($series) > 1 ? ['A5B4FC', '4F46E5'] : ['4F46E5'];
        $valores = [];
        foreach (array_values($series) as $i => $ref) {
            $valores[] = (new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_NUMBER, $ref, '#,##0', $n))->setFillColor($colores[$i]);
        }
        $serie = new DataSeries(DataSeries::TYPE_BARCHART, DataSeries::GROUPING_CLUSTERED, array_keys($valores),
            array_map(fn ($c) => new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, $c, null, 1), array_keys($series)),
            [new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, $categorias, null, $n)], $valores, DataSeries::DIRECTION_COL);
        $g = new Chart('g'.$h->getParent()->getIndex($h), new Title($titulo), count($series) > 1 ? new Legend(Legend::POSITION_BOTTOM, null, false) : null, new PlotArea(null, [$serie]));
        $g->setTopLeftPosition($donde[0]);
        $g->setBottomRightPosition($donde[1]);
        $h->addChart($g);
    }

    private static function titulos(Worksheet $h, int $f, array $titulos): void
    {
        foreach (array_values($titulos) as $i => $t) {
            self::texto($h, chr(ord('B') + $i).$f, $t);
        }
        $rango = "B$f:".chr(ord('A') + count($titulos)).$f;
        $s = $h->getStyle($rango);
        $s->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        self::fondo($h, $rango, '1F497D');
        self::bordes($h, $rango);
        $s->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setWrapText(true);
        $h->getRowDimension($f)->setRowHeight(28);
    }

    private static function cuadro(Worksheet $h, string $todo, string $total, string $montos): void
    {
        self::bordes($h, $todo);
        $h->getStyle($total)->getFont()->setBold(true);
        self::fondo($h, $total, 'F2F2F2');
        $h->getStyle($montos)->getNumberFormat()->setFormatCode('#,##0.00');
    }

    /** Siempre como texto: lo que empieza con «=» no es una fórmula. */
    private static function texto(Worksheet $h, string $celda, ?string $t)
    {
        return $h->setCellValueExplicit($celda, (string) $t, DataType::TYPE_STRING)->getStyle($celda);
    }

    private static function fondo(Worksheet $h, string $rango, string $color): void
    {
        $h->getStyle($rango)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($color);
    }

    private static function bordes(Worksheet $h, string $rango): void
    {
        $h->getStyle($rango)->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        $h->getStyle($rango)->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);
    }
}
