<?php

namespace App\Services;

use App\Models\PresupuestoCorporativo;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\Response;

/** El presupuesto corporativo en Excel, con el modelo del usuario y sus fórmulas. */
class PresupuestoCorporativoExcel
{
    public static function descargar(PresupuestoCorporativo $p): Response
    {
        $libro = new Spreadsheet;
        $h = $libro->getActiveSheet()->setTitle('PRESUPUESTO');
        $texto = fn (string $celda, ?string $v) => $h->setCellValueExplicit($celda, (string) $v, DataType::TYPE_STRING);
        $azul = function (string $celdas) use ($h) {
            $h->getStyle($celdas)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('002060');
            $h->getStyle($celdas)->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        };
        foreach (['A1' => 'NOMBRE DE GASTOS', 'B1' => $p->nombre, 'E1' => 'TOTAL DE PRESUPUESTO', 'A2' => 'CÓDIGO', 'B2' => $p->codigo, 'E2' => 'ESTADO', 'F2' => mb_strtoupper($p->estado_texto)] as $celda => $v) {
            $texto($celda, $v);
        }
        foreach (['ÍTEM', 'NOMBRE DE PARTIDAS', 'UNIDAD', 'CANTIDAD', 'PRECIO (CON IGV)', 'PRECIO TOTAL'] as $i => $t) {
            $texto('ABCDEF'[$i].'4', $t);
        }
        $f = 4;
        $totales = [];
        foreach ($p->grupos as $i => $g) {
            $grupo = ++$f;
            $texto("A$f", (string) ($i + 1));
            $texto("B$f", $g->nombre);
            foreach ($g->partidas as $j => $x) {
                $f++;
                $texto("A$f", ($i + 1).'.'.($j + 1));
                $texto("B$f", $x->descripcion);
                $texto("C$f", $x->unidad?->abreviatura);
                $h->setCellValue("D$f", $x->cantidad)->setCellValue("E$f", $x->precio)->setCellValue("F$f", "=ROUND(D$f*E$f,2)");
            }
            $h->setCellValue("F$grupo", $f > $grupo ? '=SUM(F'.($grupo + 1).":F$f)" : 0);
            $h->getStyle("A$grupo:F$grupo")->getFont()->setBold(true)->getColor()->setRGB('C00000');
            $totales[] = "F$grupo";
        }
        // De 200 en 200: SUM acepta hasta 255 datos.
        $h->setCellValue('F1', $totales ? '='.implode('+', array_map(fn ($t) => 'SUM('.implode(',', $t).')', array_chunk($totales, 200))) : 0);
        $azul('A1');
        $azul('A2');
        $azul('E1');
        $azul('E2');
        $azul('A4:F4');
        $h->getStyle('F1')->getFont()->setBold(true);
        foreach (['A' => 20, 'B' => 48, 'C' => 11, 'D' => 12, 'E' => 24, 'F' => 18] as $letra => $ancho) {
            $h->getColumnDimension($letra)->setWidth($ancho);
        }
        $h->getStyle("D5:D$f")->getNumberFormat()->setFormatCode('#,##0.###');
        foreach (["E5:F$f", 'F1'] as $r) {
            $h->getStyle($r)->getNumberFormat()->setFormatCode('"S/" #,##0.00');
        }
        $h->getStyle("A4:F$f")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        $h->getStyle("B1:B$f")->getAlignment()->setWrapText(true);
        $h->getStyle("A1:F$f")->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);
        $h->getStyle("D4:F$f")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        $h->freezePane('A5');
        $h->getPageSetup()->setFitToWidth(1)->setFitToHeight(0);

        return response()->streamDownload(fn () => (new Xlsx($libro))->save('php://output'), "presupuesto-{$p->codigo}.xlsx", ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }
}
