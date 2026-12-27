<?php

namespace App\Services;

use App\Models\Apu;
use App\Models\Presupuesto;
use App\Models\PresupuestoPartida;
use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Escribe la hoja «APU» con el modelo de Control de proyecto: un bloque por
 * partida, a la izquierda por unidad y a la derecha por el metrado total.
 * Lleva fórmulas (las mismas reglas de Apu::calcular), así que se puede
 * cambiar en Excel y volver a subir con «Subir APUs desde Excel».
 */
class ApusHoja
{
    private const AMBAR = 'FFC000';

    private const CELESTE = '00B0F0';

    private const AZUL = '002060';

    private const NARANJA = 'E46C0A';

    /** Título de la cantidad total (derecha) de cada sección. */
    private const TOTALES = [
        'mano_obra' => 'CANTIDAD DE HH',
        'material' => 'CANTIDAD DE INSUMOS',
        'herramienta' => 'CANTIDAD DE HERRAMIENTAS',
        'equipo' => 'CANTIDAD DE EQUIPOS',
        'subcontrato' => 'CANTIDAD DE SUBCONTRATOS',
    ];

    /** Celda con las horas de la jornada, que usan las fórmulas. */
    private const JORNADA = '$C$4';

    /** Estilo de cada celda (celda => estilo). Se aplican al final, una vez cada estilo distinto: aplicarlos rango por rango es muy lento. */
    private array $estilos = [];

    private function __construct(private readonly Worksheet $hoja) {}

    /** @param  Collection<int, PresupuestoPartida>  $partidas  con apu.recursos */
    public static function libro(Presupuesto $presupuesto, Collection $partidas): Spreadsheet
    {
        $libro = new Spreadsheet;
        $hoja = $libro->getActiveSheet();
        $hoja->setTitle('APU');
        foreach (['A' => 4, 'B' => 48, 'C' => 14, 'D' => 14, 'E' => 14, 'F' => 14, 'G' => 14, 'H' => 30, 'I' => 14, 'J' => 16] as $c => $ancho) {
            $hoja->getColumnDimension($c)->setWidth($ancho);
        }
        $hoja->setCellValue('B2', 'ANALISIS DE PRECIOS UNITARIOS');
        $hoja->getStyle('B2')->getFont()->setBold(true)->setSize(14);
        self::texto($hoja, 'B3', trim($presupuesto->codigo.' '.$presupuesto->nombre));
        $hoja->setCellValue('B4', 'JORNADA (HORAS POR DIA)');
        $hoja->setCellValue('C4', (float) $presupuesto->jornada);
        $hoja->getStyle('B4:C4')->getFont()->setBold(true);

        $escribe = new self($hoja);
        $f = 7;
        $simbolo = Presupuesto::MONEDAS[$presupuesto->moneda] ?? '';
        foreach ($partidas as $partida) {
            $f = $escribe->bloque($f, $partida, $simbolo) + 2;
        }
        $escribe->aplicarEstilos();

        return $libro;
    }

