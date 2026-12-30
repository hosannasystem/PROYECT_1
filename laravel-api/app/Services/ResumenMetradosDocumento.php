<?php

namespace App\Services;

use App\Models\Empresa;
use App\Models\Presupuesto;
use App\Models\Proyecto;
use App\Models\Valorizacion;
use Barryvdh\DomPDF\Facade\Pdf;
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

/**
 * El «Resumen de metrados» hasta una valorización, en Excel y PDF, con el
 * formato que usa la obra. Sin montos, ajustes ni excesos: es lo que se entrega.
 * - Salen las partidas con metrado y sus títulos; en el Excel las demás están,
 *   pero ocultas, y ACUMULADO y SALDO van con fórmula.
 * - Lo que el sistema no lleva (supervisor) o falta registrar sale vacío.
 * - Mientras no tenga la conformidad del residente, lo dice arriba.
 */
class ResumenMetradosDocumento
{
    /** Las columnas de valorizaciones que entran en el PDF: las más antiguas se juntan en «ANTERIOR». */
    private const COLUMNAS_PDF = 6;

    private const FIRMAS = ['RESIDENTE DE OBRA', 'CONTROL DE PROYECTOS', 'SUPERVISIÓN'];

    /** @return array<string, mixed> */
    public static function datos(Proyecto $proyecto, Valorizacion $v): array
    {
        $presupuesto = Presupuesto::where('proyecto_id', $proyecto->id)->firstOrFail();
        $empresa = Empresa::findOrFail($proyecto->empresa_id);
        $padre = $proyecto->proyecto_padre_id ? Proyecto::find($proyecto->proyecto_padre_id) : null;
        $vals = Valorizacion::where('proyecto_id', $proyecto->id)->where('numero', '<=', $v->numero)->orderBy('numero')->get();
        $filas = ResumenMetrados::filas($proyecto, $presupuesto, $vals)->map(fn ($f) => $f + ['va' => false])->all();
        // «va»: tiene metrado, o es el título de una que tiene.
        $titulos = [];
        foreach ($filas as $i => $f) {
            $titulos = array_filter($titulos, fn ($n) => $n < $f['nivel'], ARRAY_FILTER_USE_KEY);
            if ($f['es_titulo']) {
                $titulos[$f['nivel']] = $i;
            } elseif ((array) $f['ejecutado']) {
                foreach ([...$titulos, $i] as $x) {
                    $filas[$x]['va'] = true;
                }
            }
        }
        $firmas = collect(ReporteDiarioDocumento::firmas($proyecto))->pluck('nombre', 'area');
        [$inicio, $fin] = [$proyecto->fecha_inicio, $proyecto->fecha_fin];

        return [
            'empresa' => $empresa, 'v' => $v, 'vals' => $vals, 'filas' => collect($filas),
            'codigo' => $proyecto->codigo.'-VAL-'.str_pad((string) $v->numero, 2, '0', STR_PAD_LEFT),
            'estado' => $v->conforme_en ? null : ($v->cerrado_en ? 'FALTA LA CONFORMIDAD DEL RESIDENTE' : 'BORRADOR: VALORIZACIÓN SIN CERRAR'),
            'conforme' => $v->conforme_en ? "Conformidad del residente: {$v->conforme_nombre}, {$v->conforme_en->timezone('America/Lima')->format('d/m/Y H:i')}" : null,
            'cabecera' => [
                'OBRA' => $proyecto->nombre, 'ENTIDAD' => $presupuesto->cliente, 'UBICACIÓN' => $presupuesto->lugar ?: $proyecto->direccion, 'CONTRATISTA' => $empresa->razon_social,
                'SUPERVISOR' => null, 'RESIDENTE' => $firmas['RESIDENTE DE OBRA'], 'CONTRATO' => $proyecto->numero_contrato ?: $padre?->numero_contrato,
                'PLAZO CONTRACTUAL' => $inicio && $fin ? ((int) Carbon::parse($inicio)->diffInDays(Carbon::parse($fin)) + 1).' DÍAS CALENDARIO' : null,
                'FECHA DE INICIO' => $inicio ? Carbon::parse($inicio) : null, 'FECHA DE TÉRMINO' => $fin ? Carbon::parse($fin) : null,
            ],
            'firmas' => array_map(fn ($a) => ['area' => $a, 'nombre' => $firmas[$a] ?? null], self::FIRMAS),
        ];
    }

