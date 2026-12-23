<?php

namespace App\Services;

use App\Models\Empresa;
use App\Models\Tareo;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\Response;

/**
 * Descargas del tareo (Excel y PDF), como el modelo del usuario: de ÍTEM
 * hasta el CONTEO DE DÍAS (sin las horas), con el color de cada letra, la
 * leyenda y quién lo elaboró y aprobó. El Excel sirve también de modelo
 * para «Importar Excel» (se leen el CÓDIGO y las columnas de los días).
 */
class TareoDocumento
{
    /** Color de fondo y de letra de cada abreviatura (igual que la pantalla). */
    public const COLORES = [
        'A' => ['9FD8F7', '0B1F5C'],
        'I' => ['FDE047', '3F3F00'],
        'F' => ['EF4444', 'FFFFFF'],
        'DL' => ['FFFFFF', '111827'],
        'L' => ['A0522D', 'FFFFFF'],
        'DM' => ['C7D2FE', '1E1B4B'],
        'P' => ['F0ABFC', '4A044E'],
        'AU' => ['D1D5DB', '111827'],
        'S' => ['BBF7D0', '14532D'],
    ];

    public const MESES = ['ENERO', 'FEBRERO', 'MARZO', 'ABRIL', 'MAYO', 'JUNIO', 'JULIO', 'AGOSTO', 'SETIEMBRE', 'OCTUBRE', 'NOVIEMBRE', 'DICIEMBRE'];

    private const INICIAL = ['D', 'L', 'M', 'M', 'J', 'V', 'S'];

    public static function color(?string $abreviatura): array
    {
        return self::COLORES[$abreviatura] ?? ['E5E7EB', '111827'];
    }

    /** Todo lo que necesitan el Excel y el PDF. */
    private function datos(Tareo $t): array
    {
        $r = $t->resumen();
        $rcc = $t->regimen === 'construccion_civil';
        $fijas = array_values(array_filter(['ÍTEM', 'CÓDIGO', 'NOMBRES Y APELLIDOS', 'DNI', 'CARGO', $rcc ? 'CATEGORÍA' : null, 'TIPO DE TRABAJADOR']));
        $dias = [];
        for ($d = 1; $d <= $r['dias_mes']; $d++) {
            $f = CarbonImmutable::create($t->anio, $t->mes, $d);
            $dias[] = ['dia' => $d, 'fecha' => $f->toDateString(), 'inicial' => self::INICIAL[$f->dayOfWeek], 'domingo' => $f->dayOfWeek === 0];
        }
        $usadas = collect($r['trabajadores'])->flatMap(fn ($f) => array_keys($f['conteo']))->unique()->all();
        $conteo = collect($r['leyenda'])->filter(fn ($l) => $l['activo'] || in_array($l['id'], $usadas))->values()->all();
        $filas = collect($r['trabajadores'])->map(fn ($f) => [
            'fijas' => array_values(array_filter([
                (string) $f['item'], $f['codigo'], $f['nombre_completo'], (string) $f['dni'], (string) $f['cargo'],
                $rcc ? (string) $f['categoria'] : false, $f['tipo_trabajador'] ? mb_strtoupper($f['tipo_trabajador']) : '',
            ], fn ($v) => $v !== false)),
            'dias' => $f['dias'],
            'conteo' => array_map(fn ($l) => $f['conteo'][$l['id']] ?? 0, $conteo),
        ])->all();
        $lugar = $t->lugar();

        return [
            'r' => $r,
            'titulo' => 'MODELO DE TAREO PARA '.($rcc ? 'RÉGIMEN CONSTRUCCIÓN CIVIL' : 'RÉGIMEN COMÚN'),
            'mes' => 'MES: '.self::MESES[$t->mes - 1].' '.$t->anio,
            'cierre' => $t->esCorporativo() ? 'CERRADO POR:' : 'APROBADO POR:',
            'proyecto' => $lugar['texto'],
            'fijas' => $fijas,
            'dias' => $dias,
            'conteo' => $conteo,
            'filas' => $filas,
            'archivo' => Str::slug("tareo-{$lugar['codigo']}-".($rcc ? 'rcc' : 'comun')."-{$t->anio}-".str_pad((string) $t->mes, 2, '0', STR_PAD_LEFT)),
        ];
    }

