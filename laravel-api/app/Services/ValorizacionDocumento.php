<?php

namespace App\Services;

use App\Models\Presupuesto;
use App\Models\Proyecto;
use App\Models\Valorizacion;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * La valorización que se entrega para cobrar, en Excel y PDF: el pago, los
 * montos por partida y el control de todas hasta esa, con lo programado contra
 * lo ejecutado. La cabecera, las firmas y el aviso de «borrador» son los del
 * resumen de metrados (ResumenMetradosDocumento).
 */
class ValorizacionDocumento
{
    public const GRUPOS = ['anterior' => 'ACUMULADO ANTERIOR', 'actual' => 'VALORIZACIÓN ACTUAL', 'acumulado' => 'ACUMULADO ACTUAL', 'saldo' => 'SALDO POR VALORIZAR'];

    /** clave del pago => [título, signo] */
    public const CONTROL = ['valorizacion' => ['VALORIZACIÓN', 1], 'reajustes' => ['REAJUSTES', 1], 'directo' => ['ADELANTO DIRECTO', -1], 'materiales' => ['ADELANTO MATERIALES', -1], 'deductivos' => ['DEDUCTIVOS', -1],
        'neta' => ['NETA SIN IGV', 1], 'igv' => ['IGV', 1], 'total' => ['TOTAL CON IGV', 1], 'retencion' => ['RETENCIÓN', -1], 'cancelar' => ['A CANCELAR', 1]];

    private const ESTADOS = ['adelantada' => 'ADELANTADA', 'atrasada' => 'ATRASADA', 'al_dia' => 'AL DÍA'];

    private const ADELANTOS = ['directo' => 'ADELANTO DIRECTO', 'materiales' => 'ADELANTO DE MATERIALES'];

    /** @return array<string, mixed> */
    public static function datos(Proyecto $proyecto, Valorizacion $v): array
    {
        $presupuesto = Presupuesto::where('proyecto_id', $proyecto->id)->firstOrFail();
        $d = ResumenMetradosDocumento::datos($proyecto, $v);
        $montos = MontosValorizacion::de($proyecto, $presupuesto, $d['vals'], $v);
        $pagos = PagoValorizacion::todas($proyecto, $presupuesto, $d['vals']);
        // Salen las partidas con metrado y los títulos que las contienen.
        $van = [];
        foreach ($montos['filas'] as $f) {
            if (! $f['es_titulo'] && bccomp($f['metrado_acumulado'], '0', 4) > 0) {
                $partes = explode('.', $f['item']);
                foreach ($partes as $i => $x) {
                    $van[implode('.', array_slice($partes, 0, $i + 1))] = true;
                }
            }
        }

        return [
            'filas' => collect($montos['filas'])->map(fn ($f) => $f + ['va' => isset($van[$f['item']])]), 'pie' => $montos['pie'],
            'pagos' => $pagos, 'pago' => self::pago($pagos, $v),
            'adelantos' => collect(PagoValorizacion::condiciones($proyecto, $pagos)['adelantos'])->filter(fn ($a) => bccomp($a['recibido'], '0', 2) > 0)->map(fn ($a) => $a + ['nombre' => self::ADELANTOS[$a['clave']]])->values(),
            'avance' => collect(ProgramadoEjecutado::de($proyecto, $presupuesto, $d['vals'], $pagos))->map(fn ($x) => $x + ['texto' => self::ESTADOS[$x['estado']]])->keyBy('id'),
            'moneda' => $presupuesto->moneda === 'USD' ? 'US$' : ($presupuesto->moneda === 'PEN' ? 'S/' : $presupuesto->moneda),
        ] + $d;
    }

