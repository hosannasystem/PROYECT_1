<?php

namespace App\Services;

use App\Models\Empresa;
use App\Models\Proyecto;
use Illuminate\Support\Carbon;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/** El reporte de lo valorizado (ReporteValorizado) en Excel, con sus gráficos, y en PDF. */
class ReporteValorizadoDocumento extends ReporteObraDocumento
{
    /** Las partidas que entran en el PDF; en el Excel van todas. */
    private const EN_PDF = 15;

    public const ESTADOS = ['abierta' => 'ABIERTA', 'observada' => 'OBSERVADA', 'cerrada' => 'CERRADA', 'conforme' => 'CONFORME'];

    /** clave del pago => [título, signo] */
    public const PAGO = ['valorizacion' => ['VALORIZADO', 1], 'reajustes' => ['REAJUSTES', 1], 'directo' => ['ADELANTO DIRECTO', -1], 'materiales' => ['ADELANTO MATERIALES', -1], 'deductivos' => ['DEDUCTIVOS', -1],
        'neta' => ['NETA SIN IGV', 1], 'igv' => ['IGV', 1], 'total' => ['TOTAL CON IGV', 1], 'retencion' => ['RETENCIÓN', -1], 'cancelar' => ['A CANCELAR', 1]];

    /** @return array{nombre: string, contenido: string} */
    public static function pdf(Proyecto $proyecto, array $d): array
    {
        return ['nombre' => self::nombre('valorizado', $d).'.pdf', 'contenido' => ResumenMetradosDocumento::imprimir(self::html($proyecto, $d), true)];
    }

    public static function html(Proyecto $proyecto, array $d): string
    {
        $empresa = Empresa::findOrFail($proyecto->empresa_id);

        return view('documentos.reporte-valorizado', $d + [
            'empresa' => $empresa, 'logo' => ReporteListadoPdf::logoEnLinea($empresa), 'simbolo' => self::simbolo($d), 'tope' => self::EN_PDF, 'notas' => self::notas($d), 'columnas' => self::PAGO, 'estados' => self::ESTADOS,
            'm' => fn ($n) => number_format((float) $n, 2), 'pct' => fn ($n) => $n === null ? '—' : number_format($n, 2).' %', 'f' => fn (string $x) => Carbon::parse($x)->format('d/m/Y'),
        ])->render();
    }

