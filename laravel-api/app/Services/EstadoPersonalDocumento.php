<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\Response;

/**
 * Excel de «Estado de personal» (lo que calcula EstadoDelPersonal), en dos
 * hojas: «Resumen» (totales por estado y por persona) y «Paradas» (una fila
 * por parada, sin las anuladas). Todo texto va como TEXTO (nunca fórmula);
 * minutos y días, como números para poder sumarlos.
 */
class EstadoPersonalDocumento
{
    public function excel(array $d): Response
    {
        $libro = new Spreadsheet;
        $hoja = $libro->getActiveSheet()->setTitle('Resumen');
        $f = $this->cabecera($hoja, 'VER ESTADO DE PERSONAL — RESUMEN', $d, 9);
        $f = $this->tabla($hoja, $f + 2, ['CÓDIGO', 'ESTADO', 'PARADAS', 'MINUTOS', 'HORAS', 'DÍAS'],
            array_map(fn ($e) => [$e['codigo'], $e['nombre'], $e['paradas'], $e['minutos'], self::horas($e['minutos']), $e['dias']], $d['por_estado']));
        $this->tabla($hoja, $f + 2, ['CÓDIGO', 'NOMBRES Y APELLIDOS', 'DNI', 'OPERADOR / CONDUCTOR', 'ESTADO AHORA', 'PARADAS', 'MINUTOS', 'HORAS', 'DÍAS'],
            array_map(fn ($p) => [$p['codigo'], $p['nombre_completo'], $p['dni'], $p['operador'],
                $p['actual'] ? "{$p['actual']['estado']['codigo']} — {$p['actual']['estado']['nombre']}" : ($p['vigente'] ? 'TRABAJANDO' : ''),
                $p['paradas'], $p['minutos'], self::horas($p['minutos']), $p['dias']], $d['personal']));
        $this->anchos($hoja, [11, 38, 12, 32, 30, 11, 11, 11, 9]);

        $hoja = $libro->createSheet()->setTitle('Paradas');
        $f = $this->cabecera($hoja, 'VER ESTADO DE PERSONAL — PARADAS', $d, 16);
        $n = 0;
        $filas = [];
        foreach ($d['paradas'] as $p) {
            if ($p['anulado_en']) {
                continue;
            }
            [$di, $hi] = self::partes($p['inicio']);
            [$df, $hf] = self::partes($p['fin']);
            $filas[] = [++$n, $p['codigo'], $p['nombre_completo'], $p['dni'], $p['operador'], $p['estado']['codigo'], $p['estado']['nombre'], $di, $hi, $df, $hf, $p['motivo'],
                $p['minutos_rango'], self::horas($p['minutos_rango']), $p['dias_rango'],
                $p['abierta'] ? 'SIGUE PARADO' : ($p['cerrado_por_sistema'] ? 'SE CERRÓ SOLA' : ($p['corregido_nombre'] ? "CORREGIDA POR {$p['corregido_nombre']}" : ''))];
        }
        $this->tabla($hoja, $f + 2, ['N°', 'CÓDIGO', 'NOMBRES Y APELLIDOS', 'DNI', 'OPERADOR / CONDUCTOR', 'ESTADO', 'DESCRIPCIÓN', 'FECHA INICIA', 'INICIA', 'FECHA FIN', 'FIN', 'MOTIVO', 'MINUTOS', 'HORAS', 'DÍAS', 'OBSERVACIÓN'], $filas);
        $this->anchos($hoja, [6, 10, 34, 11, 32, 9, 26, 12, 10, 12, 10, 40, 10, 9, 8, 30]);
        $libro->setActiveSheetIndex(0);

        return response()->streamDownload(function () use ($libro) {
            (new Xlsx($libro))->save('php://output');
        }, Str::slug("estado-personal-{$d['proyecto']['codigo']}-{$d['desde']}-al-{$d['hasta']}").'.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    private static function horas(int $minutos): float
    {
        return round($minutos / 60, 2);
    }

    /** «2026-12-24 10:30» → ['24/12/2026', '10:30'] */
    private static function partes(?string $v): array
    {
        return $v ? [implode('/', array_reverse(explode('-', substr($v, 0, 10)))), substr($v, 11)] : ['', ''];
    }

    private function cabecera(Worksheet $hoja, string $titulo, array $d, int $columnas): int
    {
        $corta = fn (string $f) => CarbonImmutable::parse($f)->format('d/m/Y');
        $ultima = Coordinate::stringFromColumnIndex($columnas);
        $hoja->setCellValueExplicit('A1', $titulo, DataType::TYPE_STRING);
        $hoja->mergeCells("A1:{$ultima}1");
        $this->pinta($hoja, "A1:{$ultima}1", '002060');
        $hoja->setCellValueExplicit('A2', "PROYECTO: {$d['proyecto']['codigo']} — {$d['proyecto']['nombre']}", DataType::TYPE_STRING);
        $hoja->setCellValueExplicit('A3', "DESDE: {$corta($d['desde'])}   ·   HASTA: {$corta($d['hasta'])}   ·   Solo cuenta lo que cae dentro de estas fechas", DataType::TYPE_STRING);
        $hoja->getStyle('A2:A3')->getFont()->setBold(true);

        return 3;
    }

    /** Escribe los títulos en $f y las filas debajo; devuelve la última fila. */
    private function tabla(Worksheet $hoja, int $f, array $titulos, array $filas): int
    {
        $ini = $f;
        $ultima = Coordinate::stringFromColumnIndex(count($titulos));
        foreach ([$titulos, ...$filas] as $fila) {
            foreach ($fila as $i => $v) {
                $celda = Coordinate::stringFromColumnIndex($i + 1).$f;
                is_int($v) || is_float($v) ? $hoja->setCellValue($celda, $v) : $hoja->setCellValueExplicit($celda, (string) $v, DataType::TYPE_STRING);
            }
            $f++;
        }
        $f--;
        $this->pinta($hoja, "A$ini:{$ultima}$ini", '00B050');
        $hoja->getStyle("A$ini:{$ultima}$ini")->getAlignment()->setWrapText(true)->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);
        $hoja->getStyle("A$ini:{$ultima}$f")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);

        return $f;
    }

    private function pinta(Worksheet $hoja, string $rango, string $fondo): void
    {
        $s = $hoja->getStyle($rango);
        $s->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($fondo);
        $s->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
    }

    private function anchos(Worksheet $hoja, array $anchos): void
    {
        foreach ($anchos as $i => $a) {
            $hoja->getColumnDimension(Coordinate::stringFromColumnIndex($i + 1))->setWidth($a);
        }
    }
}
