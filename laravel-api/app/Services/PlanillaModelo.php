<?php

namespace App\Services;

use App\Models\Empleado;
use App\Models\Proyecto;
use App\Models\Trabajador;
use Carbon\CarbonImmutable;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * El Excel para llenar una planilla, con la gente registrada en la obra y sin
 * montos. Tiene el formato que leen PlanillaExcel y PlanillaMensualExcel.
 */
class PlanillaModelo
{
    private const FILAS_LIBRES = 30;

    private const FILA_TITULOS = 9;

    private const AMARILLO = 'FFFBE6';

    /** Construcción civil: los trabajadores activos de la obra; el periodo, la quincena de hoy. */
    public static function quincenal(Proyecto $proyecto): string
    {
        $hoy = CarbonImmutable::parse(now('America/Lima')->toDateString());
        $gente = Trabajador::where('proyecto_id', $proyecto->id)->where('activo', true)->whereNotNull('dni')->orderBy('nombre_completo')->get()
            ->map(fn (Trabajador $t) => [$t->dni, $t->nombre_completo, null, HorasTym::clave((string) $t->cargo)])->all();
        [$libro, $h] = self::libro('PLANILLA DE CONSTRUCCION CIVIL', $proyecto, [
            'Escribe la fecha de inicio debajo de DESDE: el 1 o el 16 del mes. Lo demás del periodo se llena solo.',
            'Pon a cada trabajador todo lo que le costó a la empresa en la quincena. Borra la fila de quien no trabajó.',
        ]);
        $h->setCellValue('D5', 'DESDE')->setCellValue('E5', 'HASTA')->setCellValue('D6', Date::PHPToExcel($hoy->day <= 15 ? $hoy->startOfMonth() : $hoy->setDay(16)))->setCellValue('E6', '=IF(DAY(D6)=1,D6+14,EOMONTH(D6,0))');
        $h->setCellValue('A5', 'AÑO')->setCellValue('B5', '=YEAR(D6)')->setCellValue('A6', 'Nº QUINCENA')->setCellValue('B6', '=IF(DAY(D6)=1,1,2)')->setCellValue('A7', 'NOMINA')->setCellValue('B7', 'CONSTRUCCION CIVIL');
        $h->getStyle('D6:E6')->getNumberFormat()->setFormatCode('dd/mm/yyyy');
        $h->getStyle('D5:E6')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $h->getStyle('D5:E5')->getFont()->setBold(true);
        self::pintar($h, 'D6');
        $ultima = self::tabla($h, ['DNI' => 14, 'APELLIDOS Y NOMBRES' => 46, 'F.INGRESO' => 14, 'CATEGORIA' => 16, 'TOTAL GASTO DE PLANILLA' => 20], $gente, 'C', 'TOTAL QUINCENAL');
        self::lista($h, 'D'.(self::FILA_TITULOS + 1).":D$ultima", PlanillaExcel::CATEGORIAS);

        return self::contenido($libro);
    }

    /** Régimen general: los empleados activos de la obra, con su área como cargo; el mes, el de hoy. */
    public static function mensual(Proyecto $proyecto): string
    {
        $hoy = now('America/Lima');
        $gente = Empleado::where('proyecto_id', $proyecto->id)->where('activo', true)->with('area')->orderBy('nombre_completo')->get()
            ->map(fn (Empleado $e) => [$e->dni, $e->nombre_completo, mb_strtoupper((string) $e->area?->nombre), $e->fecha_ingreso])->all();
        [$libro, $h] = self::libro('PLANILLA DEL REGIMEN GENERAL', $proyecto, [
            'Revisa el año y el mes. Un Excel por cada mes.',
            'Pon a cada persona todo su costo del mes: sueldo, EsSalud, gratificación, CTS y seguros. Borra la fila de quien no va.',
        ]);
        $h->setCellValue('A5', 'AÑO')->setCellValue('B5', $hoy->year)->setCellValue('A6', 'MES')->setCellValue('B6', PlanillaMensualExcel::MESES[$hoy->month - 1])->setCellValue('A7', 'NOMINA')->setCellValue('B7', 'REGIMEN GENERAL');
        self::pintar($h, 'B5:B6');
        self::lista($h, 'B6', PlanillaMensualExcel::MESES);
        self::tabla($h, ['DNI' => 14, 'APELLIDOS Y NOMBRES' => 46, 'CARGO' => 32, 'F.INGRESO' => 14, 'SUELDO MENSUAL' => 20], $gente, 'D', 'TOTAL MENSUAL');

        return self::contenido($libro);
    }

