<?php

namespace App\Services;

use App\Models\Presupuesto;
use App\Models\PresupuestoPartida;
use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;

/**
 * Segunda hoja del Excel del presupuesto cuando la base está fijada: a la
 * izquierda el presupuesto base y a la derecha el editado, con motivo,
 * documento de referencia y si se valoriza (como la hoja de Control de proyecto).
 */
class ModificatoriaHoja
{
    /** @param  Collection<int, PresupuestoPartida>  $partidas */
    public static function agregar(Spreadsheet $libro, Presupuesto $presupuesto, Collection $partidas): void
    {
        $ultimos = $presupuesto->cambios()->orderBy('id')->get(['presupuesto_partida_id', 'motivo', 'documento'])->keyBy('presupuesto_partida_id');
        $hoja = $libro->createSheet();
        $hoja->setTitle('Modificatoria');
        $hoja->setCellValue('A1', 'PRESUPUESTO BASE')->mergeCells('A1:F1')->setCellValue('G1', 'EDITADO')->mergeCells('G1:N1');
        $hoja->fromArray(['ITEM', 'DESCRIPCION', 'U.M.', 'METRADO', 'PRECIO', 'PARCIAL', 'DESCRIPCION', 'UNIDAD DE MEDIDA', 'METRADO', 'PRECIO', 'PARCIAL', 'MOTIVO', 'DOC. REFERENCIA', 'VALORIZA'], null, 'A2');
        $hoja->getStyle('A1:N2')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '002060']],
        ]);
        $hoja->getStyle('G1:N2')->getFill()->getStartColor()->setRGB('0070C0');

        $f = 2;
        $grises = [];
        $titulos = [];
        foreach ($partidas as $p) {
            $f++;
            $cambio = $ultimos[$p->id] ?? null;
            $textos = ['A' => $p->item, 'B' => $p->base_descripcion ?? '(partida nueva)', 'C' => $p->base_unidad, 'G' => $p->descripcion, 'H' => $p->unidad,
                'L' => $cambio?->motivo, 'M' => $cambio?->documento, 'N' => $p->es_titulo ? null : ($p->valoriza ? 'SI' : 'NO')];
            foreach ($textos as $c => $v) {
                if ($v !== null) {
                    $hoja->setCellValueExplicit($c.$f, $v, DataType::TYPE_STRING);
                }
            }
            foreach (['D' => $p->base_metrado, 'E' => $p->base_precio, 'F' => $p->base_parcial, 'I' => $p->metrado, 'J' => $p->precio, 'K' => $p->parcial] as $c => $v) {
                if ($v !== null) {
                    $hoja->setCellValue($c.$f, (float) $v);
                }
            }
            if ($p->es_titulo) {
                $titulos[] = $f;
            } elseif (! $p->valoriza) {
                $grises[] = $f;
            }
        }
        foreach (['D', 'E', 'I', 'J'] as $c) {
            $hoja->getStyle("{$c}3:$c$f")->getNumberFormat()->setFormatCode('#,##0.00##');
        }
        foreach (['F', 'K'] as $c) {
            $hoja->getStyle("{$c}3:$c$f")->getNumberFormat()->setFormatCode('#,##0.00');
        }
        $hoja->getStyle("A1:N$f")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        foreach ($titulos as $n) {
            $hoja->getStyle("A$n:N$n")->getFont()->setBold(true);
        }
        foreach ($grises as $n) {
            $hoja->getStyle("G$n:N$n")->getFont()->getColor()->setRGB('808080');
        }
        $f += 2;
        $hoja->setCellValue("B$f", 'TOTAL')->setCellValue("F$f", (float) $presupuesto->base_total)->setCellValue("K$f", (float) $presupuesto->total);
        $hoja->getStyle("B$f:K$f")->getFont()->setBold(true);
        $hoja->getStyle("F$f:K$f")->getNumberFormat()->setFormatCode('#,##0.00');
        $hoja->setCellValue('B'.($f + 1), 'Las partidas con VALORIZA = NO no suman en los títulos ni en el total.');
        foreach (['A' => 14, 'B' => 50, 'C' => 9, 'D' => 12, 'E' => 12, 'F' => 14, 'G' => 50, 'H' => 11, 'I' => 12, 'J' => 12, 'K' => 14, 'L' => 40, 'M' => 18, 'N' => 11] as $c => $ancho) {
            $hoja->getColumnDimension($c)->setWidth($ancho);
        }
        $hoja->freezePane('B3');
        $libro->setActiveSheetIndex(0);
    }
}