    /** «Del 21 de diciembre del 2026 al 20 de enero del 2027». */
    public static function periodo(Valorizacion $v): string
    {
        $f = fn (Carbon $d) => $d->locale('es')->isoFormat('DD [de] MMMM [del] YYYY');

        return "Del {$f($v->desde)} al {$f($v->hasta)}";
    }

    /** Como en pantalla: de 2 a 4 decimales. */
    public static function numero(?string $n): string
    {
        return $n === null ? '' : preg_replace('/(\.\d\d\d*?)0+$/', '$1', number_format((float) $n, 4));
    }

    private static function nombre(Proyecto $proyecto, Valorizacion $v): string
    {
        return Str::slug("resumen-de-metrados-{$proyecto->codigo}-val-{$v->numero}");
    }

    // ───────────────────────── PDF ─────────────────────────

    /** @return array{nombre: string, contenido: string} */
    public static function pdf(Proyecto $proyecto, Valorizacion $v): array
    {
        return ['nombre' => self::nombre($proyecto, $v).'.pdf', 'contenido' => self::imprimir(self::html($proyecto, $v), $v->numero > 2)];
    }

    /** El PDF de ese HTML, en A4 y con sus páginas numeradas. */
    public static function imprimir(string $html, bool $echado): string
    {
        $dompdf = Pdf::loadHTML($html)->setPaper('a4', $echado ? 'landscape' : 'portrait')->setOption('isFontSubsettingEnabled', true)->getDomPDF();
        $dompdf->render();
        $canvas = $dompdf->getCanvas();
        $canvas->page_text($canvas->get_width() - 92, $canvas->get_height() - 22, 'Página {PAGE_NUM} de {PAGE_COUNT}', $dompdf->getFontMetrics()->getFont('DejaVu Sans'), 6.5, [0.4, 0.4, 0.4]);

        return $dompdf->output();
    }

    public static function html(Proyecto $proyecto, Valorizacion $v): string
    {
        $d = self::datos($proyecto, $v);
        $juntas = $d['vals']->count() > self::COLUMNAS_PDF ? $d['vals']->slice(0, $d['vals']->count() - self::COLUMNAS_PDF + 1) : collect();
        $columnas = $d['vals']->slice($juntas->count())->map(fn (Valorizacion $x) => ['titulo' => "EJECUTADO VAL. {$x->numero}", 'periodo' => self::periodo($x), 'numeros' => [$x->numero]])->values();
        if ($juntas->isNotEmpty()) {
            $columnas->prepend(['titulo' => "ANTERIOR (VAL. 1 A {$juntas->last()->numero})", 'periodo' => "Hasta el {$juntas->last()->hasta->format('d/m/Y')}", 'numeros' => $juntas->pluck('numero')->all()]);
        }
        $suma = fn (array $f, array $numeros) => collect($numeros)->reduce(fn ($t, $n) => bcadd($t, $f['ejecutado']->{$n} ?? '0', 4), '0.0000');

        return view('documentos.resumen-metrados', $d + ['columnas' => $columnas, 'suma' => $suma, 'logo' => ReporteListadoPdf::logoEnLinea($d['empresa']), 'n' => self::numero(...)])->render();
    }

    // ───────────────────────── Excel ─────────────────────────