    private static function firma(?array $quien): string
    {
        if (! $quien) {
            return '—';
        }
        $en = CarbonImmutable::parse($quien['en'])->setTimezone(Tareo::ZONA)->format('d/m/Y H:i');

        return trim($quien['nombre'].(! empty($quien['cargo']) ? ' ('.$quien['cargo'].')' : '')).' · '.$en;
    }

    public function excel(Tareo $t): Response
    {
        $x = $this->datos($t);
        $libro = new Spreadsheet;
        $hoja = $libro->getActiveSheet();
        $hoja->setTitle('Tareo');
        $col = fn (int $i) => Coordinate::stringFromColumnIndex($i);
        $nf = count($x['fijas']);
        $nd = count($x['dias']);
        $nc = count($x['conteo']);
        $ultima = $col($nf + $nd + max($nc, 1));
        $azul = '0B1F5C';
        $pinta = function (string $rango, string $fondo, string $letra = '111827', bool $negrita = false) use ($hoja) {
            $s = $hoja->getStyle($rango);
            $s->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($fondo);
            $s->getFont()->setBold($negrita)->getColor()->setRGB($letra);
        };

        // Fila 1: títulos por bloque; fila 2: proyecto y estado.
        $hoja->setCellValue('A1', $x['titulo']);
        $hoja->mergeCells("A1:{$col($nf)}1");
        $pinta("A1:{$col($nf)}1", 'DC2626', 'FFFFFF', true);
        $hoja->setCellValue($col($nf + 1).'1', $x['mes']);
        $hoja->mergeCells($col($nf + 1)."1:{$col($nf + $nd)}1");
        $pinta($col($nf + 1)."1:{$col($nf + $nd)}1", 'F59E0B', '111827', true);
        if ($nc) {
            $hoja->setCellValue($col($nf + $nd + 1).'1', 'CONTEO DE DÍAS');
            $hoja->mergeCells($col($nf + $nd + 1)."1:{$col($nf + $nd + $nc)}1");
            $pinta($col($nf + $nd + 1)."1:{$col($nf + $nd + $nc)}1", $azul, 'FFFFFF', true);
        }
        $hoja->setCellValue('A2', ($t->esCorporativo() ? '' : 'PROYECTO: ').$x['proyecto'].'   ·   ESTADO: '.mb_strtoupper($x['r']['estado_texto']));
        $hoja->getStyle('A2')->getFont()->setBold(true);

        // Filas 3 y 4: títulos de columna (los días con su inicial debajo).
        foreach ($x['fijas'] as $i => $titulo) {
            $hoja->setCellValue($col($i + 1).'3', $titulo);
            $hoja->mergeCells($col($i + 1).'3:'.$col($i + 1).'4');
        }
        $pinta("A3:{$col($nf)}4", $azul, 'FFFFFF', true);
        foreach ($x['dias'] as $i => $d) {
            $c = $col($nf + $i + 1);
            $hoja->setCellValue("{$c}3", $d['dia']);
            $hoja->setCellValue("{$c}4", $d['inicial']);
            $pinta("{$c}3:{$c}4", $d['domingo'] ? 'FCD34D' : 'F59E0B', '111827', true);
            $hoja->getColumnDimension($c)->setWidth(4.5);
        }
        foreach ($x['conteo'] as $i => $l) {
            $c = $col($nf + $nd + $i + 1);
            $hoja->setCellValue("{$c}3", $l['descripcion']);
            $hoja->setCellValue("{$c}4", $l['abreviatura']);
            $hoja->getColumnDimension($c)->setWidth(11);
        }
        if ($nc) {
            $pinta($col($nf + $nd + 1)."3:{$col($nf + $nd + $nc)}4", $azul, 'FFFFFF', true);
        }
        $hoja->getStyle("A3:{$ultima}4")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER)->setWrapText(true);
        $hoja->getRowDimension(3)->setRowHeight(30);