    /** @return array{nombre: string, contenido: string} */
    public static function excel(Proyecto $proyecto, array $d): array
    {
        $empresa = Empresa::findOrFail($proyecto->empresa_id);
        $libro = new Spreadsheet;
        $libro->getDefaultStyle()->getFont()->setName('Arial')->setSize(9);
        $s = self::simbolo($d);
        $vals = $d['valorizaciones'];

        // Resultado
        $h = $libro->getActiveSheet()->setTitle('RESULTADO');
        $t = self::cabecera($h, $empresa, $d, 'REPORTE DE LO VALORIZADO', 'I', [30, 13, 17, 17, 17, 17, 17, 17]) + 6;
        foreach (['CONTRATO (SIN IGV)' => 'contrato', 'VALORIZADO EN ESTAS FECHAS' => 'periodo', 'VALORIZADO ACUMULADO' => 'acumulado', 'SALDO POR VALORIZAR' => 'saldo'] as $que => $c) {
            $f = ($f ?? 7) + 1;
            self::texto($h, "B$f", "$que ($s)")->getFont()->setBold(true);
            $h->setCellValue("D$f", (float) $d['total'][$c])->getStyle("D$f")->getNumberFormat()->setFormatCode('#,##0.00');
        }
        self::texto($h, 'B'.($t - 1), 'VALORIZADO CONTRA GASTADO')->getFont()->setBold(true);
        self::titulos($h, $t, ['VALORIZACIÓN', 'ESTADO', "VALORIZADO NETO ($s)", 'GASTADO EN SUS FECHAS', 'RESULTADO', 'NETO ACUMULADO', 'GASTADO ACUMULADO', 'RESULTADO ACUMULADO']);
        $z = self::porValorizacion($h, $t, $vals, 'I', function (int $f, array $v) use ($h, $t) {
            self::texto($h, "C$f", self::ESTADOS[$v['estado']]);
            $h->setCellValue("D$f", (float) $v['neto'])->setCellValue("E$f", (float) $v['gastado'])->setCellValue("F$f", "=D$f-E$f")
                // La primera trae lo de antes de estas fechas.
                ->setCellValue("G$f", $f === $t + 1 ? (float) $v['neto_acumulado'] : '=G'.($f - 1)."+D$f")->setCellValue("H$f", $f === $t + 1 ? (float) $v['gastado_acumulado'] : '=H'.($f - 1)."+E$f")->setCellValue("I$f", "=G$f-H$f");
        }, ['D', 'E', 'F']);
        foreach (self::notas($d) as $i => $nota) {
            self::texto($h, 'B'.($z + 2 + $i), $nota)->getFont()->setItalic(true);
        }
        $a = $z + 3 + count(self::notas($d));
        $n = $vals->count();
        $ref = fn (string $hoja, string $c, int $t) => "'$hoja'!\$$c\$".($t + 1).":\$$c\$".($t + $n);
        if ($n) {
            self::grafico($h, 'Valorizado contra gastado', ["B$a", 'I'.($a + 18)], $ref('RESULTADO', 'B', $t), ["RESULTADO!\$D\$$t" => $ref('RESULTADO', 'D', $t), "RESULTADO!\$E\$$t" => $ref('RESULTADO', 'E', $t)], $n, ['059669', '4F46E5']);
        }

        // Avance
        $h = $libro->createSheet()->setTitle('AVANCE');
        $t = self::cabecera($h, $empresa, $d, 'PROGRAMADO CONTRA EJECUTADO', 'I', [30, 15, 15, 17, 15, 15, 17, 14]);
        self::titulos($h, $t, ['VALORIZACIÓN', 'PROGRAMADO EN EL PERIODO', 'PROGRAMADO ACUMULADO', "PROGRAMADO ACUMULADO ($s)", 'EJECUTADO EN EL PERIODO', 'EJECUTADO ACUMULADO', "EJECUTADO ACUMULADO ($s)", 'DIFERENCIA']);
        if ($d['avisos']['sin_cronograma']) {
            self::texto($h, 'B'.($t + 1), 'La obra no tiene un cronograma conforme para comparar.')->getFont()->setItalic(true);
        } else {
            $z = self::porValorizacion($h, $t, $vals, 'I', function (int $f, array $v) use ($h) {
                foreach (['C' => 'programado', 'F' => 'ejecutado'] as $c => $que) {
                    $x = $v[$que];
                    $h->setCellValue("$c$f", $x['periodo'] / 100)->setCellValue(chr(ord($c) + 1).$f, $x['acumulado'] / 100)->setCellValue(chr(ord($c) + 2).$f, (float) $x['monto_acumulado']);
                }
                $h->setCellValue("I$f", "=G$f-D$f");
            });
            foreach (['C', 'D', 'F', 'G', 'I'] as $c) {
                $h->getStyle("$c".($t + 1).":$c$z")->getNumberFormat()->setFormatCode('0.00%');
            }
            if ($n) {
                self::grafico($h, 'Avance acumulado', ['B'.($z + 2), 'I'.($z + 20)], $ref('AVANCE', 'B', $t), ["AVANCE!\$D\$$t" => $ref('AVANCE', 'D', $t), "AVANCE!\$G\$$t" => $ref('AVANCE', 'G', $t)], $n, ['C7D2FE', '059669'], '0%');
            }
        }

        // Cobro
        $h = $libro->createSheet()->setTitle('COBRO');
        $ultima = chr(ord('B') + count(self::PAGO));
        $t = self::cabecera($h, $empresa, $d, 'DE LO VALORIZADO A LO QUE SE COBRA', $ultima, [30, ...array_fill(0, count(self::PAGO), 15)]);
        self::titulos($h, $t, ["VALORIZACIÓN ($s)", ...array_column(self::PAGO, 0)]);
        $cols = array_combine(array_keys(self::PAGO), range('C', $ultima));
        $z = self::porValorizacion($h, $t, $vals, $ultima, function (int $f, array $v) use ($h, $cols) {
            foreach ($cols as $c => $col) {
                $h->setCellValue("$col$f", match ($c) {
                    'neta' => "=SUM({$cols['valorizacion']}$f:{$cols['deductivos']}$f)", 'total' => "={$cols['neta']}$f+{$cols['igv']}$f", 'cancelar' => "={$cols['total']}$f+{$cols['retencion']}$f",
                    default => self::PAGO[$c][1] * (float) $v['pago'][$c],
                });
            }
        }, array_values($cols));
        foreach ($d['adelantos'] as $i => $x) {
            $f = $z + 2 + $i;
            self::texto($h, "B$f", $x['clave'] === 'directo' ? 'ADELANTO DIRECTO' : 'ADELANTO DE MATERIALES')->getFont()->setBold(true);
            self::texto($h, "C$f", 'Recibido '.number_format((float) $x['recibido'], 2).' · Descontado '.number_format((float) $x['descontado'], 2).' · Falta descontar '.number_format((float) $x['saldo'], 2));
        }

        // Partidas
        $h = $libro->createSheet()->setTitle('PARTIDAS');
        $t = self::cabecera($h, $empresa, $d, 'VALORIZADO POR PARTIDA (COSTO DIRECTO)', 'H', [18, 56, 16, 16, 16, 16, 11]);
        self::titulos($h, $t, ['ÍTEM', "DESCRIPCIÓN ($s)", 'PRESUPUESTO', 'EN ESTAS FECHAS', 'ACUMULADO', 'FALTA VALORIZAR', '% AVANCE']);
        $f = $t;
        foreach ($d['partidas'] as $x) {
            $f++;
            self::texto($h, "B$f", $x['item']);
            self::texto($h, "C$f", $x['descripcion'])->getAlignment()->setWrapText(true);
            foreach (['D' => 'presupuesto', 'E' => 'periodo', 'F' => 'acumulado', 'G' => 'saldo'] as $c => $campo) {
                $h->setCellValue("$c$f", (float) $x[$campo]);
            }
            $h->setCellValue("H$f", "=IF(D$f>0,F$f/D$f,\"\")");
        }
        $z = $f + 1;
        self::texto($h, "B$z", 'TOTAL');
        foreach (['D', 'E', 'F', 'G'] as $c) {
            $h->setCellValue("$c$z", $f === $t ? 0 : "=SUM($c".($t + 1).":$c$f)");
        }
        $h->setCellValue("H$z", "=IF(D$z>0,F$z/D$z,\"\")");
        self::cuadro($h, 'B'.($t + 1).":H$z", "B$z:H$z", 'D'.($t + 1).":G$z");
        $h->getStyle('H'.($t + 1).":H$z")->getNumberFormat()->setFormatCode('0.00%');
        $h->freezePane('D'.($t + 1));

        return self::guardar($libro, self::nombre('valorizado', $d));
    }

