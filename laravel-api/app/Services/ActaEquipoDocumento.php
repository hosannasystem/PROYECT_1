<?php

namespace App\Services;

use App\Models\Empresa;
use App\Models\EquipoActa;
use Barryvdh\DomPDF\Facade\Pdf;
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
 * PDF y Excel del acta de inspección. Se arman en memoria: NO se guardan en
 * el servidor. Las fotos salen solo en el PDF que va por correo; el que se
 * descarga después lleva su nombre y comentario.
 */
class ActaEquipoDocumento
{
    private const SITUACION = ['borrador' => 'BORRADOR', 'devuelta' => 'DEVUELTA: POR CORREGIR', 'por_aprobar' => 'POR APROBAR', 'aprobada' => 'APROBADA'];

    /**
     * @param  list<string>  $fotos  JPEG, en el orden de $a->fotos
     * @return array{nombre: string, contenido: string}
     */
    public function pdf(EquipoActa $a, array $fotos = []): array
    {
        $pdf = Pdf::loadHTML($this->html($a, $fotos))->setPaper('a4', 'landscape')->setOption('isFontSubsettingEnabled', true);
        $dompdf = $pdf->getDomPDF();
        $dompdf->render();
        $canvas = $dompdf->getCanvas();
        $canvas->page_text($canvas->get_width() - 100, $canvas->get_height() - 24, 'Página {PAGE_NUM} de {PAGE_COUNT}', $dompdf->getFontMetrics()->getFont('DejaVu Sans'), 6.5, [0.4, 0.4, 0.4]);

        return ['nombre' => $this->nombre($a).'.pdf', 'contenido' => $dompdf->output()];
    }

    public function html(EquipoActa $a, array $fotos = []): string
    {
        $empresa = Empresa::findOrFail($a->empresa_id);

        return view('documentos.acta-equipo', [
            'a' => $a, 'empresa' => $empresa, 'logo' => ReporteListadoPdf::logoEnLinea($empresa),
            'clase' => EquipoActa::CLASES[$a->clase], 'situacion' => self::SITUACION[$a->situacion()],
            'tablas' => self::tablas($a), 'firmas' => self::firmas($a),
            'fotos' => array_map(fn (string $f) => 'data:image/jpeg;base64,'.base64_encode($f), $fotos),
        ])->render();
    }

    public function excel(EquipoActa $a): Response
    {
        $empresa = Empresa::findOrFail($a->empresa_id);
        $libro = new Spreadsheet;
        $hoja = $libro->getActiveSheet()->setTitle('Acta');
        $clase = EquipoActa::CLASES[$a->clase];
        $hoja->setCellValueExplicit('A1', "ACTA DE INSPECCIÓN DE EQUIPO — $clase N.° {$a->numero}", DataType::TYPE_STRING);
        $hoja->mergeCells('A1:L1');
        $this->pinta($hoja, 'A1:L1', '002060');
        $f = 2;
        foreach ([
            "EMPRESA: {$empresa->razon_social}   ·   RUC: {$empresa->ruc}",
            "PROYECTO: {$a->proyecto->codigo} — {$a->proyecto->nombre}",
            "EQUIPO: {$a->equipo_codigo} — {$a->equipo_nombre} (".mb_strtoupper($a->tipo).')',
            "FECHA DE $clase: {$a->fecha->format('d/m/Y')}   ·   ".self::SITUACION[$a->situacion()],
        ] as $texto) {
            $hoja->setCellValueExplicit("A$f", $texto, DataType::TYPE_STRING);
            $hoja->getStyle('A'.$f++)->getFont()->setBold(true);
        }
        $tablas = self::tablas($a);
        $tablas[] = ['titulo' => 'GALERÍA DE FOTOS', 'columnas' => ['NOMBRE', 'COMENTARIO'],
            'filas' => array_map(fn ($x, $i) => ['numero' => (string) ($i + 1), 'titulo' => false, 'valores' => [$x['nombre'], $x['comentario']]], $a->fotos, array_keys($a->fotos))];
        foreach ($tablas as $n => $t) {
            $f = $this->tabla($hoja, $f + 1, ($n + 1).". {$t['titulo']}", $t);
        }
        $f++;
        $this->fila($hoja, $f, ['OBSERVACIONES ENTREGADAS POR EL PROVEEDOR']);
        $hoja->getStyle('A'.$f++)->getFont()->setBold(true);
        $this->fila($hoja, $f, [$a->observaciones ?? '']);
        $hoja->mergeCells("A$f:L$f");
        $hoja->getStyle("A$f")->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_TOP);
        $hoja->getRowDimension($f)->setRowHeight(15 * max(2, substr_count((string) $a->observaciones, "\n") + 1 + intdiv(mb_strlen((string) $a->observaciones), 150)));
        $f += 2;
        foreach (self::firmas($a) as $x) {
            $this->fila($hoja, $f++, ["{$x['texto']}: ".($x['nombre'] ? implode(' · ', array_filter([$x['nombre'], $x['cargo'], $x['en']])) : '—')]);
        }
        foreach ([8, 38, 20, 16, 30, 24, 16, 14, 14, 16, 16, 16] as $i => $ancho) {
            $hoja->getColumnDimension(Coordinate::stringFromColumnIndex($i + 1))->setWidth($ancho);
        }