    /** @param  list<string>  $notas @return array{0: Spreadsheet, 1: Worksheet} */
    private static function libro(string $titulo, Proyecto $proyecto, array $notas): array
    {
        $libro = new Spreadsheet;
        $libro->getDefaultStyle()->getFont()->setName('Calibri')->setSize(11);
        $h = $libro->getActiveSheet()->setTitle('PLANILLA');
        foreach ([$titulo, "OBRA: {$proyecto->codigo} — {$proyecto->nombre}", ...$notas] as $i => $texto) {
            $h->setCellValueExplicit('A'.($i + 1), $texto, DataType::TYPE_STRING);
        }
        $h->getStyle('A1:A2')->getFont()->setBold(true);
        $h->getStyle('A1')->getFont()->setSize(14);
        $h->getStyle('A3:A4')->getFont()->setItalic(true)->getColor()->setRGB('595959');
        $h->getStyle('A5:A7')->getFont()->setBold(true);
        $h->getStyle('B5:B7')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);

        return [$libro, $h];
    }

    /**
     * Los títulos, la gente, filas libres y el total, siempre con el monto en la columna E.
     *
     * @param  array<string, int>  $titulos  y su ancho
     * @param  list<list<mixed>>  $gente  sus datos, de la columna A a la D
     * @return int la última fila antes del total
     */
    private static function tabla(Worksheet $h, array $titulos, array $gente, string $ingreso, string $total): int
    {
        $t = self::FILA_TITULOS;
        foreach (array_keys($titulos) as $i => $titulo) {
            $h->setCellValue([$i + 1, $t], $titulo)->getColumnDimensionByColumn($i + 1)->setWidth($titulos[$titulo]);
        }
        $f = $primera = $t + 1;
        foreach ($gente as $datos) {
            foreach ($datos as $i => $v) {
                if ($v instanceof \DateTimeInterface) {
                    $h->setCellValue([$i + 1, $f], Date::PHPToExcel($v));
                } elseif ($v !== null && $v !== '') {
                    $h->setCellValueExplicit([$i + 1, $f], $v, DataType::TYPE_STRING);
                }
            }
            $f++;
        }
        $ultima = $f + self::FILAS_LIBRES - 1;
        $pie = $ultima + 1;
        $h->setCellValue("A$pie", $total)->setCellValue("E$pie", "=SUM(E$primera:E$ultima)");

        $h->getStyle("A$t:E$t")->applyFromArray(['font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']], 'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1F3864']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true]]);
        $h->getRowDimension($t)->setRowHeight(32);
        $h->getStyle("A$pie:E$pie")->applyFromArray(['font' => ['bold' => true], 'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'D9E2F3']]]);
        $h->getStyle("A$t:E$pie")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB('BFBFBF');
        $h->getStyle("A$primera:A$ultima")->getNumberFormat()->setFormatCode('@'); // para que Excel no quite el cero de adelante
        $h->getStyle("$ingreso$primera:$ingreso$ultima")->getNumberFormat()->setFormatCode('dd/mm/yyyy');
        $h->getStyle("$ingreso$primera:$ingreso$ultima")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $h->getStyle("E$primera:E$pie")->getNumberFormat()->setFormatCode('#,##0.00');
        self::pintar($h, "E$primera:E$ultima");
        $h->freezePane("A$primera");
        $h->getPageSetup()->setPaperSize(PageSetup::PAPERSIZE_A4)->setOrientation(PageSetup::ORIENTATION_PORTRAIT)->setFitToWidth(1)->setFitToHeight(0)->setRowsToRepeatAtTopByStartAndEnd($t, $t);
        $h->setSelectedCell("E$primera");

        return $ultima;
    }

    private static function pintar(Worksheet $h, string $celdas): void
    {
        $h->getStyle($celdas)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB(self::AMARILLO);
    }

    /** Una lista para elegir; se puede escribir otra cosa. @param  list<string>  $opciones */
    private static function lista(Worksheet $h, string $celdas, array $opciones): void
    {
        $h->setDataValidation($celdas, (new DataValidation)->setType(DataValidation::TYPE_LIST)->setAllowBlank(true)->setShowDropDown(true)->setShowErrorMessage(false)->setFormula1('"'.implode(',', $opciones).'"'));
    }

    private static function contenido(Spreadsheet $libro): string
    {
        ob_start();
        (new Xlsx($libro))->save('php://output');
        $libro->disconnectWorksheets();

        return ob_get_clean();
    }
}
