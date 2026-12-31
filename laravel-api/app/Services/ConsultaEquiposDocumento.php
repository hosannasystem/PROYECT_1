<?php

namespace App\Services;

use App\Models\Empresa;
use App\Models\Proyecto;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\Response;

/** PDF y Excel de las consultas de equipos (ConsultasEquipos::ver) y Excel del máster (MasterEquipos::paraExcel). No se guardan en el servidor. */
class ConsultaEquiposDocumento
{
    /** Con más filas el PDF tarda demasiado y se acaba la memoria: para eso está el Excel. */
    public const MAX_PDF = 500;

    public function __construct(private ReporteListadoPdf $listado) {}

    public function pdf(Proyecto $p, string $reporte, array $r): Response
    {
        if (count($r['filas']) > self::MAX_PDF) {
            ConsultasEquipos::error('fechas', 'Son '.count($r['filas']).' filas, demasiadas para un PDF (máximo '.self::MAX_PDF.'). Elige menos días o un equipo, o descarga el Excel.');
        }
        set_time_limit(120);
        $ancho = array_sum(array_column($r['columnas'], 'ancho'));

        return $this->listado->generar(
            Empresa::findOrFail($p->empresa_id), $r['titulo'], $r['subtitulo'],
            array_map(fn ($c) => ['titulo' => $c['titulo'], 'ancho' => round($c['ancho'] * 100 / $ancho, 2).'%'], $r['columnas']),
            array_map(fn ($f) => ['celdas' => array_map(fn ($v, $c) => ConsultasEquipos::leer($v, $v === 'TOTAL' ? 'texto' : $c['clase']), $f['celdas'], $r['columnas']), 'total' => $f['total'] ?? false], [...$r['filas'], ...array_map(fn ($t) => ['celdas' => $t, 'total' => true], $r['total'])]),
            "equipos-$reporte-{$p->codigo}",
            [...$r['totales'], ...array_map(fn ($x) => "{$x['codigo']} {$x['equipo']}: {$x['partes']} ".($x['partes'] === 1 ? 'parte' : 'partes')." · {$x['total']}", $r['resumen']), ...self::aviso($r)],
        );
    }

    public function excel(Proyecto $p, string $reporte, array $r): Response
    {
        $empresa = Empresa::findOrFail($p->empresa_id);
        $libro = new Spreadsheet;
        $hoja = $libro->getActiveSheet()->setTitle($r['hoja'] ?? 'Reporte');
        foreach ([$r['titulo'], "{$empresa->razon_social} · RUC {$empresa->ruc}", $r['subtitulo'], ...$r['totales'], ...self::aviso($r)] as $i => $texto) {
            $hoja->setCellValueExplicit('A'.($f = $i + 1), $texto, DataType::TYPE_STRING);
            $hoja->getStyle("A$f")->getFont()->setBold(true)->setSize($i ? 11 : 14);
        }
        $this->tabla($hoja, $f + 2, $r['columnas'], array_column($r['filas'], 'celdas'), $r['total']);
        if ($r['resumen'] !== []) {
            $this->tabla($libro->createSheet()->setTitle('Por equipo'), 1, [
                ['titulo' => 'CÓDIGO', 'ancho' => 8, 'clase' => 'texto'], ['titulo' => 'EQUIPO', 'ancho' => 16, 'clase' => 'texto'],
                ['titulo' => 'PARTES', 'ancho' => 5, 'clase' => 'numero'], ['titulo' => 'TOTAL', 'ancho' => 22, 'clase' => 'texto'],
            ], array_map('array_values', $r['resumen']));
        }
        foreach ($r['hojas'] ?? [] as $nombre => $h) {
            $this->tabla($libro->createSheet()->setTitle($nombre), 1, $h['columnas'], $h['filas']);
        }
        $libro->setActiveSheetIndex(0);

        return response()->streamDownload(fn () => (new Xlsx($libro))->save('php://output'), "equipos-$reporte.xlsx", ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    private static function aviso(array $r): array
    {
        return $r['aviso'] ? [$r['aviso']] : [];
    }

    /** Fechas, horas y cantidades van como tales, para poder sumar y filtrar; todo lo demás como TEXTO (nunca fórmula). */
    public function tabla(Worksheet $hoja, int $f, array $columnas, array $filas, array $total = []): void
    {
        $ini = $f;
        $ultima = Coordinate::stringFromColumnIndex(count($columnas));
        foreach ($columnas as $i => $c) {
            $letra = Coordinate::stringFromColumnIndex($i + 1);
            $hoja->setCellValueExplicit("$letra$f", $c['titulo'], DataType::TYPE_STRING);
            $hoja->getColumnDimension($letra)->setWidth(max(11, $c['ancho'] * 1.8));
        }
        foreach ([...$filas, ...$total] as $celdas) {
            $f++;
            foreach ($celdas as $i => $v) {
                if ($v === null || $v === '') {
                    continue;
                }
                $celda = Coordinate::stringFromColumnIndex($i + 1).$f;
                match ($v === 'TOTAL' ? 'texto' : $columnas[$i]['clase']) {
                    'fecha' => $hoja->setCellValue($celda, Date::PHPToExcel(new \DateTime("$v 00:00:00", new \DateTimeZone('UTC')))),
                    'minutos' => $hoja->setCellValue($celda, $v / 1440),
                    'numero', 'dinero' => $hoja->setCellValue($celda, $v),
                    default => $hoja->setCellValueExplicit($celda, (string) $v, DataType::TYPE_STRING),
                };
            }
        }
        foreach ($columnas as $i => $c) {
            if ($formato = ['fecha' => 'dd/mm/yyyy', 'minutos' => '[h]:mm', 'dinero' => '#,##0.00'][$c['clase']] ?? null) {
                $letra = Coordinate::stringFromColumnIndex($i + 1);
                $hoja->getStyle("$letra$ini:$letra$f")->getNumberFormat()->setFormatCode($formato);
            }
        }
        $todo = $hoja->getStyle("A$ini:$ultima$f");
        $todo->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        $todo->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_TOP);
        $cabeza = $hoja->getStyle("A$ini:$ultima$ini");
        $cabeza->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('002060');
        $cabeza->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        // La fila TOTAL, amarilla como en la hoja modelo y fuera del filtro.
        $datos = $f - count($total);
        if ($total !== []) {
            $fila = $hoja->getStyle('A'.($datos + 1).":$ultima$f");
            $fila->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('FFFF00');
            $fila->getFont()->setBold(true);
        }
        $hoja->setAutoFilter("A$ini:$ultima$datos");
        $hoja->freezePane('A'.($ini + 1));
    }
}
