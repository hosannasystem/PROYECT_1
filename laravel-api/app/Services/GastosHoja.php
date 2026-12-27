<?php

namespace App\Services;

use App\Models\Presupuesto;
use App\Models\PresupuestoGasto;
use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Los gastos generales en Excel: la hoja «GG» con el modelo de Control de
 * proyecto y sus fórmulas (GastosExcel la puede volver a leer), la hoja
 * «RESUMEN» y, si están fijados, «Modificatoria GG» (base contra editado).
 */
class GastosHoja
{
    public static function libro(Presupuesto $p): Spreadsheet
    {
        $libro = new Spreadsheet;
        $gastos = $p->gastos()->get();
        $total = self::gastos($libro->getActiveSheet()->setTitle('GG'), $gastos);
        self::resumen($libro->createSheet()->setTitle('RESUMEN'), $p, $total);
        if ($p->gastos_fijados_en) {
            self::modificatoria($libro->createSheet()->setTitle('Modificatoria GG'), $p, $gastos);
        }
        $libro->setActiveSheetIndex(0);

        return $libro;
    }

    /** @return int  la fila del total */
    private static function gastos(Worksheet $h, Collection $gastos): int
    {
        $h->fromArray(['GRUPO DE PARTIDA', 'Item', 'Descripción', 'Unidad', 'Incidencia', 'Cantidad', 'Duración meses', 'Unitarios', 'Parcial'], null, 'A1');
        self::cabecera($h, 'A1:I1', '002060');
        $filas = $gastos->pluck('item')->flip()->map(fn ($i) => $i + 2);
        $hijas = [];
        foreach ($gastos as $g) {
            $hijas[PresupuestoGasto::padre($g->item) ?? ''][] = 'I'.$filas[$g->item];
        }
        $grupo = '';
        foreach ($gastos as $i => $g) {
            $f = $i + 2;
            $grupo = $g->nivel === 1 ? $g->descripcion : $grupo;
            self::textos($h, $f, ['A' => $grupo, 'B' => $g->item, 'C' => $g->descripcion, 'D' => $g->unidad]);
            self::numeros($h, $f, ['E' => $g->incidencia, 'F' => $g->cantidad, 'G' => $g->duracion, 'H' => $g->precio]);
            if ($g->es_titulo) {
                $h->setCellValue("I$f", self::suma($hijas[$g->item]));
            } elseif ($g->precio !== null) {
                $h->setCellValue("I$f", "=ROUND(E$f*F$f*G$f*H$f,2)");
            }
        }
        $f = $gastos->count() + 2;
        $h->setCellValue("A$f", 'TOTAL DE GASTOS GENERALES')->setCellValue("I$f", isset($hijas['']) ? self::suma($hijas['']) : 0);
        self::terminar($h, 'I', $f, ['E', 'F', 'G', 'H'], ['I'], $gastos, 2, ['A' => 32, 'B' => 10, 'C' => 60, 'D' => 10, 'E' => 12, 'F' => 12, 'G' => 12, 'H' => 14, 'I' => 16]);
        $h->getStyle("A$f:I$f")->getFont()->setBold(true);

        return $f;
    }

    private static function suma(array $celdas): string
    {
        return '=SUM('.implode(',', array_map(fn ($g) => count($g) > 1 ? 'SUM('.implode(',', $g).')' : $g[0], array_chunk($celdas, 200))).')';
    }

    private static function resumen(Worksheet $h, Presupuesto $p, int $total): void
    {
        $r = $p->resumen();
        $h->fromArray(['RESUMEN DEL PRESUPUESTO', '%', Presupuesto::MONEDAS[$p->moneda] ?? ''], null, 'A1');
        self::cabecera($h, 'A1:C1', '002060');
        $filas = [
            ['COSTO DIRECTO', null, (float) $r['costo_directo']],
            ['GASTOS GENERALES', '=IF(C2=0,0,C3/C2)', "=GG!I$total"],
            ['UTILIDAD', $r['utilidad_porcentaje'] === null ? null : (float) bcdiv($r['utilidad_porcentaje'], '100', 6), '=ROUND(C2*B4,2)'],
            ['OTROS COSTOS', null, (float) $r['otros_costos']],
            ['SUB TOTAL', null, '=SUM(C2:C5)'],
            ['IGV', 0.18, '=ROUND(C6*B7,2)'],
            ['TOTAL', null, '=C6+C7'],
        ];
        foreach ($filas as $i => [$texto, $porcentaje, $monto]) {
            $h->setCellValue('A'.($i + 2), $texto)->setCellValue('B'.($i + 2), $porcentaje)->setCellValue('C'.($i + 2), $monto);
        }
        $h->getStyle('A1:C8')->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        $h->getStyle('B2:B8')->getNumberFormat()->setFormatCode('0.00##%');
        $h->getStyle('C2:C8')->getNumberFormat()->setFormatCode('#,##0.00');
        foreach (['A6:C6', 'A8:C8'] as $c) {
            $h->getStyle($c)->getFont()->setBold(true);
        }
        foreach (['A' => 32, 'B' => 12, 'C' => 18] as $c => $ancho) {
            $h->getColumnDimension($c)->setWidth($ancho);
        }
    }

