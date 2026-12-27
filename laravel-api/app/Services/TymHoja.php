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
 * El presupuesto TYM en Excel, con el modelo de Control de proyecto y sus
 * fórmulas: «COSTO DIRECTO» (con el pie: gasto general, utilidad, otros, IGV y
 * total) y «GASTO GENERAL». TymExcel lo puede volver a leer.
 */
class TymHoja
{
    /** Sin presupuesto: el modelo vacío. */
    public static function libro(?Presupuesto $p): Spreadsheet
    {
        $libro = new Spreadsheet;
        $directo = $libro->getActiveSheet()->setTitle('COSTO DIRECTO');
        $gasto = $libro->createSheet()->setTitle('GASTO GENERAL');
        $totalDirecto = self::tabla($directo, $p?->partidas()->get() ?? self::ejemplo(''), ['horas', 'meses'], 'CANTIDAD DE HH', 'TOTAL DE COSTO DIRECTO');
        $totalGasto = self::tabla($gasto, $p?->gastos()->get() ?? self::ejemplo('G'), ['incidencia', 'duracion'], 'CANTIDAD DE DIAS', 'TOTAL DE GASTO GENERAL');
        self::pie($directo, $p, $totalDirecto, $totalGasto);

        return $libro;
    }

    /** El modelo lleva un grupo y una fila, para ver cómo se llena. */
    private static function ejemplo(string $g): Collection
    {
        $fila = fn (string $item, bool $titulo, string $texto) => (object) ['item' => $item, 'es_titulo' => $titulo, 'descripcion' => $texto, 'centro_costo' => null, 'unidad' => null,
            'cantidad' => null, 'horas' => null, 'incidencia' => null, 'meses' => null, 'duracion' => null, 'precio' => null, 'nivel' => $titulo ? 1 : 2];

        return collect([$fila("{$g}1", true, 'NOMBRE DEL GRUPO'), $fila("{$g}1.1", false, 'Descripción')]);
    }

    /**
     * @param  array{0: string, 1: string}  $campos  los de las columnas F (horas o días) y G (meses)
     * @return int la fila del total
     */
    private static function tabla(Worksheet $h, Collection $filas, array $campos, string $tituloF, string $textoTotal): int
    {
        $h->fromArray(['CENTRO DE COSTO', 'ITEM', 'DESCRIPCION', 'CANTIDAD', 'UNIDAD DE MEDIDA', $tituloF, 'CANTIDAD DE MESES', 'PRECIO UNITARIO', 'SUBTOTAL'], null, 'A1');
        $h->getStyle('A1:I1')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '002060']],
        ]);
        $hijas = [];
        foreach ($filas->values() as $i => $x) {
            $hijas[PresupuestoGasto::padre($x->item) ?? ''][] = 'I'.($i + 2);
        }
        foreach ($filas->values() as $i => $x) {
            $f = $i + 2;
            foreach (['A' => $x->centro_costo, 'B' => $x->item, 'C' => $x->descripcion, 'E' => $x->unidad] as $c => $v) {
                if ($v !== null) {
                    $h->setCellValueExplicit($c.$f, $v, DataType::TYPE_STRING);
                }
            }
            $factores = [];
            foreach (['D' => $x->cantidad, 'F' => $x->{$campos[0]}, 'G' => $x->{$campos[1]}, 'H' => $x->precio] as $c => $v) {
                if ($v !== null) {
                    $h->setCellValue($c.$f, (float) $v);
                    $factores[] = $c.$f;
                }
            }
            if ($x->es_titulo) {
                $h->setCellValue("I$f", GastosHoja::suma($hijas[$x->item] ?? []));
                $h->getStyle("A$f:I$f")->getFont()->setBold(true);
                $h->getStyle("A$f:I$f")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($x->nivel === 1 ? 'BDD7EE' : 'DDEBF7');
            } elseif ($x->precio !== null) {
                $h->setCellValue("I$f", '=ROUND('.implode('*', $factores).',2)');
            }
        }
        $f = $filas->count() + 2;
        $h->setCellValue("B$f", $textoTotal)->setCellValue("I$f", isset($hijas['']) ? GastosHoja::suma($hijas['']) : 0);
        $h->getStyle("A$f:I$f")->getFont()->setBold(true);
        $h->getStyle("A1:I$f")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        $h->getStyle("D2:H$f")->getNumberFormat()->setFormatCode('#,##0.00##');
        $h->getStyle("I2:I$f")->getNumberFormat()->setFormatCode('#,##0.00');
        foreach (['A' => 14, 'B' => 11, 'C' => 58, 'D' => 12, 'E' => 15, 'F' => 13, 'G' => 13, 'H' => 14, 'I' => 17] as $c => $ancho) {
            $h->getColumnDimension($c)->setWidth($ancho);
        }
        $h->freezePane('A2');

        return $f;
    }

    private static function pie(Worksheet $h, ?Presupuesto $p, int $totalDirecto, int $totalGasto): void
    {
        $f = $totalDirecto + 2;
        [$cd, $gg, $uti, $otros, $sub, $igv] = range($f, $f + 5);
        $porcentaje = $p?->utilidad_porcentaje === null ? null : (float) bcdiv($p->utilidad_porcentaje, '100', 6);
        $filas = [
            ['COS', 'COSTO DIRECTO', null, "=I$totalDirecto"],
            ['GG', 'GASTO GENERAL', "=IF(H$cd=0,0,H$gg/H$cd)", "='GASTO GENERAL'!I$totalGasto"],
            ['UTI', 'UTILIDAD', $porcentaje, "=ROUND(H$cd*G$uti,2)"],
            ['OTROS', 'OTROS', null, (float) ($p?->otros_costos ?? 0)],
            ['SUB', 'SUBTOTAL', null, "=SUM(H$cd:H$otros)"],
            ['IGV', 'IGV', 0.18, "=ROUND(H$sub*G$igv,2)"],
            ['TOT', 'TOTAL '.($p ? Presupuesto::MONEDAS[$p->moneda] : ''), null, "=H$sub+H$igv"],
        ];
        foreach ($filas as $i => [$codigo, $texto, $por, $monto]) {
            $n = $f + $i;
            $h->setCellValue("A$n", $codigo)->setCellValue("B$n", trim($texto))->setCellValue("G$n", $por)->setCellValue("H$n", $monto);
        }
        $ultima = $f + 6;
        $h->getStyle("A$f:H$ultima")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        $h->getStyle("G$f:G$ultima")->getNumberFormat()->setFormatCode('0.00##%');
        $h->getStyle("H$f:H$ultima")->getNumberFormat()->setFormatCode('#,##0.00');
        foreach ([$sub, $ultima] as $n) {
            $h->getStyle("A$n:H$n")->getFont()->setBold(true);
        }
    }
}