    /** Una fila por valorización y, si se piden, los totales de esas columnas. Devuelve la última fila. */
    private static function porValorizacion(Worksheet $h, int $t, iterable $vals, string $ultima, callable $llenar, array $suman = []): int
    {
        $f = $t;
        foreach ($vals as $v) {
            $f++;
            self::texto($h, "B$f", "Val. {$v['numero']} (".Carbon::parse($v['desde'])->format('d/m/y').' al '.Carbon::parse($v['hasta'])->format('d/m/y').')');
            $llenar($f, $v);
        }
        if ($f === $t) {
            self::texto($h, 'B'.++$f, 'Ninguna cierra en estas fechas')->getFont()->setItalic(true);

            return $f;
        }
        $z = $f;
        if ($suman) {
            $z++;
            self::texto($h, "B$z", 'TOTAL');
            foreach ($suman as $c) {
                $h->setCellValue("$c$z", "=SUM($c".($t + 1).":$c$f)");
            }
        }
        self::cuadro($h, 'B'.($t + 1).":$ultima$z", $suman ? "B$z:$ultima$z" : 'B1:B1', 'C'.($t + 1).":$ultima$z");

        return $z;
    }

    /** @return list<string> lo que hay que saber para leer las cifras */
    private static function notas(array $d): array
    {
        $a = $d['avisos'];
        $m = fn (string $n) => self::simbolo($d).' '.number_format((float) $n, 2);

        return array_values(array_filter([
            'Montos sin IGV, salvo donde se dice. Cada valorización cuenta en la fecha en que cierra; contra ella va lo gastado en sus mismas fechas. El neto suma los reajustes y resta los deductivos.',
            count($a['sin_cerrar']) ? 'Sin cerrar, todavía pueden cambiar: '.collect($a['sin_cerrar'])->map(fn ($n) => "Val. $n")->join(', ').'.' : null,
            $a['sin_gastos'] ? 'La obra todavía no tiene gastos generales en su presupuesto: solo se valoriza el costo directo.' : null,
            bccomp($a['gasto_espera'], '0', 2) !== 0 || bccomp($a['avance_espera'], '0', 2) !== 0 ? 'Todavía no entra en ninguna valorización: '.$m($a['gasto_espera']).' gastados y '.$m($a['avance_espera']).' de avance a costo directo'.($a['corte'] ? ', después del '.Carbon::parse($a['corte'])->format('d/m/Y') : '').'.' : null,
            count($a['sin_planilla']) ? 'Parte de la mano de obra es un estimado con el precio del APU, porque falta su planilla.' : null,
            $a['sin_cambio'] ? "Falta el tipo de cambio de {$a['sin_cambio']} compras en otra moneda: no están en lo gastado." : null,
        ]));
    }
}