    /** Escribe un APU desde la fila $f y devuelve su última fila. */
    private function bloque(int $f, PresupuestoPartida $partida, string $simbolo): int
    {
        $hoja = $this->hoja;
        $apu = $partida->apu;
        [$inicio, $metrado, $rendimiento] = [$f, '$E$'.($f + 2), $f + 8];

        // Datos de la partida.
        foreach (['NUMERO DE PARTIDA', 'NOMBRE DE LA PARTIDA', 'METAS QUE CUMPLIR', '', 'PRECIO UNITARIO'] as $i => $t) {
            $hoja->setCellValue('B'.($f + $i), $t);
        }
        self::texto($hoja, "C$f", $partida->item);
        self::texto($hoja, 'C'.($f + 1), $partida->descripcion);
        $hoja->setCellValue('C'.($f + 2), 'CANTIDAD DE METRADO FINAL');
        $hoja->setCellValue('E'.($f + 2), (float) $partida->metrado);
        $hoja->setCellValue('C'.($f + 3), 'UNIDAD DE MEDIDA');
        self::texto($hoja, 'E'.($f + 3), (string) $partida->unidad);
        $hoja->setCellValue('H'.$f, 'SUB TOTAL DE PRESUPUESTO POR PARTIDA');
        $hoja->setCellValue("J$f", '=ROUND(C'.($f + 4).'*E'.($f + 2).',2)');
        foreach (["C$f:E$f", 'C'.($f + 1).':E'.($f + 1), 'B'.($f + 2).':B'.($f + 3), 'C'.($f + 2).':D'.($f + 2), 'C'.($f + 3).':D'.($f + 3), "H$f:I".($f + 2), "J$f:J".($f + 1)] as $u) {
            $hoja->mergeCells($u);
        }
        $this->fondo("B$f:B".($f + 4), self::AMBAR);
        $this->fondo("H$f:I".($f + 2), self::AZUL, 'FFFFFF');
        $this->fondo("J$f:J".($f + 1), self::NARANJA, 'FFFFFF');
        $this->estilo("B$f:J$f", ['font' => ['bold' => true]]);
        $this->estilo("H$f:J".($f + 2), ['alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true]]);
        $this->estilo('C'.($f + 1), ['alignment' => ['wrapText' => true, 'vertical' => Alignment::VERTICAL_CENTER]]);
        if (mb_strlen($partida->descripcion) > 42) { // las celdas unidas no crecen solas
            $hoja->getRowDimension($f + 1)->setRowHeight(15 * (int) ceil(mb_strlen($partida->descripcion) / 42));
        }

        // Rendimiento.
        $r = $f + 5;
        $hoja->setCellValue("B$r", 'RENDIMIENTO POR PARTIDA')->setCellValue('B'.($r + 1), 'UNIDAD DE MEDIDA')->setCellValue('C'.($r + 1), 'COMPONENTES')
            ->setCellValue('C'.($r + 2), 'MO')->setCellValue('D'.($r + 2), 'EQ');
        $hoja->mergeCells("B$r:D$r")->mergeCells('B'.($r + 1).':B'.($r + 2))->mergeCells('C'.($r + 1).':D'.($r + 1));
        $this->fondo("B$r:D$r", self::CELESTE);
        $this->fondo('C'.($r + 1).':D'.($r + 1), self::CELESTE);
        $this->fondo('C'.($r + 2).':D'.($r + 2), self::AMBAR);
        self::texto($hoja, "B$rendimiento", (string) $apu->rendimiento_unidad);
        foreach (['C' => $apu->rendimiento_mo, 'D' => $apu->rendimiento_eq] as $c => $v) {
            if ($v !== null) {
                $hoja->setCellValue($c.$rendimiento, (float) $v);
            }
        }

        // Dónde quedará la mano de obra: la necesitan los recursos en «%MO», también los que van antes.
        $f = $rendimiento;
        $porTipo = $apu->recursos->groupBy('tipo');
        $filasMo = [];
        foreach (($porTipo['mano_obra'] ?? collect())->values() as $i => $x) {
            if (! Apu::esPorcentaje($x->unidad)) {
                $filasMo[] = 'G'.($rendimiento + 3 + $i);
            }
        }
        $manoObra = self::suma($filasMo);

        $parciales = [];
        $n = 0;
        foreach (Apu::TIPOS as $tipo => $titulo) {
            $conCuadrilla = in_array($tipo, ['mano_obra', 'equipo'], true);
            [$cCantidad, $cPrecio, $cParcial] = $conCuadrilla ? ['E', 'F', 'G'] : ['D', 'E', 'F'];
            $f++;
            $n++;
            $hoja->setCellValue("B$f", "$n. $titulo")->mergeCells("B$f:G$f");
            $this->fondo("B$f:G$f", self::CELESTE);
            $this->estilo("B$f", ['font' => ['bold' => true]]);
            $f++;
            $hoja->fromArray($conCuadrilla
                ? ['DESCRIPCION', 'U.M', 'CUADRILLA', 'CANTIDAD', 'PRECIO', 'PARCIAL', self::TOTALES[$tipo], "PRECIO $simbolo", "PARCIAL $simbolo"]
                : ['DESCRIPCION', 'U.M', 'CANTIDAD', 'PRECIO', 'PARCIAL', null, self::TOTALES[$tipo], "PRECIO $simbolo", "PARCIAL $simbolo"], null, "B$f");
            $this->fondo("B$f:J$f", self::AMBAR, 'FFFFFF');
            if (! $conCuadrilla) {
                $hoja->mergeCells("F$f:G$f");
            }
            $recursos = $porTipo[$tipo] ?? collect();
            if ($recursos->isEmpty()) {
                $f++; // un renglón en blanco para llenarlo a mano
            }
            foreach ($recursos as $x) {
                $f++;
                $porciento = Apu::esPorcentaje($x->unidad);
                $celdaRendimiento = ($tipo === 'mano_obra' ? 'C' : 'D').$rendimiento;
                self::texto($hoja, "B$f", $x->descripcion);
                self::texto($hoja, "C$f", $x->unidad);
                if ($conCuadrilla && $x->cuadrilla !== null) {
                    $hoja->setCellValue("D$f", (float) $x->cuadrilla);
                }
                $calculada = Apu::porCuadrilla($x->only(['tipo', 'unidad', 'cuadrilla']), $tipo === 'mano_obra' ? $apu->rendimiento_mo : $apu->rendimiento_eq);
                $hoja->setCellValue($cCantidad.$f, $calculada ? "=ROUND(D$f*".self::JORNADA."/$celdaRendimiento,8)" : (float) $x->cantidad);
                $hoja->setCellValue($cPrecio.$f, $porciento ? $manoObra : (float) $x->precio);
                $hoja->setCellValue($cParcial.$f, "=ROUND($cCantidad$f*$cPrecio$f,6)");
                $hoja->setCellValue("H$f", "=$cCantidad$f*$metrado")->setCellValue("I$f", "=$cPrecio$f")->setCellValue("J$f", "=H$f*I$f");
                $this->formato($cCantidad.$f, $porciento ? '0.00%' : '#,##0.0000');
                $this->formato("$cPrecio$f:$cParcial$f", '#,##0.00##');
                $this->formato("H$f", '#,##0.00##');
                $this->formato("I$f", '#,##0.00##');
                $this->formato("J$f", '#,##0.00');
                if (! $conCuadrilla) {
                    $hoja->mergeCells("F$f:G$f");
                }
                $parciales[] = $cParcial.$f;
            }
        }
        $hoja->setCellValue('C'.($inicio + 4), '=ROUND('.substr(self::suma($parciales), 1).',4)');
        $this->formato('C'.($inicio + 4), '#,##0.00##');
        $this->formato('E'.($inicio + 2), '#,##0.00##');
        $this->formato("J$inicio", '#,##0.00');
        $this->estilo("C$inicio:E".($rendimiento), ['alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER]]);
        $this->bordes("B$inicio:E".($inicio + 4));
        $this->bordes('B'.($inicio + 5).":D$rendimiento");
        $this->bordes('B'.($rendimiento + 1).":J$f");
        foreach (['top' => "B$inicio:J$inicio", 'bottom' => "B$f:J$f", 'left' => "B$inicio:B$f", 'right' => "J$inicio:J$f"] as $lado => $rango) {
            $this->estilo($rango, ['borders' => [$lado => ['borderStyle' => Border::BORDER_MEDIUM]]]);
        }

        return $f;
    }

    /** «=SUM(G18:G20)» de celdas de varias columnas: suma por tramos seguidos. */
    private static function suma(array $celdas): string
    {
        $tramos = [];
        foreach ($celdas as $c) {
            [$col, $fila] = [$c[0], (int) substr($c, 1)];
            $u = count($tramos) - 1;
            if ($u >= 0 && $tramos[$u][0] === $col && $tramos[$u][2] === $fila - 1) {
                $tramos[$u][2] = $fila;
            } else {
                $tramos[] = [$col, $fila, $fila];
            }
        }

        return $tramos ? '='.implode('+', array_map(fn ($t) => "SUM($t[0]$t[1]:$t[0]$t[2])", $tramos)) : '=0';
    }

    /** Texto tal cual: lo que empieza con «=» no se vuelve fórmula. */
    private static function texto(Worksheet $hoja, string $celda, string $valor): void
    {
        $hoja->setCellValueExplicit($celda, $valor, DataType::TYPE_STRING);
    }

    private function fondo(string $rango, string $fondo, string $letra = '000000'): void
    {
        $this->estilo($rango, ['fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $fondo]], 'font' => ['color' => ['rgb' => $letra]]]);
    }

    private function formato(string $rango, string $formato): void
    {
        $this->estilo($rango, ['numberFormat' => ['formatCode' => $formato]]);
    }

    private function bordes(string $rango): void
    {
        $fino = ['borderStyle' => Border::BORDER_THIN];
        $this->estilo($rango, ['borders' => ['top' => $fino, 'bottom' => $fino, 'left' => $fino, 'right' => $fino]]);
    }

    /** Agrega ese estilo a las celdas del rango (columnas de una letra: «B7:J9»). */
    private function estilo(string $rango, array $estilo): void
    {
        [$desde, $hasta] = explode(':', $rango.':'.$rango);
        for ($f = (int) substr($desde, 1); $f <= (int) substr($hasta, 1); $f++) {
            foreach (range($desde[0], $hasta[0]) as $c) {
                $this->estilos[$c.$f] = array_replace_recursive($this->estilos[$c.$f] ?? [], $estilo);
            }
        }
    }

    private function aplicarEstilos(): void
    {
        $indices = [];
        foreach ($this->estilos as $celda => $estilo) {
            $clave = serialize($estilo);
            if (! isset($indices[$clave])) {
                $this->hoja->getStyle($celda)->applyFromArray($estilo);
                $indices[$clave] = $this->hoja->getCell($celda)->getXfIndex();
            }
            $this->hoja->getCell($celda)->setXfIndex($indices[$clave]);
        }
    }
}