        // Trabajadores desde la fila 5.
        $f = 4;
        foreach ($x['filas'] as $fila) {
            $f++;
            foreach ($fila['fijas'] as $i => $v) {
                $hoja->setCellValueExplicit($col($i + 1).$f, $v, DataType::TYPE_STRING);
            }
            foreach ($x['dias'] as $i => $d) {
                $casilla = $fila['dias'][$d['fecha']] ?? null;
                if (! $casilla) {
                    continue;
                }
                $c = $col($nf + $i + 1).$f;
                $hoja->setCellValueExplicit($c, (string) $casilla['abreviatura'], DataType::TYPE_STRING);
                [$fondo, $letra] = self::color($casilla['abreviatura']);
                $pinta($c, $fondo, $letra, true);
            }
            foreach ($fila['conteo'] as $i => $n) {
                $hoja->setCellValue($col($nf + $nd + $i + 1).$f, $n);
            }
        }
        $hoja->getStyle("A3:{$ultima}".max($f, 4))->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        if ($f > 4) {
            $hoja->getStyle($col($nf + 1)."5:{$ultima}$f")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        }
        foreach ([8, 10, 38, 11, 20] as $i => $ancho) {
            $hoja->getColumnDimension($col($i + 1))->setWidth($ancho);
        }
        for ($i = 6; $i <= $nf; $i++) {
            $hoja->getColumnDimension($col($i))->setWidth(16);
        }
        $hoja->freezePane($col(4).'5');

        // Leyenda y firmas (sin nada en las columnas CÓDIGO y DNI: al importar se leen como trabajadores).
        $f += 2;
        $hoja->setCellValue("A$f", 'LEYENDA');
        $hoja->getStyle("A$f")->getFont()->setBold(true);
        foreach ($x['r']['leyenda'] as $l) {
            if (! $l['activo']) {
                continue;
            }
            $f++;
            $hoja->setCellValueExplicit("A$f", (string) $l['abreviatura'], DataType::TYPE_STRING);
            [$fondo, $letra] = self::color($l['abreviatura']);
            $pinta("A$f", $fondo, $letra, true);
            $hoja->getStyle("A$f")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $hoja->setCellValue("C$f", $l['descripcion']);
        }
        $f += 2;
        $hoja->setCellValue("A$f", 'ELABORADO POR:');
        $hoja->setCellValue("C$f", self::firma($x['r']['elaborado']));
        $hoja->setCellValue('A'.($f + 1), $x['cierre']);
        $hoja->setCellValue('C'.($f + 1), self::firma($x['r']['aprobado']));
        $hoja->getStyle("A$f:A".($f + 1))->getFont()->setBold(true);

        return response()->streamDownload(function () use ($libro) {
            (new Xlsx($libro))->save('php://output');
        }, $x['archivo'].'.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    public function pdf(Tareo $t): Response
    {
        $x = $this->datos($t);
        $empresa = Empresa::find($t->empresa_id);
        $pdf = Pdf::loadView('documentos.tareo', $x + [
            'empresa' => $empresa,
            'logo' => ReporteListadoPdf::logoEnLinea($empresa),
            'fecha' => now(Tareo::ZONA)->format('d/m/Y H:i'),
            'elaborado' => self::firma($x['r']['elaborado']),
            'aprobado' => self::firma($x['r']['aprobado']),
            'color' => fn ($a) => self::color($a),
        ])->setPaper('a3', 'landscape')->setOption('isFontSubsettingEnabled', true);
        $dompdf = $pdf->getDomPDF();
        $dompdf->render();
        $canvas = $dompdf->getCanvas();
        $fuente = $dompdf->getFontMetrics()->getFont('DejaVu Sans');
        $canvas->page_text($canvas->get_width() - 110, $canvas->get_height() - 24, 'Página {PAGE_NUM} de {PAGE_COUNT}', $fuente, 7, [0.4, 0.4, 0.4]);

        return response($dompdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$x['archivo'].'.pdf"',
        ]);
    }
}