    /** Del valorizado al total a cancelar. @return list<array{clave: string, texto: string, nota: ?string, fuerte: bool, signo: int, anterior: string, actual: string}> */
    private static function pago($pagos, Valorizacion $v): array
    {
        $p = $pagos[$v->id];
        $antes = $pagos->where('numero', '<', $v->numero);
        $filas = [['valorizacion', 'VALORIZACIÓN (SUBTOTAL SIN IGV)'], ['reajustes', 'REAJUSTES Y REINTEGROS'], ['bruta', 'VALORIZACIÓN BRUTA'], ['directo', 'DESCUENTO DEL ADELANTO DIRECTO'], ['materiales', 'DESCUENTO DEL ADELANTO DE MATERIALES'],
            ['deductivos', 'DEDUCTIVOS'], ['neta', 'VALORIZACIÓN NETA (BASE IMPONIBLE)'], ['igv', 'IGV (18 %)'], ['total', 'TOTAL CON IGV'], ['retencion', 'RETENCIÓN ('.(float) $p['retencion_porcentaje'].' % SIN IGV)'], ['cancelar', 'TOTAL A CANCELAR']];

        return array_map(function (array $f) use ($p, $antes) {
            [$clave, $texto] = $f;
            $signo = in_array($clave, ['directo', 'materiales', 'deductivos', 'retencion'], true) ? -1 : 1;
            $con = fn (string $n) => $signo < 0 ? bcsub('0', $n, 2) : $n;

            return ['clave' => $clave, 'texto' => $texto, 'nota' => $p["{$clave}_motivo"] ?? null, 'fuerte' => in_array($clave, ['bruta', 'neta', 'total', 'cancelar'], true), 'signo' => $signo,
                'anterior' => $con($antes->reduce(fn ($t, $x) => bcadd($t, $x[$clave], 2), '0.00')), 'actual' => $con($p[$clave])];
        }, $filas);
    }

    private static function nombre(Proyecto $proyecto, Valorizacion $v): string
    {
        return Str::slug("valorizacion-{$proyecto->codigo}-{$v->numero}");
    }

    // ───────────────────────── PDF ─────────────────────────

    /** @return array{nombre: string, contenido: string} */
    public static function pdf(Proyecto $proyecto, Valorizacion $v): array
    {
        return ['nombre' => self::nombre($proyecto, $v).'.pdf', 'contenido' => ResumenMetradosDocumento::imprimir(self::html($proyecto, $v), true)];
    }

    public static function html(Proyecto $proyecto, Valorizacion $v): string
    {
        $d = self::datos($proyecto, $v);

        return view('documentos.valorizacion', $d + [
            'logo' => ReporteListadoPdf::logoEnLinea($d['empresa']), 'control' => self::CONTROL, 'periodo' => ResumenMetradosDocumento::periodo($v),
            // La primera no tiene anterior.
            'grupos' => $v->numero > 1 ? self::GRUPOS : array_diff_key(self::GRUPOS, ['anterior' => 1]),
            'm' => fn ($n) => number_format((float) $n, 2), 'n' => ResumenMetradosDocumento::numero(...),
            'pct' => fn ($parte, $total) => (float) $total > 0 ? number_format((float) $parte * 100 / (float) $total, 2).' %' : '',
        ])->render();
    }

    // ───────────────────────── Excel ─────────────────────────

    /** @return array{nombre: string, contenido: string} */
    public static function excel(Proyecto $proyecto, Valorizacion $v): array
    {
        $d = self::datos($proyecto, $v);
        $libro = new Spreadsheet;
        $libro->getDefaultStyle()->getFont()->setName('Arial')->setSize(9);
        self::hojaPago($libro->getActiveSheet()->setTitle('PAGO'), $d);
        self::hojaPartidas($libro->createSheet()->setTitle('VALORIZACIÓN'), $d);
        self::hojaControl($libro->createSheet()->setTitle('CONTROL'), $d);
        $libro->setActiveSheetIndex(0);

        return ReporteDiarioDocumento::archivo($libro, self::nombre($proyecto, $v));
    }