    /** @return array{nombre: string, contenido: string} */
    public static function excel(Proyecto $proyecto, Valorizacion $v): array
    {
        $d = self::datos($proyecto, $v);
        $libro = new Spreadsheet;
        $libro->getDefaultStyle()->getFont()->setName('Arial')->setSize(10);
        $h = $libro->getActiveSheet()->setTitle('RESUMEN DE METRADOS')->setShowGridlines(false);
        // Como el modelo: F separa el metrado base de lo ejecutado.
        $n = $d['vals']->count();
        $col = fn (int $i) => Coordinate::stringFromColumnIndex($i);
        [$primera, $ultima, $acum, $saldo] = [$col(7), $col(6 + $n), $col(7 + $n), $col(8 + $n)];
        foreach (['A' => 1, 'B' => 20, 'C' => 70, 'D' => 9, 'E' => 16, 'F' => 1.7] as $c => $ancho) {
            $h->getColumnDimension($c)->setWidth($ancho);
        }
        for ($i = 7; $i <= 8 + $n; $i++) {
            $h->getColumnDimension($col($i))->setWidth($i <= 6 + $n ? 22 : 16);
        }
        $texto = fn (string $celda, ?string $t) => $h->setCellValueExplicit($celda, (string) $t, DataType::TYPE_STRING)->getStyle($celda);
        $fondo = fn (string $rango, string $color) => $h->getStyle($rango)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($color);
        $bordes = fn (string $rango) => $h->getStyle($rango)->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);

        // Cabecera
        ReporteDiarioDocumento::logo($h, $d['empresa'], 'B1', 125, 40);
        $h->mergeCells('B1:B2')->mergeCells("C1:{$saldo}2");
        $texto('C1', "RESUMEN DE METRADOS EJECUTADO VAL. N° {$v->numero}")->getFont()->setBold(true)->setSize(12);
        $h->getStyle('C1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);
        $h->mergeCells('B3:D3')->mergeCells('C4:D4')->mergeCells("E3:{$saldo}3")->mergeCells("E4:{$saldo}4");
        $texto('B3', 'TIPO DE DOCUMENTO: VALORIZACIÓN');
        $texto('E3', 'FECHA:');
        $texto('B4', 'CÓDIGO:');
        $texto('C4', $d['codigo']);
        $h->setCellValue('E4', Date::PHPToExcel($v->hasta->format('Y-m-d')))->getStyle('E4')->getNumberFormat()->setFormatCode('dd/mm/yyyy');
        $h->getStyle("B3:{$saldo}4")->getFont()->setBold(true);
        $h->getStyle("E3:{$saldo}4")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $fondo("C1:{$saldo}2", 'FFFF99');
        $fondo("B3:{$saldo}4", 'FFFF99');
        $bordes("B1:{$saldo}4");
        $h->getRowDimension(1)->setRowHeight(20);
        $h->getRowDimension(2)->setRowHeight(20);
        if ($d['estado']) {
            $h->mergeCells("B5:{$saldo}5");
            $texto('B5', $d['estado'])->getFont()->setBold(true)->getColor()->setRGB('C00000');
        }
        $f = 6;
        foreach ($d['cabecera'] as $que => $valor) {
            $texto("B$f", "$que:")->getFont()->setName('Cambria')->setBold(true)->setSize(9);
            if ($valor instanceof Carbon) {
                $h->setCellValue("C$f", Date::PHPToExcel($valor->format('Y-m-d')))->getStyle("C$f")->getNumberFormat()->setFormatCode('dd/mm/yyyy');
            } else {
                $texto("C$f", $valor);
            }
            $h->getStyle("C$f")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT)->setWrapText(true);
            $h->getStyle("C$f")->getFont()->setName('Cambria')->setSize($que === 'OBRA' ? 12 : 9);
            $f++;
        }