    private static function modificatoria(Worksheet $h, Presupuesto $p, Collection $gastos): void
    {
        $ultimos = $p->cambiosGastos()->orderBy('id')->get(['presupuesto_gasto_id', 'motivo', 'documento'])->keyBy('presupuesto_gasto_id');
        $h->setCellValue('A1', 'GASTOS GENERALES BASE')->mergeCells('A1:H1')->setCellValue('I1', 'EDITADO')->mergeCells('I1:Q1');
        $titulos = ['DESCRIPCION', 'UNIDAD', 'INCIDENCIA', 'CANTIDAD', 'DURACION MESES', 'PRECIO', 'PARCIAL'];
        $h->fromArray(['ITEM', ...$titulos, ...$titulos, 'MOTIVO', 'DOC. REFERENCIA'], null, 'A2');
        self::cabecera($h, 'A1:H2', '002060');
        self::cabecera($h, 'I1:Q2', '0070C0');
        $f = 2;
        foreach ($gastos as $g) {
            $f++;
            $c = $ultimos[$g->id] ?? null;
            $b = $g->base;
            self::textos($h, $f, ['A' => $g->item, 'B' => $b['descripcion'] ?? '(gasto nuevo)', 'C' => $b['unidad'] ?? null, 'I' => $g->descripcion, 'J' => $g->unidad, 'P' => $c?->motivo, 'Q' => $c?->documento]);
            self::numeros($h, $f, ['D' => $b['incidencia'] ?? null, 'E' => $b['cantidad'] ?? null, 'F' => $b['duracion'] ?? null, 'G' => $b['precio'] ?? null, 'H' => $b['parcial'] ?? null,
                'K' => $g->incidencia, 'L' => $g->cantidad, 'M' => $g->duracion, 'N' => $g->precio, 'O' => $g->parcial]);
        }
        $f++;
        $h->setCellValue("A$f", 'TOTAL')->setCellValue("H$f", (float) $p->gastos_base['gastos_total'])->setCellValue("O$f", (float) $p->gastos_total);
        self::terminar($h, 'Q', $f, ['D', 'E', 'F', 'G', 'K', 'L', 'M', 'N'], ['H', 'O'], $gastos, 3, ['A' => 10, 'B' => 48, 'I' => 48, 'P' => 40, 'Q' => 18]
            + array_fill_keys(['C', 'D', 'E', 'F', 'G', 'H', 'J', 'K', 'L', 'M', 'N', 'O'], 13));
        $h->getStyle("A$f:Q$f")->getFont()->setBold(true);
    }

    private static function cabecera(Worksheet $h, string $rango, string $color): void
    {
        $h->getStyle($rango)->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $color]],
        ]);
    }

    /** @param  array<string, ?string>  $celdas  columna => texto */
    private static function textos(Worksheet $h, int $f, array $celdas): void
    {
        foreach (array_filter($celdas, fn ($v) => $v !== null) as $c => $v) {
            $h->setCellValueExplicit($c.$f, $v, DataType::TYPE_STRING);
        }
    }

    /** @param  array<string, ?string>  $celdas  columna => número */
    private static function numeros(Worksheet $h, int $f, array $celdas): void
    {
        foreach (array_filter($celdas, fn ($v) => $v !== null) as $c => $v) {
            $h->setCellValue($c.$f, (float) $v);
        }
    }

    private static function terminar(Worksheet $h, string $ultima, int $f, array $cuatro, array $dos, Collection $gastos, int $primera, array $anchos): void
    {
        foreach ($cuatro as $c) {
            $h->getStyle("$c$primera:$c$f")->getNumberFormat()->setFormatCode('#,##0.00##');
        }
        foreach ($dos as $c) {
            $h->getStyle("$c$primera:$c$f")->getNumberFormat()->setFormatCode('#,##0.00');
        }
        $h->getStyle("A1:$ultima$f")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        foreach ($gastos as $i => $g) {
            if ($g->es_titulo) {
                $h->getStyle('A'.($i + $primera).":$ultima".($i + $primera))->getFont()->setBold(true);
            }
        }
        foreach ($anchos as $c => $ancho) {
            $h->getColumnDimension($c)->setWidth($ancho);
        }
        $h->freezePane("A$primera");
    }
}