    private static function hojaPago(Worksheet $h, array $d): void
    {
        foreach (['A' => 1, 'B' => 46, 'C' => 20, 'D' => 20, 'E' => 20] as $c => $ancho) {
            $h->getColumnDimension($c)->setWidth($ancho);
        }
        $f = self::cabecera($h, $d, "VALORIZACIÓN N° {$d['v']->numero}: RESUMEN DE PAGO", 'E');
        self::titulos($h, $f, ['B' => "CONCEPTO ({$d['moneda']})", 'C' => 'ACUMULADO ANTERIOR', 'D' => "VALORIZACIÓN {$d['v']->numero}", 'E' => 'ACUMULADO ACTUAL']);
        $a = $f + 1;
        $en = [];
        foreach ($d['pago'] as $x) {
            $en[$x['clave']] = ++$f;
            self::texto($h, "B$f", $x['texto'].($x['nota'] ? "\n{$x['nota']}" : ''))->getAlignment()->setWrapText(true);
            if ($x['nota']) {
                $h->getRowDimension($f)->setRowHeight(13 * (1 + (int) ceil(mb_strlen($x['nota']) / 46)));
            }
            foreach (['C' => 'anterior', 'D' => 'actual'] as $c => $cual) {
                $h->setCellValue("$c$f", match ($x['clave']) {
                    'bruta' => "=SUM($c{$en['valorizacion']}:$c{$en['reajustes']})",
                    'neta' => "=SUM($c{$en['bruta']}:$c{$en['deductivos']})",
                    'total' => "=$c{$en['neta']}+$c{$en['igv']}",
                    'cancelar' => "=$c{$en['total']}+$c{$en['retencion']}",
                    default => (float) $x[$cual],
                });
            }
            $h->setCellValue("E$f", "=C$f+D$f");
            if ($x['fuerte']) {
                $h->getStyle("B$f:E$f")->getFont()->setBold(true);
                self::fondo($h, "B$f:E$f", $x['clave'] === 'cancelar' ? 'FFFF99' : 'F2F2F2');
            }
        }
        self::bordes($h, "B$a:E$f");
        self::dinero($h, "C$a:E$f");

        if ($d['adelantos']->isNotEmpty()) {
            $f += 2;
            self::titulos($h, $f, ['B' => 'ADELANTOS DE LA OBRA (SIN IGV)', 'C' => 'RECIBIDO', 'D' => 'DESCONTADO', 'E' => 'FALTA DESCONTAR']);
            $a = $f + 1;
            foreach ($d['adelantos'] as $x) {
                $f++;
                self::texto($h, "B$f", $x['nombre']);
                $h->setCellValue("C$f", (float) $x['recibido'])->setCellValue("D$f", (float) $x['descontado'])->setCellValue("E$f", "=C$f-D$f");
            }
            self::bordes($h, "B$a:E$f");
            self::dinero($h, "C$a:E$f");
        }
        self::firmas($h, $d, $f + 2, [['B', 'B'], ['C', 'C'], ['D', 'E']], 'E');
        self::pagina($h, false);
    }