        // Títulos del cuadro
        $t = $f + 2;
        $t0 = $t - 1;
        foreach (['B' => 'PARTIDA', 'C' => 'DESCRIPCIÓN', 'D' => 'UND', 'E' => 'METRADO BASE', $acum => 'ACUMULADO', $saldo => 'SALDO'] as $c => $x) {
            $texto("$c$t", $x);
        }
        foreach ($d['vals']->values() as $i => $x) {
            $texto($col(7 + $i).$t0, "EJECUTADO VAL. {$x->numero}");
            $texto($col(7 + $i).$t, self::periodo($x));
        }
        $cab = $h->getStyle("B$t0:$saldo$t");
        $cab->getFont()->setBold(true);
        $cab->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER)->setWrapText(true);
        $fondo("$primera$t0:$ultima$t0", '000000');
        $fondo("B$t:E$t", 'FABF8F');
        $fondo("$primera$t:$ultima$t", 'FABF8F');
        $fondo("$acum$t:$saldo$t", '1F497D');
        foreach (["$primera$t0:$ultima$t0", "$acum$t:$saldo$t"] as $r) {
            $h->getStyle($r)->getFont()->getColor()->setRGB('FFFFFF');
        }
        $bordes("B$t:E$t");
        $bordes("$primera$t0:$ultima$t0");
        $bordes("$primera$t:$saldo$t");
        $h->getRowDimension($t)->setRowHeight(42);

        // Partidas
        $f = $t;
        foreach ($d['filas'] as $x) {
            $f++;
            $texto("B$f", $x['item']);
            $texto("C$f", $x['descripcion'])->getAlignment()->setIndent(min(10, $x['nivel'] - 1))->setWrapText(true);
            if ($x['es_titulo']) {
                $h->getStyle("B$f:C$f")->getFont()->setBold(true);
            } else {
                $texto("D$f", $x['unidad']);
                $h->setCellValue("E$f", (float) $x['metrado']);
                foreach ($d['vals']->values() as $i => $val) {
                    if (isset($x['ejecutado']->{$val->numero})) {
                        $h->setCellValue($col(7 + $i).$f, (float) $x['ejecutado']->{$val->numero});
                    }
                }
                $h->setCellValue("$acum$f", "=SUM($primera$f:$ultima$f)")->setCellValue("$saldo$f", "=E$f-$acum$f");
            }
            $h->getRowDimension($f)->setVisible($x['va']);
        }
        if ($f > $t) {
            $a = $t + 1;
            $bordes("B$a:E$f");
            $bordes("$primera$a:$saldo$f");
            $h->getStyle("D$a:D$f")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $h->getStyle("E$a:$saldo$f")->getNumberFormat()->setFormatCode('#,##0.00##');
            $h->getStyle("$acum$a:$acum$f")->getFont()->setBold(true);
            $h->getStyle("B$a:$saldo$f")->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);
        }
        if (! $d['filas']->contains('va', true)) {
            $texto('C'.(++$f), 'Sin metrados en estas fechas.')->getFont()->setItalic(true);
        }

        // Conformidad y firmas: una debajo de cada bloque de columnas
        $f += 2;
        if ($d['conforme']) {
            $texto("B$f", $d['conforme']);
        }
        $f += 5;
        foreach ([['B', 'B'], ['C', 'C'], ['E', $saldo]] as $i => [$de, $a]) {
            foreach (['__________________', $d['firmas'][$i]['nombre'], $d['firmas'][$i]['area']] as $k => $x) {
                if ($de !== $a) {
                    $h->mergeCells($de.($f + $k).":$a".($f + $k));
                }
                $texto($de.($f + $k), $x)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setWrapText(true);
                $h->getStyle($de.($f + $k))->getFont()->setSize(8)->setBold($k === 2);
            }
        }
        $h->getRowDimension($f + 1)->setRowHeight(24);
        $h->getRowDimension($f + 2)->setRowHeight(24);

        $h->freezePane('D'.($t + 1));
        $h->getPageSetup()->setPaperSize(PageSetup::PAPERSIZE_A4)->setOrientation($n > 2 ? PageSetup::ORIENTATION_LANDSCAPE : PageSetup::ORIENTATION_PORTRAIT)
            ->setFitToWidth(1)->setFitToHeight(0)->setRowsToRepeatAtTopByStartAndEnd($t0, $t)->setPrintArea("A1:$saldo".($f + 2));
        ReporteDiarioDocumento::pie($h);

        return ReporteDiarioDocumento::archivo($libro, self::nombre($proyecto, $v));
    }
}
