<?php

namespace App\Services;

use App\Models\Empresa;
use App\Models\ValorizacionProveedor;
use App\Models\ValorizacionProveedorFlujo as Flujo;
use App\Models\ValorizacionProveedorItem;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\Response;

/**
 * PDF y Excel de la valorización de equipos, con las dos hojas del modelo
 * («Resumen» y «Valorización Equipos») y el resumen de horómetro de cada equipo
 * como sustento. El Excel lleva fórmulas. No se guardan en el servidor.
 */
class ValorizacionProveedorDocumento
{
    private const EQ = "'Valorización Equipos'!";

    private const AZUL = '0000FF'; // lo que se digita, como en el modelo

    public function pdf(ValorizacionProveedor $v): Response
    {
        $pdf = $this->archivoPdf($v);

        return response($pdf['contenido'], 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => "attachment; filename=\"{$pdf['nombre']}\"", 'Cache-Control' => 'no-store, private, max-age=0']);
    }

    /** @return array{nombre: string, contenido: string} */
    public function archivoPdf(ValorizacionProveedor $v): array
    {
        set_time_limit(120);
        $d = self::datos($v);
        $dompdf = Pdf::loadView('documentos.valorizacion-proveedor', $d + ['logo' => ReporteListadoPdf::logoEnLinea($d['empresa']), 'f' => fn (string $x) => date('d/m/Y', strtotime($x))])
            ->setPaper('a4', 'landscape')->setOption('isFontSubsettingEnabled', true)->getDomPDF();
        $dompdf->render();
        $canvas = $dompdf->getCanvas();
        $canvas->page_text($canvas->get_width() - 100, $canvas->get_height() - 24, 'Página {PAGE_NUM} de {PAGE_COUNT}', $dompdf->getFontMetrics()->getFont('DejaVu Sans'), 6.5, [0.4, 0.4, 0.4]);

        return ['nombre' => self::nombre($d['h']).'.pdf', 'contenido' => $dompdf->output()];
    }

    public function excel(ValorizacionProveedor $v): Response
    {
        $d = self::datos($v);
        $libro = new Spreadsheet;
        $libro->getDefaultStyle()->getFont()->setName('Arial')->setSize(9);
        $resumen = $libro->getActiveSheet()->setTitle('Resumen');
        $filas = self::hojaEquipos($libro->createSheet()->setTitle('Valorización Equipos'), $d);
        self::hojaResumen($resumen, $d, $filas);
        foreach ($d['horometros'] as $k => $r) {
            // El número evita dos hojas con el mismo nombre; Excel no acepta esos signos ni más de 31 letras.
            $titulo = mb_substr('Horómetro '.($k + 1).' '.preg_replace('#[*:/\\\\?\[\]\']#', '-', $r['codigo']), 0, 31);
            ResumenHorometroDocumento::hoja($libro->createSheet()->setTitle($titulo), $d['empresa'], $v->proyecto, $r);
        }
        $libro->setActiveSheetIndex(0);

        return response()->streamDownload(fn () => (new Xlsx($libro))->save('php://output'), self::nombre($d['h']).'.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    private static function datos(ValorizacionProveedor $v): array
    {
        $h = $v->hoja ?? HojaValorizacionProveedor::calcular($v);
        $equipos = $v->contrato->items->pluck('equipo', 'id');
        $horometros = [];
        $notas = [];
        foreach ($h['equipos'] as $e) {
            $equipo = $equipos[$e['item_id']] ?? null;
            if ($e['partes'] === 0 || $equipo?->tipo !== 'pesado') {
                continue;
            }
            $r = ResumenHorometro::ver($v->proyecto, $h['desde'], $h['hasta'], $equipo->id);
            // La valorización enviada quedó fija; los partes pudieron corregirse después.
            if (abs($r['totales']['ambos']['horometro'] - $e['horometro']) >= 0.01) {
                $notas[] = "{$e['codigo']}: los partes diarios cambiaron después de enviar la valorización. Se valorizó con ".number_format($e['horometro'], 2).' h de horómetro y hoy suman '.number_format($r['totales']['ambos']['horometro'], 2).' h.';
            }
            $horometros[] = $r;
        }

        return [
            'empresa' => Empresa::findOrFail($v->empresa_id), 'proyecto' => $v->proyecto, 'h' => $h, 'horometros' => $horometros, 'ajustes' => self::conAjustes($h), 'consideracion' => fn (string $t) => self::consideracion(...[...ValorizacionProveedorItem::CONSIDERACIONES[$t], $h['contrato']['moneda']]), 'notas' => $notas, 'firmas' => self::firmas($v),
            'sin_aprobar' => match ($v->estado) {
                'aprobada' => null,
                'enviada' => 'POR APROBAR: todavía no la aprueban todos.',
                'anulada' => 'ANULADA: este documento ya no vale.',
                default => 'BORRADOR: todavía no está aprobada.',
            },
        ];
    }

    /** Quién elabora y quiénes aprueban; los que ya lo hicieron, con su nombre y fecha. @return list<array{accion: string, nombre: string, papel: string, cuando: string|null}> */
    private static function firmas(ValorizacionProveedor $v): array
    {
        $opcion = Flujo::OPCIONES[$v->opcion ?? Flujo::opcionDe($v->proyecto)] ?? null;
        $envio = $v->abierta() ? null : $v->pasos->where('accion', 'envio')->last();
        $aprobo = $envio ? $v->pasos->where('accion', 'aprobo')->where('id', '>', $envio->id)->keyBy('papel') : collect();
        $una = fn (string $accion, string $papel, $paso, string $nombre = '') => ['accion' => $accion, 'nombre' => $paso?->nombre ?? $nombre, 'papel' => Flujo::NOMBRES[$papel], 'cuando' => $paso?->created_at->timezone('America/Lima')->format('d/m/Y H:i')];

        return $opcion === null ? [] : [$una('ELABORADO POR', $opcion['elabora'], $envio, $v->elaborado_nombre), ...array_map(fn ($p) => $una('APROBADO POR', $p, $aprobo[$p] ?? null), $opcion['aprueban'])];
    }

    /** @return array<int, int> fila de cada equipo en «Valorización Equipos» */
    private static function hojaEquipos(Worksheet $x, array $d): array
    {
        [$h, $c] = [$d['h'], $d['h']['contrato']];
        foreach ([13, 24, 13, 8, 11, 13, 12, 12, 8, 12, 12, 13, 14, 12, 12, 12, 12, 12, 14, 13, 15] as $i => $a) {
            $x->getColumnDimensionByColumn($i + 1)->setWidth($a);
        }
        ReporteDiarioDocumento::logo($x, $d['empresa'], 'A1', 200, 62);
        foreach ([$d['empresa']->razon_social, $d['empresa']->direccion, "RUC: {$d['empresa']->ruc}"] as $i => $t) {
            self::pon($x, 'U'.($i + 1), $t, $i === 0)->getAlignment()->setHorizontal('right');
        }
        self::pon($x, 'A5', 'VALORIZACIÓN DE EQUIPOS', true)->getFont()->setSize(14);
        $x->mergeCells('A5:U5')->getStyle('A5')->getAlignment()->setHorizontal('center');
        if ($d['sin_aprobar']) {
            self::pon($x, 'A6', $d['sin_aprobar'], true)->getFont()->getColor()->setRGB('C00000');
        }
        $izq = [['Proyecto:', "{$d['proyecto']->codigo} — {$d['proyecto']->nombre}"], ['Contrato N°:', $c['numero']], ['Contratista / Proveedor:', $c['proveedor']], ['RUC:', $c['proveedor_ruc']], ['Descripción:', $c['descripcion']]];
        foreach ($izq as $i => [$t, $val]) {
            $f = 7 + $i;
            self::pon($x, "A$f", $t, true);
            self::pon($x, "C$f", $val, true)->getFont()->getColor()->setRGB(self::AZUL);
            $x->mergeCells("A$f:B$f")->mergeCells("C$f:J$f");
        }
        foreach (['Val. N°:', 'Fecha:', 'Periodo:', 'Inicio Periodo:', 'Fin Periodo:', 'Días del Periodo:'] as $i => $t) {
            $f = 7 + $i;
            self::pon($x, "R$f", $t, true);
            $x->mergeCells("R$f:T$f");
        }
        self::pon($x, 'U7', str_pad((string) $h['numero'], 2, '0', STR_PAD_LEFT), true);
        self::pon($x, 'U9', $h['periodo'], true);
        foreach (['U8' => $h['fecha'], 'U10' => $h['desde'], 'U11' => $h['hasta']] as $k => $f) {
            self::fecha($x, $k, $f)->getFont()->setBold(true);
        }
        $x->getStyle('U7:U11')->getFont()->getColor()->setRGB(self::AZUL);
        $x->setCellValue('U12', '=U11-U10+1')->getStyle('U12')->getFont()->setBold(true);
        $x->getStyle('U7:U12')->getAlignment()->setHorizontal('right');

        $titulos = ['Código', 'Descripción Equipo', 'Serie / Placa', 'Divisa', "Tarifa {$c['moneda']} / HR", 'Horas Mínimas Contractuales', 'Inicio Valorización', 'Fin Valorización', 'Días Efec.', 'Días no Disponibles', 'Días Disponibles', 'Horas Mínimas Equivalentes',
            'Disponibilidad Física (%)', 'Horómetro Inicial', 'Horómetro Final', 'Horas Trabajadas', 'Horas Pagadas', 'HORAS MÍNIMAS A PAGAR', 'Monto Valorizado', 'Penalidad', "Neto a Pagar ({$c['moneda']})"];
        foreach ($titulos as $i => $t) {
            $x->setCellValueExplicit([$i + 1, 14], $t, DataType::TYPE_STRING);
        }
        self::pinta($x, 'A14:U14', 'D666CC');
        $x->getStyle('A14:U14')->getFont()->setBold(true);
        $x->getStyle('A14:U14')->getAlignment()->setWrapText(true)->setHorizontal('center')->setVertical('center');
        $x->getRowDimension(14)->setRowHeight(40);

        // Dónde va cada cosa debajo de los equipos: las fórmulas de arriba la necesitan.
        $n = count($h['equipos']);
        $sub = 15 + $n;
        $pie = $h['pie']['actual'];
        $extra = array_filter([['ADELANTO', $pie['adelanto'], '+'], ['AMORTIZACIÓN DEL ADELANTO', $pie['amortizacion'], '-']], fn ($e) => $e[1] > 0);
        $fIgv = $sub + 2 + count($extra);
        $tabla = $fIgv + 3;
        $con = $sub + 2;
        self::pon($x, "A$con", 'CONSIDERACIONES:', true);
        $filas = [];
        foreach ($h['equipos'] as $k => $e) {
            $f = $filas[] = 15 + $k;
            $con++;
            $descuentos = [['calentamiento', $e['calentamiento'], 'HM por calentamiento de equipo'], ['mantenimiento', $e['mantenimiento'], 'HM por salida a mantenimiento y otros tiempos no productivos']];
            if (abs($e['salto']) >= 0.01) {
                $descuentos[] = ['salto', $e['salto'], 'HM que avanzó el horómetro sin parte diario aprobado'];
            }
            foreach ($e['consideraciones'] ?? [] as $o) {
                $descuentos[] = [$o['tipo'], $o['cantidad'], $o['descripcion']];
            }
            $x->setCellValue("A$con", "=A$f")->getStyle("A$con")->getFont()->setBold(true);
            $menos = $montos = '';
            foreach ($descuentos as $j => [$tipo, $horas, $t]) {
                $g = $con + $j;
                [$sobre, $signo] = ValorizacionProveedorItem::CONSIDERACIONES[$tipo] ?? ['horas', -1];
                self::pon($x, "B$g", self::consideracion($sobre, $signo, $c['moneda']));
                self::num($x, "C$g", $horas)->getFont()->getColor()->setRGB(self::AZUL);
                self::pon($x, "D$g", $t);
                $sobre === 'horas' ? $menos .= ($signo < 0 ? '-' : '+')."C$g" : $montos .= ($signo < 0 ? '-' : '+')."C$g";
            }
            $con += count($descuentos) - 1;
            if ($e['observacion']) {
                $con++;
                self::pon($x, "B$con", "Observación: {$e['observacion']}");
                $x->mergeCells("B$con:P$con")->getStyle("B$con")->getAlignment()->setWrapText(true)->setVertical('top');
                $x->getRowDimension($con)->setRowHeight(12 * max(1, (int) ceil(mb_strlen($e['observacion']) / 150)));
            }
            self::pon($x, "A$f", $e['codigo']);
            self::pon($x, "B$f", $e['equipo']);
            self::pon($x, "D$f", $c['moneda']);
            self::num($x, "E$f", $e['precio']);
            if ($e['horas_minimas'] !== null) {
                self::num($x, "F$f", $e['horas_minimas']);
                $x->setCellValue("L$f", $h['dias'] >= 28 ? "=ROUND(F$f*K$f/I$f,2)" : "=ROUND(F$f*K$f/30,2)");
            }
            $x->setCellValue("G$f", '=U10')->setCellValue("H$f", '=U11')->setCellValue("I$f", "=H$f-G$f+1");
            self::num($x, "J$f", $e['dias_no_disponibles']);
            $x->setCellValue("K$f", "=I$f-J$f")->setCellValue("M$f", "=K$f/I$f");
            if ($e['inicial'] !== null) {
                self::num($x, "N$f", $e['inicial']);
                self::num($x, "O$f", $e['final']);
            }
            $x->setCellValue("P$f", "=ROUND(O$f-N$f$menos,2)");
            abs($e['pagadas'] - $e['trabajadas']) < 0.005 ? $x->setCellValue("Q$f", "=P$f") : self::num($x, "Q$f", $e['pagadas']);
            if ($e['minimas_pagar'] !== null) {
                self::num($x, "R$f", $e['minimas_pagar']);
            }
            $x->setCellValue("S$f", "=ROUND(IF(R$f=\"\",Q$f,R$f)*E$f,2)");
            [$a, $b, $z] = [$tabla + 1, $tabla + 2, $tabla + 3];
            $x->setCellValue("T$f", "=ROUND(S$f*IF(ROUND(M$f,6)<0.8,U$z,IF(ROUND(M$f,6)<0.85,U$b,IF(ROUND(M$f,6)<0.9,U$a,0))),2)");
            $x->setCellValue("U$f", "=S$f-T$f$montos");
        }
        $u = $sub - 1;
        $x->getStyle("E15:U$u")->getNumberFormat()->setFormatCode('#,##0.00');
        $x->getStyle("G15:H$u")->getNumberFormat()->setFormatCode('dd/mm/yyyy');
        $x->getStyle("I15:I$u")->getNumberFormat()->setFormatCode('0');
        $x->getStyle("M15:M$u")->getNumberFormat()->setFormatCode('0.00%');
        $x->getStyle("A15:B$u")->getAlignment()->setWrapText(true);
        $x->getStyle("A15:U$u")->getAlignment()->setVertical('center');
        foreach (['E', 'F', 'J', 'N', 'O', 'R'] as $col) {
            $x->getStyle("{$col}15:$col$u")->getFont()->getColor()->setRGB(self::AZUL);
        }
        foreach (["E15:E$u", "G15:H$u", "N15:O$u"] as $r) {
            self::pinta($x, $r, 'D9D9D9');
        }
        $x->getStyle("A14:U$u")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);

        $linea = function (int $f, string $t, string $formula) use ($x) {
            self::pon($x, "R$f", $t, true);
            $x->setCellValue("U$f", $formula)->getStyle("U$f")->getFont()->setBold(true);
            $x->getStyle("U$f")->getNumberFormat()->setFormatCode('#,##0.00');
        };
        $linea($sub, 'Subtotal:', "=SUM(U15:U$u)");
        $suma = "U$sub";
        foreach (array_values($extra) as $i => [$t, $m, $signo]) {
            $linea($sub + 1 + $i, $t, '='.number_format($m, 2, '.', ''));
            $suma .= $signo.'U'.($sub + 1 + $i);
        }
        $linea($fIgv, 'IGV', "=ROUND(($suma)*T$fIgv,2)");
        $x->setCellValue("T$fIgv", '=Resumen!C'.(19 + $n + (self::conAjustes($h) ? 1 : 0)))->getStyle("T$fIgv")->getNumberFormat()->setFormatCode('0.##%');
        $linea($fIgv + 1, 'TOTAL', "=$suma+U$fIgv");
        self::pinta($x, 'R'.($fIgv + 1).':U'.($fIgv + 1), 'D9D9D9');
        self::pon($x, "R$tabla", 'Disponibilidad', true);
        self::pon($x, "U$tabla", 'Penalidad', true);
        foreach ([['85% a menos de 90%', 2], ['80% a menos de 85%', 1], ['Menor a 80%', 0]] as $i => [$t, $k]) {
            $f = $tabla + 1 + $i;
            self::pon($x, "R$f", $t);
            $x->setCellValue("U$f", HojaValorizacionProveedor::PENALIDADES[$k][1] / 100)->getStyle("U$f")->getNumberFormat()->setFormatCode('0.0%');
        }
        for ($f = $tabla; $f <= $tabla + 3; $f++) {
            $x->mergeCells("R$f:T$f");
        }
        $x->getStyle("R$tabla:U".($tabla + 3))->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);

        $f = max($con, $tabla + 3) + 5;
        self::firma($x, "D$f:G$f", $c['proveedor'], 'PROVEEDOR');
        if ($e = $d['firmas'][0] ?? null) {
            self::firma($x, "K$f:N$f", $e['nombre'], $e['accion'], $e['papel'], $e['cuando']);
        }
        self::pagina($x);

        return $filas;
    }

    private static function hojaResumen(Worksheet $x, array $d, array $filas): void
    {
        [$h, $c] = [$d['h'], $d['h']['contrato']];
        foreach ([9, 34, 11, 14, 14, 16, 14, 16, 14, 16, 14, 17] as $i => $a) {
            $x->getColumnDimensionByColumn($i + 1)->setWidth($a);
        }
        ReporteDiarioDocumento::logo($x, $d['empresa'], 'A1', 160, 52);
        self::pon($x, 'L1', "{$d['empresa']->razon_social} · RUC {$d['empresa']->ruc}", true)->getAlignment()->setHorizontal('right');
        self::pon($x, 'A2', 'HOJA RESUMEN DE VALORIZACIÓN', true)->getFont()->setSize(14);
        $x->mergeCells('A2:L2')->getStyle('A2')->getAlignment()->setHorizontal('center');
        $x->getRowDimension(2)->setRowHeight(24);
        self::pon($x, 'E3', 'PROYECTO:', true);
        self::pon($x, 'F3', $d['proyecto']->nombre, true);
        if ($d['sin_aprobar']) {
            self::pon($x, 'E4', $d['sin_aprobar'], true)->getFont()->getColor()->setRGB('C00000');
        }
        foreach (['A5' => 'VALORIZACIÓN N°:', 'E5' => 'PERIODO VALORIZADO', 'G5' => 'Del:', 'I5' => 'Al:', 'K5' => 'FECHA:', 'A6' => 'CONTRATISTA:', 'K6' => 'R.U.C. N°', 'A7' => 'DESCRIPCIÓN DEL SERVICIO:', 'A8' => 'MONTO TOTAL DEL CONTRATO:', 'E8' => '(+ I.G.V.)', 'I8' => 'MONEDA:', 'A9' => 'N° de Contrato:', 'G9' => 'Vigencia:', 'I9' => 'al'] as $k => $t) {
            self::pon($x, $k, $t, $k !== 'E8' && $k !== 'I9');
        }
        foreach (['C5' => str_pad((string) $h['numero'], 3, '0', STR_PAD_LEFT), 'C6' => $c['proveedor'], 'L6' => $c['proveedor_ruc'], 'C7' => $c['descripcion'], 'J8' => $c['moneda'], 'C9' => $c['numero']] as $k => $t) {
            self::pon($x, $k, $t, true)->getFont()->getColor()->setRGB(self::AZUL);
        }
        foreach (['H5' => $h['desde'], 'J5' => $h['hasta'], 'L5' => $h['fecha'], 'H9' => $c['desde'], 'J9' => $c['hasta']] as $k => $f) {
            self::fecha($x, $k, $f)->getFont()->setBold(true)->getColor()->setRGB(self::AZUL);
        }
        $x->getStyle('A5:L9')->getAlignment()->setHorizontal('left');

        foreach (['D11:F11' => 'PRESUPUESTO', 'G11:H11' => 'ACUMULADO ANTERIOR', 'I11:J11' => 'PERIODO ACTUAL', 'K11:L11' => 'ACUMULADO ACTUAL'] as $r => $t) {
            self::pon($x, explode(':', $r)[0], $t);
            $x->mergeCells($r);
        }
        foreach (['ÍTEM', 'CONCEPTO', 'UNID', 'Cantidad', 'Costo Unitario', 'Total', 'Cantidad', 'Monto', 'Cantidad', 'Monto', 'Cantidad', 'Monto'] as $i => $t) {
            $x->setCellValueExplicit([$i + 1, 12], $t, DataType::TYPE_STRING);
        }
        self::pinta($x, 'D11:L11', 'C0C0C0');
        self::pinta($x, 'A12:L12', 'C0C0C0');
        self::pinta($x, 'I11:J12', 'FFC000');
        $x->getStyle('A11:L13')->getFont()->setBold(true);
        $x->getStyle('A11:L12')->getAlignment()->setHorizontal('center');
        $x->setCellValue('A13', 1);
        self::pon($x, 'B13', 'ALQUILER DE EQUIPOS', true);
        foreach ($h['resumen'] as $k => $r) {
            [$f, $e] = [14 + $k, $filas[$k]];
            self::pon($x, "A$f", '1.'.($k + 1));
            self::pon($x, "B$f", $r['concepto'])->getAlignment()->setWrapText(true);
            self::pon($x, "C$f", $r['unidad'])->getAlignment()->setHorizontal('center');
            foreach (['D' => $r['contratado']['cantidad'], 'E' => $r['contratado']['precio'], 'G' => $r['anterior']['cantidad'], 'H' => $r['anterior']['monto']] as $col => $val) {
                self::num($x, "$col$f", $val)->getFont()->getColor()->setRGB(self::AZUL);
            }
            $q = self::EQ;
            $x->setCellValue("F$f", "=ROUND(D$f*E$f,2)")->setCellValue("I$f", "=IF({$q}R$e=\"\",{$q}Q$e,{$q}R$e)")->setCellValue("J$f", "={$q}S$e")->setCellValue("K$f", "=G$f+I$f")->setCellValue("L$f", "=H$f+J$f");
        }
        $u = 13 + count($filas);
        $x->getStyle("A13:A$u")->getAlignment()->setHorizontal('center');
        $t = $u + 1; // Total, penalidad, adelanto, amortización, a facturar, IGV y a pagar
        $z = self::conAjustes($h) ? 1 : 0; // la línea de otras consideraciones solo sale si hay
        foreach (['Total', 'PENALIDAD POR DISPONIBILIDAD', ...($z ? ['OTRAS CONSIDERACIONES'] : []), 'ADELANTO', 'AMORTIZACIÓN DEL ADELANTO', 'Total a Facturar', 'IGV', 'TOTAL A PAGAR (Inc. IGV)'] as $i => $n) {
            self::pon($x, 'A'.($t + $i), $n);
            if ($n !== 'IGV') {
                $x->mergeCells('A'.($t + $i).':C'.($t + $i));
            }
        }
        [$pen, $ade, $amo, $fac, $igv, $pag] = [$t + 1, $t + 2 + $z, $t + 3 + $z, $t + 4 + $z, $t + 5 + $z, $t + 6 + $z];
        $aju = $t + 2;
        $x->mergeCells("A$igv:B$igv");
        $x->setCellValue("C$igv", $c['igv'] / 100)->getStyle("C$igv")->getFont()->getColor()->setRGB(self::AZUL);
        foreach (range('G', 'L') as $col) {
            $x->setCellValue("$col$t", "=SUM({$col}14:$col$u)");
        }
        $x->setCellValue("F$t", "=SUM(F14:F$u)");
        foreach (['F' => 'contratado', 'H' => 'anterior', 'J' => 'actual', 'L' => null] as $col => $k) {
            foreach ([$pen => 'penalidad'] + ($z ? [$aju => 'ajustes'] : []) + [$ade => 'adelanto', $amo => 'amortizacion'] as $f => $campo) {
                $k === null ? $x->setCellValue("L$f", "=H$f+J$f") : self::num($x, "$col$f", $h['pie'][$k][$campo] ?? 0)->getFont()->getColor()->setRGB(self::AZUL);
            }
            $x->setCellValue("$col$fac", "=$col$t-$col$pen".($z ? "+$col$aju" : '')."+$col$ade-$col$amo");
            // El acumulado suma los IGV de cada valorización, que ya están redondeados.
            $x->setCellValue("$col$igv", $k === null ? "=H$igv+J$igv" : "=ROUND($col$fac*\$C\$$igv,2)");
            $x->setCellValue("$col$pag", "=$col$fac+$col$igv");
        }
        $x->setCellValue("J$pen", '=SUM('.self::EQ."T{$filas[0]}:T".end($filas).')')->getStyle("J$pen")->getFont()->getColor()->setRGB('000000');
        if ($z) {
            [$a, $b, $q] = [$filas[0], end($filas), self::EQ];
            $x->setCellValue("J$aju", "=SUM({$q}U$a:U$b)-SUM({$q}S$a:S$b)+SUM({$q}T$a:T$b)")->getStyle("J$aju")->getFont()->getColor()->setRGB('000000');
        }
        // El IGV anterior es la suma de los ya redondeados.
        self::num($x, "H$igv", $h['pie']['anterior']['igv']);
        $x->getStyle("D14:L$pag")->getNumberFormat()->setFormatCode('#,##0.00');
        $x->getStyle("C$igv")->getNumberFormat()->setFormatCode('0.##%');
        $x->getStyle("A$t:L$pag")->getFont()->setBold(true);
        self::pinta($x, "I14:J$pag", 'DAF0D0');
        $x->getStyle("A12:L$pag")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        $x->getStyle('D11:L11')->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        $x->setCellValue('C8', "=F$t")->getStyle('C8')->getNumberFormat()->setFormatCode('#,##0.00');
        $x->mergeCells('C8:D8')->getStyle('C8')->getFont()->setBold(true);

        $f = $pag + 1;
        foreach ($d['notas'] as $nota) {
            $f++;
            self::pon($x, "A$f", $nota)->getFont()->getColor()->setRGB('C00000');
        }
        $f += 5;
        $sitios = count($d['firmas']) > 2 ? ['A:B', 'D:E', 'G:H', 'J:L'] : ['A:B', 'E:G', 'J:L'];
        foreach ($d['firmas'] as $i => $e) {
            self::firma($x, str_replace(':', "$f:", $sitios[$i]).$f, $e['nombre'], $e['accion'], $e['papel'], $e['cuando']);
        }
        self::firma($x, str_replace(':', "$f:", end($sitios)).$f, $c['proveedor'], 'PROVEEDOR');
        self::pagina($x);
    }

    // ── Ayudas ──

    /** ¿Hay consideraciones en monto en este periodo o en los anteriores? */
    public static function conAjustes(array $h): bool
    {
        return collect(['anterior', 'actual'])->contains(fn ($k) => abs($h['pie'][$k]['ajustes'] ?? 0) >= 0.005) || collect($h['equipos'])->flatMap(fn ($e) => $e['consideraciones'] ?? [])->contains(fn ($c) => str_ends_with($c['tipo'], 'monto'));
    }

    public static function consideracion(string $sobre, int $signo, string $moneda): string
    {
        return $sobre === 'horas' ? ($signo < 0 ? 'No se considera (HM):' : 'Se agrega (HM):') : ($signo < 0 ? "Se descuenta ($moneda):" : "Se agrega ($moneda):");
    }

    private static function pon(Worksheet $x, string $celda, ?string $t, bool $negrita = false)
    {
        $x->setCellValueExplicit($celda, (string) $t, DataType::TYPE_STRING);
        $e = $x->getStyle($celda);
        $e->getFont()->setBold($negrita);

        return $e;
    }

    private static function num(Worksheet $x, string $celda, float $v)
    {
        $e = $x->setCellValue($celda, $v)->getStyle($celda);
        $e->getNumberFormat()->setFormatCode('#,##0.00');

        return $e;
    }

    private static function fecha(Worksheet $x, string $celda, string $f)
    {
        $e = $x->setCellValue($celda, Date::stringToExcel($f))->getStyle($celda);
        $e->getNumberFormat()->setFormatCode('dd/mm/yyyy');

        return $e;
    }

    private static function pinta(Worksheet $x, string $rango, string $color): void
    {
        $x->getStyle($rango)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($color);
    }

    /** Línea para firmar, con el nombre, su cargo y, si ya lo hizo en el sistema, cuándo. */
    private static function firma(Worksheet $x, string $rango, string $nombre, string $accion, string $cargo = '', ?string $cuando = null): void
    {
        [$a, $b] = explode(':', $rango);
        $f = (int) preg_replace('/\D/', '', $a);
        [$a, $b] = [preg_replace('/\d/', '', $a), preg_replace('/\d/', '', $b)];
        foreach ([[$nombre, true], [$accion, false], [$cargo, false], [$cuando ? "En el sistema: $cuando" : '', false]] as $i => [$t, $negrita]) {
            self::pon($x, $a.($f + $i), $t, $negrita)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setWrapText(true);
            $x->mergeCells($a.($f + $i).":$b".($f + $i));
        }
        $x->getStyle($rango)->getBorders()->getTop()->setBorderStyle(Border::BORDER_THIN);
    }

    private static function pagina(Worksheet $x): void
    {
        $x->setShowGridlines(false);
        $x->getPageSetup()->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)->setPaperSize(PageSetup::PAPERSIZE_A4)->setFitToWidth(1)->setFitToHeight(0);
        $x->getPageMargins()->setTop(0.4)->setBottom(0.4)->setLeft(0.3)->setRight(0.3);
    }

    private static function nombre(array $h): string
    {
        return Str::slug('valorizacion-equipos-'.str_pad((string) $h['numero'], 2, '0', STR_PAD_LEFT)."-{$h['contrato']['proveedor']}-{$h['desde']}-{$h['hasta']}");
    }
}
