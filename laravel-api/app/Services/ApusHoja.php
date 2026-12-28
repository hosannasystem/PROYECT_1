<?php

namespace App\Services;

use App\Models\Apu;
use App\Models\ApuRecurso;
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

    /** Celdas que llena la persona, en el modelo. */
    private const AMARILLO = 'FFFFCC';

    /** Renglones en blanco de cada sección, en el modelo. */
    private const RENGLONES = ['mano_obra' => 4, 'material' => 6, 'herramienta' => 2, 'equipo' => 3, 'subcontrato' => 2];

    /** Unidades en las que la cantidad sale de la cuadrilla (las de Apu::enHoras), para buscarlas en una fórmula. */
    private const EN_HORAS = '|HH|HM|HE|H|HR|HORA|HORAS|';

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
        self::llenar($libro->getActiveSheet(), $presupuesto, $partidas, false);

        return $libro;
    }

    /**
     * El modelo para llenar: un cuadro por partida, con sus datos ya puestos y
     * renglones en blanco (en amarillo) en cada sección; los APUs que ya existen
     * salen llenos. La segunda hoja es un ejemplo: no se llama «APU», así que al
     * subir el archivo no se lee.
     *
     * @param  Collection<int, PresupuestoPartida>  $partidas  con apu.recursos
     */
    public static function modelo(Presupuesto $presupuesto, Collection $partidas): Spreadsheet
    {
        $libro = new Spreadsheet;
        self::llenar($libro->getActiveSheet(), $presupuesto, $partidas, true);
        self::texto($libro->getActiveSheet(), 'B5', 'Llena solo las celdas amarillas: lo demás se calcula solo. Lo que no uses, déjalo vacío. No cambies el número de partida. En la hoja «Ejemplo» hay uno ya lleno.');

        $ejemplo = $libro->createSheet();
        self::llenar($ejemplo, $presupuesto, collect([self::partidaEjemplo((string) $presupuesto->jornada)]), false, 'Ejemplo');
        self::texto($ejemplo, 'B2', 'EJEMPLO DE UN APU LLENO');
        self::texto($ejemplo, 'B3', 'Es solo una guía, con precios inventados: esta hoja no se sube al sistema.');
        self::texto($ejemplo, 'B5', 'Mano de obra y equipos en horas (HH, HM): escribe la cuadrilla y la cantidad sale sola. Materiales: la cantidad para UNA unidad de la partida. Herramientas: unidad %MO y cantidad 3%.');
        foreach ([$libro->getSheet(0), $ejemplo] as $h) {
            $h->mergeCells('B5:J5');
            $h->getStyle('B5')->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_CENTER);
            $h->getStyle('B5')->getFont()->setBold(true)->getColor()->setRGB('C00000');
            $h->getRowDimension(5)->setRowHeight(32);
        }
        $libro->setActiveSheetIndex(0);

        return $libro;
    }

    private static function partidaEjemplo(string $jornada): PresupuestoPartida
    {
        $recurso = fn (string $tipo, string $descripcion, string $unidad, ?string $cuadrilla, ?string $cantidad, ?string $precio) => compact('tipo', 'descripcion', 'unidad', 'cuadrilla', 'cantidad', 'precio');
        $calculado = Apu::calcular([
            $recurso('mano_obra', 'OPERARIO', 'HH', '2', null, '25'),
            $recurso('mano_obra', 'PEON', 'HH', '6', null, '18'),
            $recurso('material', 'CEMENTO PORTLAND TIPO I', 'BLS', null, '8.5', '28'),
            $recurso('material', 'ARENA GRUESA', 'M3', null, '0.5', '60'),
            $recurso('material', 'PIEDRA CHANCADA 1/2"', 'M3', null, '0.8', '75'),
            $recurso('herramienta', 'HERRAMIENTAS MANUALES', '%MO', null, '0.03', null),
            $recurso('equipo', 'MEZCLADORA DE CONCRETO', 'HM', '1', null, '15'),
            $recurso('subcontrato', 'ENSAYO DE PROBETAS', 'UND', null, '0.1', '30'),
        ], '12', '12', $jornada);
        $apu = (new Apu)->forceFill(['rendimiento_unidad' => 'm3/DIA', 'rendimiento_mo' => '12', 'rendimiento_eq' => '12', 'precio' => $calculado['precio']]);
        $apu->setRelation('recursos', collect($calculado['recursos'])->map(fn ($r) => (new ApuRecurso)->forceFill($r)));

        return (new PresupuestoPartida)->forceFill(['item' => '1.01', 'descripcion' => "CONCRETO f'c=175 kg/cm2 EN VEREDAS", 'unidad' => 'm3', 'metrado' => '10'])->setRelation('apu', $apu);
    }

    /** @param  Collection<int, PresupuestoPartida>  $partidas */
    private static function llenar(Worksheet $hoja, Presupuesto $presupuesto, Collection $partidas, bool $paraLlenar, string $titulo = 'APU'): void
    {
        $hoja->setTitle($titulo);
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
            $f = $escribe->bloque($f, $partida, $simbolo, $paraLlenar) + 2;
        }
        $escribe->aplicarEstilos();
    }

    /** Escribe un APU desde la fila $f y devuelve su última fila. Con $paraLlenar agrega los renglones en blanco (y la partida puede no tener APU). */
    private function bloque(int $f, PresupuestoPartida $partida, string $simbolo, bool $paraLlenar = false): int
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
        self::texto($hoja, "B$rendimiento", (string) ($apu ? $apu->rendimiento_unidad : ($partida->unidad ? "$partida->unidad/DIA" : '')));
        if ($paraLlenar) {
            $this->fondo("B$rendimiento:D$rendimiento", self::AMARILLO);
        }
        foreach (['C' => $apu?->rendimiento_mo, 'D' => $apu?->rendimiento_eq] as $c => $v) {
            if ($v !== null) {
                $hoja->setCellValue($c.$rendimiento, (float) $v);
            }
        }

        // Dónde quedará la mano de obra: la necesitan los recursos en «%MO», también los que van antes.
        $f = $rendimiento;
        $porTipo = $apu?->recursos->groupBy('tipo') ?? collect();
        // Siempre queda al menos un renglón libre por sección.
        $libres = fn (string $tipo) => $paraLlenar ? max(1, self::RENGLONES[$tipo] - count($porTipo[$tipo] ?? [])) : 0;
        $filasMo = [];
        foreach (($porTipo['mano_obra'] ?? collect())->values() as $i => $x) {
            if (! Apu::esPorcentaje($x->unidad)) {
                $filasMo[] = 'G'.($rendimiento + 3 + $i);
            }
        }
        for ($i = 0; $i < $libres('mano_obra'); $i++) {
            $filasMo[] = 'G'.($rendimiento + 3 + count($porTipo['mano_obra'] ?? []) + $i);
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
            if ($recursos->isEmpty() && ! $paraLlenar) {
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
                $hoja->setCellValue($cPrecio.$f, $porciento ? $manoObra : ($x->detalle ? null : (float) $x->precio)); // sin precio = solo detalle
                $hoja->setCellValue($cParcial.$f, "=ROUND($cCantidad$f*$cPrecio$f,6)");
                $hoja->setCellValue("H$f", $x->detalle ? 0 : "=$cCantidad$f*$metrado")->setCellValue("I$f", "=$cPrecio$f")->setCellValue("J$f", "=H$f*I$f");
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
            for ($i = 0; $i < $libres($tipo); $i++) {
                $f++;
                $this->renglonLibre($f, $tipo, $metrado, ($tipo === 'mano_obra' ? '$C$' : '$D$').$rendimiento, substr($manoObra, 1));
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

    /** Un renglón en blanco del modelo: sus fórmulas no muestran nada hasta que se llena. */
    private function renglonLibre(int $f, string $tipo, string $metrado, string $rendimiento, string $manoObra): void
    {
        $hoja = $this->hoja;
        $conCuadrilla = in_array($tipo, ['mano_obra', 'equipo'], true);
        [$cantidad, $precio, $parcial] = $conCuadrilla ? ['E', 'F', 'G'] : ['D', 'E', 'F'];
        if ($conCuadrilla) {
            $hoja->setCellValue("E$f", "=IF(AND(N(D$f)>0,N($rendimiento)>0,ISNUMBER(SEARCH(\"|\"&TRIM(C$f)&\"|\",\"".self::EN_HORAS."\"))),ROUND(D$f*".self::JORNADA."/$rendimiento,8),\"\")");
        }
        if ($tipo !== 'mano_obra') { // «%MO»: su precio es la mano de obra de la partida
            $hoja->setCellValue($precio.$f, "=IF(LEFT(TRIM(C$f),1)=\"%\",$manoObra,\"\")");
        }
        $hoja->setCellValue($parcial.$f, "=IF(OR($cantidad$f=\"\",$precio$f=\"\"),\"\",ROUND($cantidad$f*$precio$f,6))");
        $hoja->setCellValue("H$f", "=IF($cantidad$f=\"\",\"\",$cantidad$f*$metrado)")
            ->setCellValue("I$f", "=IF($precio$f=\"\",\"\",$precio$f)")
            ->setCellValue("J$f", "=IF($parcial$f=\"\",\"\",H$f*I$f)");
        $this->fondo("B$f:$precio$f", self::AMARILLO);
        if ($tipo !== 'herramienta') { // sin formato, Excel muestra «3%» tal como se escribe
            $this->formato($cantidad.$f, '#,##0.0000');
        }
        $this->formato("$precio$f:$parcial$f", '#,##0.00##');
        $this->formato("H$f:I$f", '#,##0.00##');
        $this->formato("J$f", '#,##0.00');
        if (! $conCuadrilla) {
            $hoja->mergeCells("F$f:G$f");
        }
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
