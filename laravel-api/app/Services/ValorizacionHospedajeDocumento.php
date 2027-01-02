<?php

namespace App\Services;

use App\Models\Requerimiento;
use App\Models\ValorizacionHospedaje;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Style;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\Response;

/**
 * La valorización de hospedaje en PDF y en Excel, con lo que se envió (hoja):
 * la «Hoja resumen de valorización», con el formato de la de equipos, y el
 * «Resumen de alojamiento diario» del modelo. El Excel lleva fórmulas.
 */
class ValorizacionHospedajeDocumento
{
    private const AZUL = '0000FF';

    public static function en(string $formato, ValorizacionHospedaje $v): Response
    {
        $nombre = 'valorizacion-hospedaje-'.$v->proyecto->codigo.'-'.$v->numero_texto;
        if ($formato === 'pdf') {
            return response(ResumenMetradosDocumento::imprimir(self::html($v), true), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => "inline; filename=\"$nombre.pdf\""]);
        }
        $libro = self::libro($v);

        return response()->streamDownload(fn () => (new Xlsx($libro))->save('php://output'), "$nombre.xlsx", ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    public static function html(ValorizacionHospedaje $v): string
    {
        $v->loadMissing(['empresa', 'proyecto']);

        return view('documentos.valorizacion-hospedaje', ['v' => $v, 'h' => $v->hoja, 'empresa' => $v->empresa, 'logo' => ReporteListadoPdf::logoEnLinea($v->empresa), 'sin_aprobar' => self::sinAprobar($v), 'firmas' => self::firmas($v)])->render();
    }

    private static function sinAprobar(ValorizacionHospedaje $v): ?string
    {
        return match ($v->estado) {
            'aprobada' => null,
            'enviada' => 'POR APROBAR',
            'anulada' => 'ANULADA: este documento ya no vale.',
            default => mb_strtoupper(ValorizacionHospedaje::ESTADOS[$v->estado]).': se está corrigiendo.',
        };
    }

    /** @return list<array{nombre: string, accion: string, cuando: string|null}> */
    private static function firmas(ValorizacionHospedaje $v): array
    {
        $cuando = fn ($x) => $x?->copy()->setTimezone(Requerimiento::ZONA)->format('d/m/Y H:i');

        return [['nombre' => $v->elaborado_nombre, 'accion' => 'ELABORADO POR', 'cuando' => $cuando($v->enviada_en)], ['nombre' => $v->aprobada_nombre ?? '', 'accion' => 'APROBADO POR', 'cuando' => $cuando($v->aprobada_en)],
            ['nombre' => $v->hoja['proveedor'], 'accion' => 'PROVEEDOR', 'cuando' => $cuando($v->proveedor_aprobo_en)]];
    }

    // ───────────────────────── Excel ─────────────────────────

    public static function libro(ValorizacionHospedaje $v): Spreadsheet
    {
        $v->loadMissing(['empresa', 'proyecto']);
        $libro = new Spreadsheet;
        $libro->getDefaultStyle()->getFont()->setName('Arial')->setSize(9);
        self::hojaResumen($libro->getActiveSheet()->setTitle('Resumen'), $v);
        self::hojaDiaria($libro->createSheet()->setTitle('Alojamiento diario'), $v);
        $libro->setActiveSheetIndex(0);

        return $libro;
    }

    private static function hojaResumen(Worksheet $x, ValorizacionHospedaje $v): void
    {
        $h = $v->hoja;
        foreach ([9, 34, 11, 14, 14, 16, 14, 16, 14, 16, 14, 17] as $i => $a) {
            $x->getColumnDimensionByColumn($i + 1)->setWidth($a);
        }
        ReporteDiarioDocumento::logo($x, $v->empresa, 'A1', 160, 52);
        self::pon($x, 'L1', "{$v->empresa->razon_social} · RUC {$v->empresa->ruc}", true)->getAlignment()->setHorizontal('right');
        self::pon($x, 'A2', 'HOJA RESUMEN DE VALORIZACIÓN', true)->getFont()->setSize(14);
        $x->mergeCells('A2:L2')->getStyle('A2')->getAlignment()->setHorizontal('center');
        $x->getRowDimension(2)->setRowHeight(24);
        self::pon($x, 'E3', 'PROYECTO:', true);
        self::pon($x, 'F3', "{$v->proyecto->codigo} — {$v->proyecto->nombre}", true);
        if ($t = self::sinAprobar($v)) {
            self::pon($x, 'E4', $t, true)->getFont()->getColor()->setRGB('C00000');
        }
        foreach (['A5' => 'VALORIZACIÓN N°:', 'E5' => 'PERIODO VALORIZADO', 'G5' => 'Del:', 'I5' => 'Al:', 'K5' => 'FECHA:', 'A6' => 'PROVEEDOR:', 'K6' => 'R.U.C. N°', 'A7' => 'DESCRIPCIÓN DEL SERVICIO:', 'A8' => 'MONTO TOTAL PEDIDO:', 'E8' => '(+ I.G.V.)', 'I8' => 'MONEDA:', 'A9' => 'PEDIDOS:'] as $k => $t) {
            self::pon($x, $k, $t, $k !== 'E8');
        }
        foreach (['C5' => str_pad((string) $v->numero, 3, '0', STR_PAD_LEFT), 'C6' => $h['proveedor'], 'L6' => $h['ruc'], 'C7' => 'SERVICIO DE HOSPEDAJE', 'J8' => $h['moneda'], 'C9' => implode(', ', $h['pedidos'])] as $k => $t) {
            self::pon($x, $k, $t, true)->getFont()->getColor()->setRGB(self::AZUL);
        }
        foreach (['H5' => $h['desde'], 'J5' => $h['hasta'], 'L5' => $v->enviada_en->copy()->setTimezone(Requerimiento::ZONA)->toDateString()] as $k => $f) {
            self::fecha($x, $k, $f)->getFont()->setBold(true)->getColor()->setRGB(self::AZUL);
        }
        $x->getStyle('A5:L9')->getAlignment()->setHorizontal('left');

        foreach (['D11:F11' => 'PRESUPUESTO', 'G11:H11' => 'ACUMULADO ANTERIOR', 'I11:J11' => 'PERIODO ACTUAL', 'K11:L11' => 'ACUMULADO ACTUAL'] as $r => $t) {
            self::pon($x, explode(':', $r)[0], $t);
            $x->mergeCells($r);
        }
        foreach (['ÍTEM', 'CONCEPTO', 'UNID', 'Cantidad', 'Costo Unitario', 'Total', 'Cantidad', 'Monto', 'Cantidad', 'Monto', 'Cantidad', 'Monto'] as $i => $t) {
            $x->setCellValueExplicit([$i + 1, 12], $t, DataType::TYPE_STRING);
        }
        self::pinta($x, 'D11:L11', 'C0C0C0');
        self::pinta($x, 'A12:L12', 'C0C0C0');
        self::pinta($x, 'I11:J12', 'FFC000');
        $x->getStyle('A11:L13')->getFont()->setBold(true);
        $x->getStyle('A11:L12')->getAlignment()->setHorizontal('center');
        $x->setCellValue('A13', 1);
        self::pon($x, 'B13', 'SERVICIO DE HOSPEDAJE', true);
        // La cantidad de este periodo sale de la hoja diaria, de la fila de ese tipo de habitación.
        $diaria = self::filasDiaria($h['diario']);
        $fin = Coordinate::stringFromColumnIndex(4 + count($h['diario']['fechas']));
        foreach ($h['resumen'] as $k => $r) {
            $f = 14 + $k;
            self::pon($x, "A$f", '1.'.($k + 1));
            self::pon($x, "B$f", $r['concepto']);
            self::pon($x, "C$f", $r['unidad'])->getAlignment()->setHorizontal('center');
            foreach (['D' => $r['contratado']['cantidad'], 'E' => $r['precio'], 'G' => $r['anterior']['cantidad'], 'H' => $r['anterior']['monto']] as $col => $val) {
                $x->setCellValue("$col$f", $val === null ? null : (float) $val)->getStyle("$col$f")->getFont()->getColor()->setRGB(self::AZUL);
            }
            $x->setCellValue("F$f", "=ROUND(D$f*E$f,2)")->setCellValue("I$f", isset($diaria[$r['tipo']]) ? "=SUM('Alojamiento diario'!E{$diaria[$r['tipo']]}:$fin{$diaria[$r['tipo']]})" : 0)
                ->setCellValue("J$f", "=ROUND(I$f*E$f,2)")->setCellValue("K$f", "=G$f+I$f")->setCellValue("L$f", "=H$f+J$f");
        }
        $u = 13 + count($h['resumen']);
        $x->getStyle("A13:A$u")->getAlignment()->setHorizontal('center');
        [$fac, $igv, $pag] = [$u + 1, $u + 2, $u + 3];
        foreach ([$fac => 'Total a Facturar', $igv => 'IGV', $pag => 'TOTAL A PAGAR (Inc. IGV)'] as $f => $t) {
            self::pon($x, "A$f", $t);
            $x->mergeCells($f === $igv ? "A$f:B$f" : "A$f:C$f");
        }
        $x->setCellValue("C$igv", $h['igv_pct'] / 100)->getStyle("C$igv")->getFont()->getColor()->setRGB(self::AZUL);
        foreach (['F', 'G', 'H', 'I', 'J', 'K', 'L'] as $col) {
            $x->setCellValue("$col$fac", "=SUM({$col}14:$col$u)");
        }
        foreach (['F' => 'contratado', 'H' => 'anterior', 'J' => 'actual', 'L' => null] as $col => $k) {
            $p = $h['pie'][$k] ?? null;
            // Si el precio incluye IGV puede variar un céntimo: manda el total acordado. El anterior suma los ya redondeados.
            $sale = $p !== null && $k !== 'anterior' && abs(round($p['facturar'] * $h['igv_pct'] / 100, 2) - $p['igv']) < 0.005;
            $x->setCellValue("$col$igv", $k === null ? "=H$igv+J$igv" : ($sale ? "=ROUND($col$fac*\$C\$$igv,2)" : (float) $p['igv']));
            $x->setCellValue("$col$pag", "=$col$fac+$col$igv");
        }
        $x->getStyle("D14:L$pag")->getNumberFormat()->setFormatCode('#,##0.00');
        $x->getStyle("C$igv")->getNumberFormat()->setFormatCode('0.##%');
        $x->getStyle("A$fac:L$pag")->getFont()->setBold(true);
        self::pinta($x, "I14:J$pag", 'DAF0D0');
        $x->getStyle("A12:L$pag")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        $x->getStyle('D11:L11')->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        $x->setCellValue('C8', "=F$fac")->getStyle('C8')->getNumberFormat()->setFormatCode('#,##0.00');
        $x->mergeCells('C8:D8')->getStyle('C8')->getFont()->setBold(true);
        self::firmar($x, $pag + 6, ['A:B', 'E:G', 'J:L'], $v);
        self::pagina($x);
    }

    /** Dónde queda, en la hoja diaria, la fila de habitaciones de cada tipo. @return array<string, int> */
    private static function filasDiaria(array $d): array
    {
        $f = 8 + count($d['personas']) + 2;

        return array_map(fn ($i) => $f + $i, array_flip(array_column($d['habitaciones'], 'tipo')));
    }

    private static function hojaDiaria(Worksheet $x, ValorizacionHospedaje $v): void
    {
        $d = $v->hoja['diario'];
        $n = count($d['fechas']);
        $fin = Coordinate::stringFromColumnIndex(4 + $n);
        foreach ([6, 12, 38, 13] as $i => $a) {
            $x->getColumnDimensionByColumn($i + 1)->setWidth($a);
        }
        foreach (range(5, 4 + $n) as $c) {
            $x->getColumnDimensionByColumn($c)->setWidth(4.3);
        }
        ReporteDiarioDocumento::logo($x, $v->empresa, 'A1', 160, 52);
        $x->getRowDimension(1)->setRowHeight(44);
        self::pon($x, 'D2', 'RESUMEN DE ALOJAMIENTO DIARIO', true)->getFont()->setSize(14);
        if ($t = self::sinAprobar($v)) {
            self::pon($x, 'D3', $t, true)->getFont()->getColor()->setRGB('C00000');
        }
        self::pon($x, 'A3', "PROYECTO: {$v->proyecto->codigo} — {$v->proyecto->nombre}", true);
        self::pon($x, 'A4', "PROVEEDOR: {$v->hoja['proveedor']} · RUC {$v->hoja['ruc']}", true);
        self::pon($x, 'A5', "PERIODO: {$v->desde->format('d/m/Y')} AL {$v->hasta->format('d/m/Y')}", true);
        self::pon($x, 'A6', "MES: {$v->mes_texto} · VALORIZACIÓN N° ".str_pad((string) $v->numero, 3, '0', STR_PAD_LEFT), true);

        foreach (['ÍTEM', 'DNI', 'NOMBRE Y APELLIDOS', 'N° DE HABITACIÓN'] as $i => $t) {
            $x->setCellValueExplicit([$i + 1, 8], $t, DataType::TYPE_STRING);
        }
        foreach ($d['fechas'] as $i => $f) {
            self::fecha($x, Coordinate::stringFromColumnIndex(5 + $i).'8', $f)->getAlignment()->setTextRotation(90);
        }
        $x->getRowDimension(8)->setRowHeight(62);
        $x->getStyle("A8:{$fin}8")->getAlignment()->setHorizontal('center')->setVertical('bottom')->setWrapText(true);
        foreach ($d['personas'] as $k => $p) {
            $f = 9 + $k;
            $x->setCellValue("A$f", $k + 1);
            self::pon($x, "B$f", $p['dni']);
            self::pon($x, "C$f", $p['nombre']);
            self::pon($x, "D$f", $p['habitacion']);
            foreach ($p['noches'] as $i => $uno) {
                if ($uno !== null) {
                    $x->setCellValue([5 + $i, $f], $uno);
                }
            }
        }
        $u = 8 + count($d['personas']);
        $t = $u + 1;
        $x->mergeCells("A$t:D$t");
        self::pon($x, "A$t", 'TOTAL DE CONSUMOS (PERSONAS)');
        foreach (range(5, 4 + $n) as $c) {
            $l = Coordinate::stringFromColumnIndex($c);
            $x->setCellValue("$l$t", $u > 8 ? "=SUM({$l}9:$l$u)" : 0);
        }
        $ult = $t;
        foreach ($d['habitaciones'] as $r) {
            $ult++;
            $x->mergeCells("A$ult:D$ult");
            self::pon($x, "A$ult", "HABITACIONES QUE SE PAGAN: {$r['concepto']}");
            foreach ($r['noches'] as $i => $q) {
                if ($q !== null) {
                    $x->setCellValue([5 + $i, $ult], $q);
                }
            }
        }
        foreach (["A8:{$fin}8", "A$t:$fin$ult"] as $r) {
            self::pinta($x, $r, 'D9D9D9');
            $x->getStyle($r)->getFont()->setBold(true);
        }
        $x->getStyle("A$t:A$ult")->getAlignment()->setHorizontal('center');
        $x->getStyle("D9:$fin$u")->getAlignment()->setHorizontal('center');
        $x->getStyle("E$t:$fin$ult")->getAlignment()->setHorizontal('center');
        $x->getStyle("A8:$fin$ult")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        $f = $ult + 1;
        foreach ($d['notas'] as $i => $nota) {
            if ($i === 0) {
                self::pon($x, 'A'.++$f, 'OBSERVACIONES:', true);
            }
            self::pon($x, 'A'.++$f, $nota);
        }
        $x->freezePane('E9');
        self::pagina($x);
        $x->getPageSetup()->setRowsToRepeatAtTopByStartAndEnd(8, 8);
    }

    private static function firmar(Worksheet $x, int $f, array $sitios, ValorizacionHospedaje $v): void
    {
        foreach (self::firmas($v) as $i => $e) {
            [$a, $b] = explode(':', $sitios[$i]);
            foreach ([$e['nombre'], $e['accion'], $e['cuando'] ? "En el sistema: {$e['cuando']}" : ''] as $k => $t) {
                self::pon($x, $a.($f + $k), $t, $k === 0)->getAlignment()->setHorizontal('center')->setWrapText(true);
                $x->mergeCells($a.($f + $k).":$b".($f + $k));
            }
            $x->getStyle("$a$f:$b$f")->getBorders()->getTop()->setBorderStyle(Border::BORDER_THIN);
        }
    }

    private static function pon(Worksheet $x, string $celda, ?string $t, bool $negrita = false): Style
    {
        $e = $x->setCellValueExplicit($celda, (string) $t, DataType::TYPE_STRING)->getStyle($celda);
        $e->getFont()->setBold($negrita);

        return $e;
    }

    private static function fecha(Worksheet $x, string $celda, string $f): Style
    {
        $e = $x->setCellValue($celda, Date::stringToExcel($f))->getStyle($celda);
        $e->getNumberFormat()->setFormatCode('dd/mm/yyyy');

        return $e;
    }

    private static function pinta(Worksheet $x, string $rango, string $color): void
    {
        $x->getStyle($rango)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($color);
    }

    private static function pagina(Worksheet $x): void
    {
        $x->setShowGridlines(false);
        $x->getPageSetup()->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)->setPaperSize(PageSetup::PAPERSIZE_A4)->setFitToWidth(1)->setFitToHeight(0);
        $x->getPageMargins()->setTop(0.4)->setBottom(0.4)->setLeft(0.3)->setRight(0.3);
    }
}