    private static function hojaPartidas(Worksheet $h, array $d): void
    {
        foreach (['A' => 1, 'B' => 22, 'C' => 52, 'D' => 7, 'E' => 11, 'F' => 11, 'G' => 14] as $c => $ancho) {
            $h->getColumnDimension($c)->setWidth($ancho);
        }
        $cols = [];
        foreach (array_keys(self::GRUPOS) as $i => $g) {
            $cols[$g] = array_map(fn ($k) => Coordinate::stringFromColumnIndex(8 + 3 * $i + $k), [0, 1, 2]);
            foreach ([11, 14, 9] as $k => $ancho) {
                $h->getColumnDimension($cols[$g][$k])->setWidth($ancho);
            }
        }
        $f = self::cabecera($h, $d, "VALORIZACIÓN N° {$d['v']->numero} POR PARTIDA", 'S', 'C');
        $t = $f + 1;
        self::titulos($h, $f, ['B' => 'ÍTEM', 'C' => 'DESCRIPCIÓN', 'D' => 'UND', 'E' => 'PRESUPUESTO'] + collect(self::GRUPOS)->mapWithKeys(fn ($x, $g) => [$cols[$g][0] => $x])->all(), 'S');
        self::titulos($h, $t, ['E' => 'METRADO', 'F' => 'PRECIO', 'G' => "TOTAL ({$d['moneda']})"] + collect($cols)->flatMap(fn ($c) => [$c[0] => 'METRADO', $c[1] => "TOTAL ({$d['moneda']})", $c[2] => '%'])->all(), 'S');
        foreach (['B', 'C', 'D'] as $c) {
            $h->mergeCells("$c$f:$c$t");
        }
        $h->mergeCells("E$f:G$f");
        foreach ($cols as $c) {
            $h->mergeCells("$c[0]$f:$c[2]$f");
        }
        $arriba = $f;
        $f = $t;
        $montos = function (int $f, array $x) use ($h, $cols) {
            $h->setCellValue("G$f", (float) $x['presupuesto']);
            foreach ($cols as $g => $c) {
                $h->setCellValue("$c[1]$f", $g === 'acumulado' ? "={$cols['anterior'][1]}$f+{$cols['actual'][1]}$f" : (float) $x[$g]);
                $h->setCellValue("$c[2]$f", "=IF(G$f=0,0,$c[1]$f/G$f)");
            }
        };
        foreach ($d['filas'] as $x) {
            $f++;
            self::texto($h, "B$f", $x['item']);
            self::texto($h, "C$f", $x['descripcion'])->getAlignment()->setIndent(min(10, $x['nivel'] - 1))->setWrapText(true);
            $montos($f, $x);
            if ($x['es_titulo']) {
                $h->getStyle("B$f:S$f")->getFont()->setBold(true);
            } else {
                self::texto($h, "D$f", $x['unidad']);
                $h->setCellValue("E$f", (float) $x['metrado'])->setCellValue("F$f", (float) $x['precio']);
                foreach ($cols as $g => $c) {
                    $h->setCellValue("$c[0]$f", $g === 'acumulado' ? "={$cols['anterior'][0]}$f+{$cols['actual'][0]}$f" : (float) $x["metrado_$g"]);
                }
            }
            $h->getRowDimension($f)->setVisible($x['va']);
        }
        if (! $d['filas']->contains('va', true)) {
            self::texto($h, 'C'.(++$f), 'Sin metrados en estas fechas.')->getFont()->setItalic(true);
        }
        $pie = $f + 1;
        foreach ($d['pie'] as $x) {
            $f++;
            self::texto($h, "C$f", mb_strtoupper($x['concepto']).($x['porcentaje'] === null ? '' : ' ('.number_format($x['porcentaje'], 2).' %)'));
            $montos($f, $x);
            if (in_array($x['clave'], ['costo_directo', 'subtotal', 'total'], true)) {
                $h->getStyle("B$f:S$f")->getFont()->setBold(true);
            }
        }
        self::fondo($h, "B$pie:S$f", 'F2F2F2');
        $a = $t + 1;
        self::bordes($h, "B$a:S$f");
        self::dinero($h, "G$a:S$f");
        $h->getStyle("E$a:F$f")->getNumberFormat()->setFormatCode('#,##0.00##');
        foreach ($cols as $c) {
            $h->getStyle("$c[0]$a:$c[0]$f")->getNumberFormat()->setFormatCode('#,##0.00##;-#,##0.00##;""');
            $h->getStyle("$c[2]$a:$c[2]$f")->getNumberFormat()->setFormatCode('0.00%');
        }
        $h->getStyle("D$a:D$f")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        self::firmas($h, $d, $f + 2, [['B', 'C'], ['G', 'K'], ['N', 'S']], 'S');
        $h->freezePane("D$a");
        self::pagina($h, true);
        $h->getPageSetup()->setRowsToRepeatAtTopByStartAndEnd($arriba, $t);
    }

