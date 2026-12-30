<?php

namespace App\Services;

use App\Models\Apu;
use App\Models\Presupuesto;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Excel de «Insumos»: la hoja «INSUMOS POR PARTIDA» con el modelo de Control de
 * proyecto (el cuadro de arriba cambia con los filtros), «RESUMEN DE INSUMOS»,
 * con cada insumo una sola vez, y «PRESUPUESTADO Y COMPRADO». Es un reporte: no se vuelve a subir.
 */
class InsumosHoja
{
    private const GRIS = 'D9D9D9';

    /** Primera fila de datos de la hoja por partida. */
    private const INICIO = 10;

    public static function libro(Presupuesto $presupuesto): Spreadsheet
    {
        $datos = InsumosPartida::de($presupuesto);
        $libro = new Spreadsheet;
        self::porPartida($libro->getActiveSheet(), $datos);
        self::resumen($libro->createSheet(), $datos);
        self::compras($libro->createSheet(), ComprasInsumos::de($presupuesto));
        $libro->setActiveSheetIndex(0);

        return $libro;
    }

    private static function porPartida(Worksheet $hoja, array $datos): void
    {
        $hoja->setTitle('INSUMOS POR PARTIDA');
        $partidas = array_column($datos['partidas'], null, 'id');
        $simbolo = Presupuesto::MONEDAS[$datos['moneda']] ?? '';
        $titulos = self::INICIO - 1;
        $hoja->fromArray(['GRUPO DE PARTIDA', 'PARTIDA', 'NOMBRE DE LA PARTIDA', 'TIPO RECURSO', 'NOMBRE DE RECURSO', 'CANTIDAD', 'UNIDAD DE MEDIDA', 'CUADRILLAS DE PERSONAL', 'HH. POR CUADRILLA', "PRECIO $simbolo", "PARCIAL $simbolo", 'VALORIZA', 'A LA VISTA'], null, "A$titulos");
        $f = $titulos;
        $grises = [];
        foreach ($datos['insumos'] as $x) {
            $f++;
            $p = $partidas[$x['partida_id']];
            foreach (['A' => $p['grupo'], 'B' => $p['item'], 'C' => $p['descripcion'], 'D' => Apu::TIPOS[$x['tipo']] ?? $x['tipo'], 'E' => $x['recurso'], 'G' => $x['unidad'], 'L' => $p['valoriza'] ? 'SI' : 'NO'] as $c => $v) {
                self::texto($hoja, $c.$f, $v);
            }
            foreach (['F' => $x['cantidad'], 'H' => $x['cuadrilla'], 'I' => $x['horas_cuadrilla'], 'J' => $x['precio'], 'K' => $x['parcial']] as $c => $v) {
                self::numero($hoja, $c.$f, $v);
            }
            $hoja->setCellValue("M$f", "=SUBTOTAL(103,B$f)"); // 1 si el filtro la deja a la vista
            if (! $p['valoriza']) {
                $grises[] = $f;
            }
        }
        $i = self::INICIO;
        $r = fn (string $c) => "\${$c}\${$i}:\${$c}\${$f}";

        // Cuadro de arriba: solo lo que está a la vista y valoriza.
        $hoja->setCellValue('D2', 'RENDIMIENTO POR PARTIDA')->mergeCells('D2:E2')->setCellValue('G2', 'TIPO DE RECURSO')->mergeCells('G2:H2')->setCellValue('I2', "PARCIAL $simbolo");
        foreach (array_values(Apu::TIPOS) as $n => $t) {
            $k = $n + 3;
            $hoja->setCellValue("G$k", $t)->mergeCells("G$k:H$k")->setCellValue("I$k", "=SUMIFS({$r('K')},{$r('D')},G$k,{$r('L')},\"SI\",{$r('M')},1)");
        }
        $hoja->setCellValue('J2', 'SUBTOTAL')->setCellValue('K2', "=SUMIFS({$r('K')},{$r('L')},\"SI\",{$r('M')},1)")
            ->setCellValue('J3', 'TOTAL DE HH')->setCellValue('J4', 'TOTAL DE HM');
        foreach (['K3' => 'mano_obra', 'K4' => 'equipo'] as $celda => $tipo) {
            $unidades = array_unique(array_column(array_filter($datos['insumos'], fn (array $x) => $x['en_horas'] && $x['tipo'] === $tipo), 'unidad'));
            $sumas = array_map(fn (string $u) => "SUMIFS({$r('F')},{$r('D')},\"".Apu::TIPOS[$tipo]."\",{$r('G')},\"".str_replace('"', '""', $u)."\",{$r('L')},\"SI\",{$r('M')},1)", self::sinMayusculas($unidades));
            $hoja->setCellValue($celda, $sumas ? '='.implode('+', $sumas) : 0);
        }
        // Datos de la partida, si a la vista hay una sola. Salen de las columnas O a T.
        $lista = [];
        foreach ($datos['partidas'] as $n => $p) {
            $k = $i + $n;
            self::texto($hoja, "O$k", $p['item']);
            self::texto($hoja, "P$k", $p['rendimiento_unidad'] ?? '-');
            self::texto($hoja, "S$k", $p['unidad'] ?? '-');
            self::numero($hoja, "Q$k", $p['rendimiento_mo']);
            self::numero($hoja, "R$k", $p['rendimiento_eq']);
            self::numero($hoja, "T$k", $p['metrado']);
            $lista[] = $k;
        }
        $z = $lista ? end($lista) : $i;
        $hoja->setCellValue('C3', "=IFERROR(INDEX({$r('B')},MATCH(1,{$r('M')},0)),\"-\")")
            ->setCellValue('C4', "=IF(SUMPRODUCT(({$r('B')}=\$C\$3)*{$r('M')})=SUM({$r('M')}),\"UNA\",\"VARIAS\")")
            ->setCellValue('C2', '=IF(C4="UNA","PARTIDA "&C3,"VARIAS PARTIDAS: filtra una para ver sus datos")');
        foreach (['D3' => ['UNIDAD DE MEDIDA', 'P'], 'D4' => ['MANO DE OBRA', 'Q'], 'D5' => ['EQUIPO', 'R'], 'D6' => ['META QUE CUMPLIR', 'T'], 'D7' => ['UNIDAD DE LA PARTIDA', 'S']] as $celda => [$t, $c]) {
            $k = substr($celda, 1);
            $hoja->setCellValue($celda, $t)->setCellValue("E$k", "=IF(C4=\"UNA\",IFERROR(INDEX(\${$c}\${$i}:\${$c}\${$z},MATCH(C3,\$O\${$i}:\$O\${$z},0)),\"-\"),\"VARIAS\")");
            $hoja->getStyle("E$k")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        }

        self::titulo($hoja, "A$titulos:L$titulos");
        self::titulo($hoja, 'D2:E2');
        self::titulo($hoja, 'G2:I2');
        self::titulo($hoja, 'J2:J4');
        self::bordes($hoja, "A$titulos:L$f");
        self::bordes($hoja, 'D2:E7');
        self::bordes($hoja, 'G2:I7');
        self::bordes($hoja, 'J2:K4');
        $hoja->getStyle('C2')->getFont()->setBold(true)->getColor()->setRGB('002060');
        $hoja->getStyle('C2')->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_TOP);
        $hoja->getStyle('C3:C4')->getFont()->getColor()->setRGB('FFFFFF');
        $hoja->getStyle('K2:K4')->getFont()->setBold(true);
        $hoja->getStyle('I3:I7')->getNumberFormat()->setFormatCode('#,##0.00');
        $hoja->getStyle('K2:K4')->getNumberFormat()->setFormatCode('#,##0.00');
        $hoja->getStyle('E4:E6')->getNumberFormat()->setFormatCode('#,##0.00##');
        foreach (['F' => '#,##0.00##', 'H' => '#,##0.00##', 'I' => '#,##0.00', 'J' => '#,##0.00##', 'K' => '#,##0.00'] as $c => $formato) {
            $hoja->getStyle("$c$i:$c$f")->getNumberFormat()->setFormatCode($formato);
        }
        foreach ($grises as $n) {
            $hoja->getStyle("A$n:L$n")->getFont()->setItalic(true)->getColor()->setRGB('808080');
        }
        self::anchos($hoja, ['A' => 30, 'B' => 13, 'C' => 40, 'D' => 26, 'E' => 34, 'F' => 13, 'G' => 13, 'H' => 14, 'I' => 14, 'J' => 14, 'K' => 15, 'L' => 11]);
        foreach (['M', 'O', 'P', 'Q', 'R', 'S', 'T'] as $c) {
            $hoja->getColumnDimension($c)->setVisible(false);
        }
        $hoja->setAutoFilter("A$titulos:L$f");
        $hoja->freezePane("A$i");
    }

    private static function resumen(Worksheet $hoja, array $datos): void
    {
        $hoja->setTitle('RESUMEN DE INSUMOS');
        $items = array_column($datos['partidas'], 'item', 'id');
        $simbolo = Presupuesto::MONEDAS[$datos['moneda']] ?? '';
        $hoja->setCellValue('A1', 'RESUMEN DE INSUMOS: cada insumo una sola vez, sumando todas las partidas que valorizan');
        $hoja->getStyle('A1')->getFont()->setBold(true)->setSize(13);
        $hoja->fromArray(['TIPO RECURSO', 'NOMBRE DE RECURSO', 'UNIDAD DE MEDIDA', 'CANTIDAD TOTAL', "PRECIO PROMEDIO $simbolo", 'PRECIO MENOR', 'PRECIO MAYOR', "PARCIAL $simbolo", 'PARTIDAS', 'AVISO'], null, 'A4');
        $f = 4;
        $avisos = [];
        foreach ($datos['resumen'] as $x) {
            $f++;
            $aviso = array_filter([$x['precios_distintos'] ? 'Precios distintos entre partidas' : null, $x['otras_unidades'] ? 'También está en '.implode(', ', $x['otras_unidades']).': no se puede sumar' : null]);
            $suyas = array_values(array_unique(array_map(fn (array $p) => $items[$p['partida_id']], $x['partidas'])));
            foreach (['A' => Apu::TIPOS[$x['tipo']] ?? $x['tipo'], 'B' => $x['recurso'], 'C' => $x['unidad'], 'I' => mb_substr(implode(', ', $suyas), 0, 32000), 'J' => implode('. ', $aviso) ?: null] as $c => $v) {
                self::texto($hoja, $c.$f, $v);
            }
            foreach (['D' => $x['cantidad'], 'E' => $x['precio'], 'F' => $x['precio_minimo'], 'G' => $x['precio_maximo'], 'H' => $x['parcial']] as $c => $v) {
                self::numero($hoja, $c.$f, $v);
            }
            if ($aviso) {
                $avisos[] = $f;
            }
        }
        $u = max($f, 5);
        $hoja->setCellValue('G2', 'SUBTOTAL')->setCellValue('H2', "=SUBTOTAL(109,H5:H$u)");
        self::titulo($hoja, 'A4:J4');
        self::titulo($hoja, 'G2');
        self::bordes($hoja, "A4:J$f");
        self::bordes($hoja, 'G2:H2');
        $hoja->getStyle('H2')->getFont()->setBold(true);
        foreach (['D' => '#,##0.00##', 'E' => '#,##0.00##', 'F' => '#,##0.00', 'G' => '#,##0.00', 'H' => '#,##0.00'] as $c => $formato) {
            $hoja->getStyle("{$c}5:$c$u")->getNumberFormat()->setFormatCode($formato);
        }
        $hoja->getStyle('H2')->getNumberFormat()->setFormatCode('#,##0.00');
        $hoja->getStyle("I5:J$u")->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_TOP);
        foreach ($avisos as $n) {
            $hoja->getStyle("J$n")->getFont()->getColor()->setRGB('C00000');
        }
        self::anchos($hoja, ['A' => 26, 'B' => 42, 'C' => 13, 'D' => 15, 'E' => 14, 'F' => 12, 'G' => 12, 'H' => 16, 'I' => 50, 'J' => 38]);
        $hoja->setAutoFilter("A4:J$u");
        $hoja->freezePane('A5');
    }

    private static function compras(Worksheet $hoja, array $datos): void
    {
        $hoja->setTitle('PRESUPUESTADO Y COMPRADO');
        $hoja->setCellValue('A1', 'MATERIALES: lo presupuestado en los APUs contra lo pedido y lo comprado, en la unidad del APU')
            ->setCellValue('A2', 'Cuenta lo pedido con «Elegir por partida». Comprado = con orden aprobada o enviada al proveedor.');
        $hoja->getStyle('A1')->getFont()->setBold(true)->setSize(13);
        $hoja->fromArray(['MATERIAL', 'UNIDAD DE MEDIDA', 'CANTIDAD PRESUPUESTADA', 'CANTIDAD PEDIDA', 'COMPRADO', 'FALTA PEDIR', 'PEDIDO SIN COMPRAR', 'ESTADO'], null, 'A4');
        $f = 4;
        foreach ($datos['filas'] as $x) {
            $f++;
            foreach (['A' => $x['insumo'], 'B' => $x['unidad'], 'H' => ComprasInsumos::ESTADOS[$x['estado']]] as $c => $v) {
                self::texto($hoja, $c.$f, $v);
            }
            foreach (['C' => 'previsto', 'D' => 'pedido', 'E' => 'comprado', 'F' => 'falta_pedir', 'G' => 'falta_comprar'] as $c => $campo) {
                self::numero($hoja, $c.$f, $x[$campo]);
            }
            if ($x['estado'] === 'pasa') {
                $hoja->getStyle("H$f")->getFont()->setBold(true)->getColor()->setRGB('C00000');
            }
        }
        self::titulo($hoja, 'A4:H4');
        self::bordes($hoja, "A4:H$f");
        $hoja->getStyle('C5:G'.max($f, 5))->getNumberFormat()->setFormatCode('#,##0.00##');
        $hoja->setAutoFilter('A4:H'.max($f, 5));
        $hoja->freezePane('A5');
        self::anchos($hoja, ['A' => 46, 'B' => 14, 'C' => 18, 'D' => 14, 'E' => 14, 'F' => 14, 'G' => 16, 'H' => 24]);
    }

    /** Unidades que Excel no distingue (HH y hh): una sola, para no sumar dos veces. */
    private static function sinMayusculas(array $unidades): array
    {
        return array_values(array_combine(array_map(mb_strtoupper(...), $unidades), $unidades));
    }

    private static function texto(Worksheet $hoja, string $celda, ?string $v): void
    {
        if ($v !== null && $v !== '') {
            $hoja->setCellValueExplicit($celda, $v, DataType::TYPE_STRING);
        }
    }

    private static function numero(Worksheet $hoja, string $celda, ?string $v): void
    {
        if ($v !== null) {
            $hoja->setCellValue($celda, (float) $v);
        }
    }

    private static function titulo(Worksheet $hoja, string $rango): void
    {
        $hoja->getStyle($rango)->applyFromArray([
            'font' => ['bold' => true],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => self::GRIS]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
        ]);
    }

    private static function bordes(Worksheet $hoja, string $rango): void
    {
        $hoja->getStyle($rango)->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
    }

    private static function anchos(Worksheet $hoja, array $anchos): void
    {
        foreach ($anchos as $c => $ancho) {
            $hoja->getColumnDimension($c)->setWidth($ancho);
        }
    }
}
