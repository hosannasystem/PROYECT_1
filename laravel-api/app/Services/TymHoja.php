<?php

namespace App\Services;

use App\Models\Presupuesto;
use App\Models\PresupuestoGasto;
use App\Models\PresupuestoPartida;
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
 * total) y «GASTO GENERAL». TymExcel lo puede volver a leer. Con la base fijada
 * lleva también las dos modificatorias: el base contra el editado.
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
        if ($p?->base_fijada_en) {
            self::modificatorias($libro, $p);
        }
        $libro->setActiveSheetIndex(0);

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
        self::cabecera($h, 'A1:I1', '002060');
        $hijas = [];
        foreach ($filas->values()->filter(fn ($x) => $x->valoriza ?? true) as $i => $x) {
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
                $h->setCellValue("I$f", isset($hijas[$x->item]) ? GastosHoja::suma($hijas[$x->item]) : 0);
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

    private static function cabecera(Worksheet $h, string $rango, string $color): void
    {
        $h->getStyle($rango)->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $color]],
        ]);
    }

    private static function modificatorias(Spreadsheet $libro, Presupuesto $p): void
    {
        $campos = ['descripcion', 'unidad', 'cantidad', 'horas', 'meses', 'precio', 'parcial'];
        $cambios = $p->cambios()->orderBy('id')->get(['presupuesto_partida_id', 'motivo', 'documento'])->keyBy('presupuesto_partida_id');
        $filas = $p->partidas()->get()->map(fn (PresupuestoPartida $x) => [
            'item' => $x->item, 'es_titulo' => $x->es_titulo, 'valoriza' => $x->valoriza, 'cambio' => $cambios[$x->id] ?? null, 'ahora' => array_map(fn ($c) => $x->{$c}, $campos),
            'base' => $x->base_descripcion === null ? null : array_map(fn ($c) => $x->{"base_$c"}, $campos),
        ]);
        self::modificatoria($libro->createSheet()->setTitle('MODIFICATORIA CD'), $filas, 'HH / HM', $p->base_total, $p->total);

        $campos = ['descripcion', 'unidad', 'cantidad', 'incidencia', 'duracion', 'precio', 'parcial'];
        $cambios = $p->cambiosGastos()->orderBy('id')->get(['presupuesto_gasto_id', 'motivo', 'documento'])->keyBy('presupuesto_gasto_id');
        $filas = $p->gastos()->get()->map(fn (PresupuestoGasto $x) => [
            'item' => $x->item, 'es_titulo' => $x->es_titulo, 'valoriza' => true, 'cambio' => $cambios[$x->id] ?? null, 'ahora' => array_map(fn ($c) => $x->{$c}, $campos),
            'base' => $x->base === null ? null : array_map(fn ($c) => $x->base[$c], $campos),
        ]);
        self::modificatoria($libro->createSheet()->setTitle('MODIFICATORIA GG'), $filas, 'DIAS', $p->gastos_base['gastos_total'] ?? '0', $p->gastos_total ?? '0');
    }

    /** A la izquierda el base (B a H) y a la derecha el editado (I a O), con motivo, documento y si se valoriza. */
    private static function modificatoria(Worksheet $h, Collection $filas, string $horas, string $base, string $total): void
    {
        $h->setCellValue('A1', 'PRESUPUESTO BASE')->mergeCells('A1:H1')->setCellValue('I1', 'EDITADO')->mergeCells('I1:R1');
        $titulos = ['DESCRIPCION', 'U.M.', 'CANTIDAD', $horas, 'MESES', 'PRECIO', 'SUBTOTAL'];
        $h->fromArray(['ITEM', ...$titulos, ...$titulos, 'MOTIVO', 'DOC. REFERENCIA', 'VALORIZA'], null, 'A2');
        self::cabecera($h, 'A1:H2', '002060');
        self::cabecera($h, 'I1:R2', '0070C0');
        $f = 2;
        foreach ($filas as $x) {
            $f++;
            $h->setCellValueExplicit("A$f", $x['item'], DataType::TYPE_STRING);
            foreach ([['B', $x['base'] ?? ['(nuevo)']], ['I', $x['ahora']]] as [$desde, $valores]) {
                foreach ($valores as $i => $v) {
                    if ($v !== null) {
                        $h->setCellValueExplicit(chr(ord($desde) + $i).$f, $v, $i < 2 ? DataType::TYPE_STRING : DataType::TYPE_NUMERIC);
                    }
                }
            }
            foreach (['P' => $x['cambio']?->motivo, 'Q' => $x['cambio']?->documento, 'R' => $x['es_titulo'] ? null : ($x['valoriza'] ? 'SI' : 'NO')] as $c => $v) {
                if ($v !== null) {
                    $h->setCellValueExplicit($c.$f, $v, DataType::TYPE_STRING);
                }
            }
            if ($x['es_titulo']) {
                $h->getStyle("A$f:R$f")->getFont()->setBold(true);
            } elseif (! $x['valoriza']) {
                $h->getStyle("I$f:R$f")->getFont()->getColor()->setRGB('808080');
            }
        }
        $f++;
        $h->setCellValue("B$f", 'TOTAL')->setCellValue("H$f", (float) $base)->setCellValue("O$f", (float) $total);
        $h->getStyle("A$f:R$f")->getFont()->setBold(true);
        foreach (['D3:G', 'K3:N'] as $r) {
            $h->getStyle($r.$f)->getNumberFormat()->setFormatCode('#,##0.00##');
        }
        foreach (['H3:H', 'O3:O'] as $r) {
            $h->getStyle($r.$f)->getNumberFormat()->setFormatCode('#,##0.00');
        }
        $h->getStyle("A1:R$f")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        foreach (range('A', 'R') as $c) {
            $h->getColumnDimension($c)->setWidth(['A' => 10, 'B' => 45, 'C' => 14, 'H' => 15, 'I' => 45, 'J' => 14, 'O' => 15, 'P' => 40, 'Q' => 18][$c] ?? 12);
        }
        $h->freezePane('B3');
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