    private static function hojaControl(Worksheet $h, array $d): void
    {
        $h->getColumnDimension('A')->setWidth(1);
        $h->getColumnDimension('B')->setWidth(22);
        $ultima = Coordinate::stringFromColumnIndex(2 + count(self::CONTROL));
        $f = self::cabecera($h, $d, "CONTROL DE VALORIZACIONES HASTA LA N° {$d['v']->numero}", $ultima, 'C', 'H');
        $cols = [];
        foreach (array_keys(self::CONTROL) as $i => $c) {
            $cols[$c] = Coordinate::stringFromColumnIndex(3 + $i);
            $h->getColumnDimension($cols[$c])->setWidth(15);
        }
        self::titulos($h, $f, ['B' => "VALORIZACIÓN ({$d['moneda']})"] + collect(self::CONTROL)->mapWithKeys(fn ($x, $c) => [$cols[$c] => $x[0]])->all());
        $a = $f + 1;
        foreach ($d['vals'] as $v) {
            $f++;
            self::periodo($h, "B$f", $v);
            foreach (self::CONTROL as $c => [, $signo]) {
                $h->setCellValue($cols[$c].$f, $signo * (float) $d['pagos'][$v->id][$c]);
            }
        }
        $z = $f++;
        self::texto($h, "B$f", 'TOTAL');
        foreach ($cols as $c) {
            $h->setCellValue("$c$f", "=SUM($c$a:$c$z)");
        }
        $h->getStyle("B$f:$ultima$f")->getFont()->setBold(true);
        self::fondo($h, "B$f:$ultima$f", 'F2F2F2');
        self::bordes($h, "B$a:$ultima$f");
        self::dinero($h, "C$a:$ultima$f");

        $f += 2;
        self::texto($h, "B$f", 'PROGRAMADO CONTRA EJECUTADO (SIN IGV)')->getFont()->setBold(true)->setSize(11);
        if ($d['avance']->isEmpty()) {
            self::texto($h, 'B'.(++$f), 'La obra no tiene un cronograma conforme.');
        } else {
            $f++;
            $t = $f + 1;
            self::titulos($h, $f, ['C' => 'PROGRAMADO', 'F' => 'EJECUTADO', 'I' => 'DIFERENCIA'], 'K');
            self::titulos($h, $t, ['B' => 'VALORIZACIÓN', 'C' => '% PERIODO', 'D' => '% ACUMULADO', 'E' => "ACUMULADO ({$d['moneda']})", 'F' => '% PERIODO', 'G' => '% ACUMULADO', 'H' => "ACUMULADO ({$d['moneda']})", 'I' => '%', 'J' => $d['moneda'], 'K' => 'LA OBRA VA']);
            $h->mergeCells("C$f:E$f")->mergeCells("F$f:H$f")->mergeCells("I$f:K$f");
            $f = $t;
            foreach ($d['vals'] as $v) {
                $f++;
                $x = $d['avance'][$v->id];
                self::periodo($h, "B$f", $v);
                foreach (['C' => $x['programado'], 'F' => $x['ejecutado']] as $c => $y) {
                    $i = Coordinate::columnIndexFromString($c);
                    $h->setCellValue("$c$f", $y['periodo'] / 100)->setCellValue(Coordinate::stringFromColumnIndex($i + 1).$f, $y['acumulado'] / 100)->setCellValue(Coordinate::stringFromColumnIndex($i + 2).$f, (float) $y['monto_acumulado']);
                }
                $h->setCellValue("I$f", "=G$f-D$f")->setCellValue("J$f", "=H$f-E$f");
                self::texto($h, "K$f", $x['texto'])->applyFromArray(['font' => ['bold' => true], 'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER]]);
            }
            $a = $t + 1;
            self::bordes($h, "B$a:K$f");
            self::dinero($h, "E$a:J$f");
            foreach (['C', 'D', 'F', 'G', 'I'] as $c) {
                $h->getStyle("$c$a:$c$f")->getNumberFormat()->setFormatCode('0.00%');
            }
        }
        self::firmas($h, $d, $f + 2, [['B', 'C'], ['E', 'H'], ['J', $ultima]], $ultima);
        self::pagina($h, true);
    }

    // ───────── Piezas de las hojas ─────────

    /** Título, código, fecha y datos de la obra. $c: dónde empiezan los valores; $hasta: hasta qué columna llegan. Devuelve la fila donde sigue el cuadro. */
    private static function cabecera(Worksheet $h, array $d, string $titulo, string $ultima, string $c = 'C', ?string $hasta = null): int
    {
        $h->setShowGridlines(false);
        $hasta ??= $ultima;
        ReporteDiarioDocumento::logo($h, $d['empresa'], 'B1', 125, 40);
        $h->mergeCells("C1:{$ultima}2")->mergeCells("C3:{$ultima}3");
        $h->mergeCells('B1:B2');
        self::texto($h, 'C1', $titulo)->getFont()->setBold(true)->setSize(12);
        $h->getStyle('C1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);
        self::texto($h, 'B3', 'CÓDIGO:');
        self::texto($h, 'C3', "{$d['codigo']}   ·   Del {$d['v']->desde->format('d/m/Y')} al {$d['v']->hasta->format('d/m/Y')}");
        $h->getStyle("B3:{$ultima}3")->getFont()->setBold(true);
        self::fondo($h, "C1:{$ultima}2", 'FFFF99');
        self::fondo($h, "B3:{$ultima}3", 'FFFF99');
        self::bordes($h, "B1:{$ultima}3");
        $h->getRowDimension(1)->setRowHeight(20);
        $h->getRowDimension(2)->setRowHeight(20);
        if ($d['estado']) {
            self::texto($h, 'B4', $d['estado'])->getFont()->setBold(true)->getColor()->setRGB('C00000');
        }
        $f = 5;
        foreach ($d['cabecera'] as $que => $valor) {
            self::texto($h, "B$f", "$que:")->getFont()->setBold(true);
            $h->mergeCells("$c$f:$hasta$f");
            if ($valor instanceof Carbon) {
                $h->setCellValue("$c$f", Date::PHPToExcel($valor->format('Y-m-d')))->getStyle("$c$f")->getNumberFormat()->setFormatCode('dd/mm/yyyy');
            } else {
                self::texto($h, "$c$f", $valor);
            }
            $h->getStyle("$c$f")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT)->setWrapText(true);
            $f++;
        }

        return $f + 1;
    }

    /** @param  array<string, string>  $titulos  por columna; el fondo va de la primera a $ultima */
    private static function titulos(Worksheet $h, int $f, array $titulos, ?string $ultima = null): void
    {
        foreach ($titulos as $c => $t) {
            self::texto($h, "$c$f", $t);
        }
        $rango = array_key_first($titulos).$f.':'.($ultima ?? array_key_last($titulos)).$f;
        $s = $h->getStyle($rango);
        $s->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $s->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER)->setWrapText(true);
        self::fondo($h, $rango, '1F497D');
        self::bordes($h, $rango);
        $h->getRowDimension($f)->setRowHeight(26);
    }

    private static function periodo(Worksheet $h, string $celda, Valorizacion $v): void
    {
        self::texto($h, $celda, "N° {$v->numero}\n{$v->desde->format('d/m/Y')} al {$v->hasta->format('d/m/Y')}")->getAlignment()->setWrapText(true);
        $h->getRowDimension((int) preg_replace('/\D/', '', $celda))->setRowHeight(26);
    }

    /** @param  list<array{0: string, 1: string}>  $bloques  de qué a qué columna va cada firma */
    private static function firmas(Worksheet $h, array $d, int $f, array $bloques, string $ultima): void
    {
        if ($d['conforme']) {
            self::texto($h, "B$f", $d['conforme']);
        }
        $f += 5;
        foreach ($bloques as $i => [$de, $a]) {
            foreach (['__________________', $d['firmas'][$i]['nombre'], $d['firmas'][$i]['area']] as $k => $x) {
                if ($de !== $a) {
                    $h->mergeCells($de.($f + $k).":$a".($f + $k));
                }
                self::texto($h, $de.($f + $k), $x)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setWrapText(true);
                $h->getStyle($de.($f + $k))->getFont()->setSize(8)->setBold($k === 2);
            }
        }
        $h->getRowDimension($f + 1)->setRowHeight(24);
        $h->getRowDimension($f + 2)->setRowHeight(24);
        $h->getPageSetup()->setPrintArea("A1:$ultima".($f + 2));
    }

    private static function pagina(Worksheet $h, bool $echada): void
    {
        $h->getPageSetup()->setPaperSize(PageSetup::PAPERSIZE_A4)->setOrientation($echada ? PageSetup::ORIENTATION_LANDSCAPE : PageSetup::ORIENTATION_PORTRAIT)->setFitToWidth(1)->setFitToHeight(0);
        ReporteDiarioDocumento::pie($h);
    }

    /** Siempre como texto: lo que empieza con «=» no es una fórmula. */
    private static function texto(Worksheet $h, string $celda, ?string $t)
    {
        return $h->setCellValueExplicit($celda, (string) $t, DataType::TYPE_STRING)->getStyle($celda);
    }

    private static function fondo(Worksheet $h, string $rango, string $color): void
    {
        $h->getStyle($rango)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($color);
    }

    private static function bordes(Worksheet $h, string $rango): void
    {
        $h->getStyle($rango)->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        $h->getStyle($rango)->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);
    }

    private static function dinero(Worksheet $h, string $rango): void
    {
        $h->getStyle($rango)->getNumberFormat()->setFormatCode('#,##0.00');
    }
}
