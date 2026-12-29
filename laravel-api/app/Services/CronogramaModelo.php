<?php

namespace App\Services;

use App\Models\Presupuesto;
use App\Models\Proyecto;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Conditional;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * El Excel en blanco para llenar el cronograma: las partidas del presupuesto y
 * una columna por semana o por mes. Tiene el formato que lee CronogramaExcel.
 */
class CronogramaModelo
{
    public const PERIODOS_MAXIMO = 70;

    private const TITULOS = ['ITEM' => 14, 'DESCRIPCION' => 60, 'UND' => 7, 'METRADO' => 12, 'P.U.' => 12, 'PARCIAL' => 15, 'FALTA REPARTIR' => 15];

    private const FILA_TITULOS = 6;

    /** Semanas de 7 días desde el inicio, o meses de calendario; el último se corta en la fecha de fin. @return list<array{0: CarbonImmutable, 1: CarbonImmutable}> */
    public static function periodos(string $tipo, string $desde, string $hasta): array
    {
        [$dia, $fin] = [CarbonImmutable::parse($desde)->startOfDay(), CarbonImmutable::parse($hasta)->startOfDay()];
        $periodos = [];
        while ($dia <= $fin) {
            if (count($periodos) === self::PERIODOS_MAXIMO) {
                throw ValidationException::withMessages(['hasta' => ['Salen más de '.self::PERIODOS_MAXIMO.' columnas. '.($tipo === 'semana' ? 'Elige «Por mes» o revisa las fechas.' : 'Revisa las fechas.')]]);
            }
            $ultimo = $tipo === 'mes' ? $dia->endOfMonth()->startOfDay() : $dia->addDays(6);
            $periodos[] = [$dia, $ultimo > $fin ? $fin : $ultimo];
            $dia = $ultimo->addDay();
        }

        return $periodos;
    }

    /** @return string el contenido del .xlsx */
    public static function excel(Proyecto $proyecto, Presupuesto $presupuesto, string $tipo, string $desde, string $hasta): string
    {
        $periodos = self::periodos($tipo, $desde, $hasta);
        $fijas = count(self::TITULOS);
        $letra = fn (int $c) => Coordinate::stringFromColumnIndex($c);
        [$primera, $ultima] = [$letra($fijas + 1), $letra($fijas + count($periodos))];
        $moneda = $presupuesto->moneda === 'USD' ? 'US$' : 'S/';

        $libro = new Spreadsheet;
        $libro->getDefaultStyle()->getFont()->setName('Cambria')->setSize(10);
        $h = $libro->getActiveSheet()->setTitle('CRONOGRAMA');
        foreach ([
            'CRONOGRAMA VALORIZADO DE OBRA',
            "OBRA: {$proyecto->codigo} — {$proyecto->nombre}",
            "Llena solo las celdas amarillas: cuánto dinero ($moneda) de cada partida se hará en cada ".($tipo === 'mes' ? 'mes' : 'semana').'. Si no se trabaja, déjala vacía.',
            '«FALTA REPARTIR» debe quedar en 0.00 en todas las partidas. No cambies los ítems ni las descripciones.',
        ] as $i => $texto) {
            $h->setCellValueExplicit('A'.($i + 1), $texto, DataType::TYPE_STRING);
        }
        $h->getStyle('A1:A2')->getFont()->setBold(true);
        $h->getStyle('A1')->getFont()->setSize(14);

        $t = self::FILA_TITULOS;
        $c = 0;
        foreach (self::TITULOS as $titulo => $ancho) {
            $h->setCellValue($letra(++$c).$t, $titulo)->getColumnDimension($letra($c))->setWidth($ancho);
        }
        foreach ($periodos as $i => [$a, $b]) {
            $h->setCellValue($letra(++$c).$t, ($tipo === 'mes' ? 'MES ' : 'SEMANA ').($i + 1)."\n".$a->format('d/m/Y').' - '.$b->format('d/m/Y'))->getColumnDimension($letra($c))->setWidth(24);
        }
        $h->getRowDimension($t)->setRowHeight(32);

        $f = $t;
        foreach ($presupuesto->partidas()->get() as $p) {
            if (! $p->es_titulo && ! $p->valoriza) {
                continue; // no suma en el presupuesto
            }
            $f++;
            $h->setCellValueExplicit("A$f", $p->item, DataType::TYPE_STRING);
            $h->setCellValueExplicit("B$f", $p->descripcion, DataType::TYPE_STRING);
            if ($p->es_titulo) {
                $h->getStyle("A$f:$ultima$f")->applyFromArray(['font' => ['bold' => true], 'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'EEF2F7']]]);

                continue;
            }
            $h->setCellValueExplicit("C$f", (string) $p->unidad, DataType::TYPE_STRING);
            $h->setCellValue("D$f", (float) $p->metrado)->setCellValue("E$f", (float) $p->precio)->setCellValue("F$f", (float) $p->parcial);
            $h->setCellValue("G$f", "=ROUND(F$f-SUM($primera$f:$ultima$f),2)");
            $h->getStyle("$primera$f:$ultima$f")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('FFFBE6');
        }
        $datos = $t + 1;
        $total = $f + 1;
        $h->setCellValue("B$total", 'COSTO DIRECTO');
        for ($c = 6; $c <= $fijas + count($periodos); $c++) {
            $h->setCellValue($letra($c).$total, '=SUM('.$letra($c).$datos.':'.$letra($c)."$f)");
        }

        $titulos = ['font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']], 'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1F3864']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true]];
        $h->getStyle("A$t:$ultima$t")->applyFromArray($titulos);
        $h->getStyle("A$total:$ultima$total")->applyFromArray(['font' => ['bold' => true], 'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'D9E2F3']]]);
        $h->getStyle("A$t:$ultima$total")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB('BFBFBF');
        $h->getStyle("B$datos:B$f")->getAlignment()->setWrapText(true);
        $h->getStyle("A$datos:$ultima$total")->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);
        $h->getStyle("C$datos:C$f")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $h->getStyle("D$datos:D$f")->getNumberFormat()->setFormatCode('#,##0.00##');
        $h->getStyle("E$datos:$ultima$total")->getNumberFormat()->setFormatCode('#,##0.00');

        // Rojo mientras falte o sobre; verde cuando cuadra.
        $color = function (string $regla, string $rgb) use ($datos): Conditional {
            $x = (new Conditional)->setConditionType(Conditional::CONDITION_EXPRESSION)->addCondition("AND(ISNUMBER(G$datos),$regla)");
            $x->getStyle()->getFont()->setBold(true)->getColor()->setRGB($rgb);

            return $x;
        };
        $h->getStyle("G$datos:G$total")->setConditionalStyles([$color("ABS(G$datos)>=0.01", 'C00000'), $color("ABS(G$datos)<0.01", '2E7D32')]);

        $h->freezePane("C$datos");
        $h->getPageSetup()->setPaperSize(PageSetup::PAPERSIZE_A3)->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)->setFitToWidth(1)->setFitToHeight(0)->setRowsToRepeatAtTopByStartAndEnd($t, $t);
        $h->setSelectedCell("$primera$datos");

        ob_start();
        (new Xlsx($libro))->save('php://output');
        $libro->disconnectWorksheets();

        return ob_get_clean();
    }
}