        return response()->streamDownload(fn () => (new Xlsx($libro))->save('php://output'), $this->nombre($a).'.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    private function nombre(EquipoActa $a): string
    {
        return Str::slug("acta-{$a->clase}-{$a->numero}-{$a->equipo_codigo}-{$a->fecha->toDateString()}");
    }

    /** Las tablas 1 a 6, con los números y los textos como se leen. */
    private static function tablas(EquipoActa $a): array
    {
        $r = [];
        foreach (EquipoActa::SECCIONES as $clave => $s) {
            $i = $sub = 0;
            $filas = [];
            foreach ($a->contenido[$clave] ?? [] as $f) {
                $titulo = $s['titulos'] && ($f['titulo'] ?? false);
                if (! $s['titulos'] || $titulo) {
                    $i++;
                    $sub = 0;
                }
                $filas[] = [
                    'numero' => $s['titulos'] && ! $titulo ? "$i.".(++$sub) : (string) $i,
                    'titulo' => $titulo,
                    'valores' => array_map(function ($c, $x) use ($f) {
                        $v = $f[$c] ?? null;

                        return $v === null ? '' : ($x['opciones'][$v] ?? $v);
                    }, array_keys($s['columnas']), $s['columnas']),
                ];
            }
            $r[] = ['titulo' => $s['titulo'], 'columnas' => array_values(array_column($s['columnas'], 'titulo')), 'filas' => $filas];
        }

        return $r;
    }

    private static function firmas(EquipoActa $a): array
    {
        $en = fn ($f) => $f?->timezone('America/Lima')->format('d/m/Y H:i');

        return [
            ['texto' => 'Elaborado por', 'nombre' => $a->enviado_nombre ?? $a->elaborado_nombre, 'cargo' => $a->enviado_cargo, 'en' => $en($a->enviado_en)],
            ['texto' => 'Aprobado por', 'nombre' => $a->aprobado_nombre, 'cargo' => $a->aprobado_cargo, 'en' => $en($a->aprobado_en)],
        ];
    }

    private function tabla(Worksheet $hoja, int $f, string $titulo, array $t): int
    {
        $ultima = Coordinate::stringFromColumnIndex(count($t['columnas']) + 1);
        $this->fila($hoja, $f, [$titulo]);
        $hoja->mergeCells("A$f:$ultima$f");
        $this->pinta($hoja, "A$f:$ultima$f", '00B050');
        $ini = ++$f;
        $this->fila($hoja, $f, ['ÍTEM', ...$t['columnas']]);
        $this->pinta($hoja, "A$f:$ultima$f", '002060');
        foreach ($t['filas'] as $x) {
            $this->fila($hoja, ++$f, [$x['numero'], ...$x['valores']]);
            if ($x['titulo']) {
                $hoja->getStyle("A$f:$ultima$f")->getFont()->setBold(true)->getColor()->setRGB('DC2626');
            }
        }
        $s = $hoja->getStyle("A$ini:$ultima$f");
        $s->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        $s->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_TOP);

        return $f + 1;
    }

    /** Todo texto va como TEXTO (nunca fórmula); las cantidades, como número. */
    private function fila(Worksheet $hoja, int $f, array $valores): void
    {
        foreach ($valores as $i => $v) {
            $celda = Coordinate::stringFromColumnIndex($i + 1).$f;
            is_int($v) || is_float($v) ? $hoja->setCellValue($celda, $v) : $hoja->setCellValueExplicit($celda, (string) $v, DataType::TYPE_STRING);
        }
    }

    private function pinta(Worksheet $hoja, string $rango, string $fondo): void
    {
        $s = $hoja->getStyle($rango);
        $s->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($fondo);
        $s->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
    }
}
