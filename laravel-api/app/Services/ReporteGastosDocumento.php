<?php

namespace App\Services;

use App\Models\Empresa;
use App\Models\Proyecto;
use Illuminate\Support\Carbon;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/** El reporte de gastos (ReporteGastos) en Excel, con sus gráficos, y en PDF. */
class ReporteGastosDocumento extends ReporteObraDocumento
{
    /** Las partidas y proveedores que entran en el PDF; en el Excel van todos. */
    private const EN_PDF = 15;

    /** @return array{nombre: string, contenido: string} */
    public static function pdf(Proyecto $proyecto, array $d): array
    {
        return ['nombre' => self::nombre('gastos', $d).'.pdf', 'contenido' => ResumenMetradosDocumento::imprimir(self::html($proyecto, $d), true)];
    }

    public static function html(Proyecto $proyecto, array $d): string
    {
        $empresa = Empresa::findOrFail($proyecto->empresa_id);

        return view('documentos.reporte-gastos', $d + [
            'empresa' => $empresa, 'logo' => ReporteListadoPdf::logoEnLinea($empresa), 'simbolo' => self::simbolo($d), 'tope' => self::EN_PDF, 'notas' => self::notas($d),
            'm' => fn ($n) => number_format((float) $n, 2), 'pct' => fn ($n) => $n === null ? '—' : number_format($n, 2).' %',
            'cuando' => fn (string $k) => self::cuando($k), 'f' => fn (string $x) => Carbon::parse($x)->format('d/m/Y'),
        ])->render();
    }

    /** @return array{nombre: string, contenido: string} */
    public static function excel(Proyecto $proyecto, array $d): array
    {
        $empresa = Empresa::findOrFail($proyecto->empresa_id);
        $libro = new Spreadsheet;
        $libro->getDefaultStyle()->getFont()->setName('Arial')->setSize(9);
        $s = self::simbolo($d);
        $cifras = ['PRESUPUESTO' => 'presupuesto', 'GASTADO EN ESTAS FECHAS' => 'periodo', 'GASTADO ACUMULADO' => 'acumulado', 'EN TRÁMITE' => 'tramite'];

        $h = $libro->getActiveSheet()->setTitle('RESUMEN');
        $f = self::cabecera($h, $empresa, $d, 'REPORTE DE GASTOS', 'H', [34, 18, 18, 18, 18, 18, 12]);
        $z = self::contraPresupuesto($h, $f, ["GRUPO ($s)" => 'texto'], $cifras, $d['grupos']);
        foreach (self::notas($d) as $i => $nota) {
            self::texto($h, 'B'.($z + 2 + $i), $nota)->getFont()->setItalic(true);
        }
        $a = $z + 3 + count(self::notas($d));
        if ($d['grupos']->isNotEmpty()) {
            self::grafico($h, 'Presupuesto contra gastado acumulado', ["B$a", 'H'.($a + 18)], "RESUMEN!\$B\$".($f + 1).":\$B\$".($z - 1), ["RESUMEN!\$C\$$f" => "RESUMEN!\$C\$".($f + 1).":\$C\$".($z - 1), "RESUMEN!\$E\$$f" => "RESUMEN!\$E\$".($f + 1).":\$E\$".($z - 1)], $d['grupos']->count());
        }

        $hoja = $d['por'] === 'dia' ? 'POR DÍA' : 'POR MES';
        $h = $libro->createSheet()->setTitle($hoja);
        $grupos = $d['grupos']->filter(fn ($g) => bccomp($g['periodo'], '0', 2) !== 0)->values();
        $ultima = chr(ord('C') + $grupos->count() + 1);
        $f = self::cabecera($h, $empresa, $d, "GASTO $hoja", $ultima, [16, ...array_fill(0, $grupos->count() + 2, 16)], 'C');
        self::titulos($h, $f, [$d['por'] === 'dia' ? 'DÍA' : 'MES', ...$grupos->map(fn ($g) => mb_strtoupper($g['texto']))->all(), "TOTAL ($s)", 'ACUMULADO']);
        $t = $f;
        [$cT, $cA, $cZ] = [chr(ord($ultima) - 1), $ultima, chr(ord($ultima) - 2)];
        $previo = bcsub($d['tiempo'][0]['acumulado'] ?? '0', $d['tiempo'][0]['monto'] ?? '0', 2);
        foreach ($d['tiempo'] as $x) {
            $f++;
            self::texto($h, "B$f", self::cuando($x['clave']));
            foreach ($grupos as $i => $g) {
                $h->setCellValue(chr(ord('C') + $i).$f, (float) ($x['grupos']->{$g['clave']} ?? 0));
            }
            $h->setCellValue("$cT$f", $grupos->isEmpty() ? 0 : "=SUM(C$f:$cZ$f)")->setCellValue("$cA$f", ($f === $t + 1 ? '='.(float) $previo : "=$cA".($f - 1))."+$cT$f");
        }
        $z = $f + 1;
        self::texto($h, "B$z", 'TOTAL');
        foreach (range('C', $cT) as $c) {
            $h->setCellValue("$c$z", "=SUM($c".($t + 1).":$c$f)");
        }
        self::cuadro($h, 'B'.($t + 1).":$ultima$z", "B$z:$ultima$z", 'C'.($t + 1).":$ultima$z");
        $ref = fn (string $c) => "'$hoja'!\$$c\$".($t + 1).":\$$c\$$f";
        self::grafico($h, 'Gasto '.mb_strtolower($hoja), ['B'.($z + 2), ($ultima > 'I' ? $ultima : 'I').($z + 20)], $ref('B'), ["'$hoja'!\$$cT\$$t" => $ref($cT)], $d['tiempo']->count());
        $h->freezePane('C'.($t + 1));

        foreach (['PARTIDAS' => 'partidas', 'GASTOS GENERALES' => 'gastos'] as $nombre => $c) {
            $h = $libro->createSheet()->setTitle($nombre);
            $f = self::cabecera($h, $empresa, $d, $c === 'partidas' ? 'GASTO POR PARTIDA' : 'GASTO POR LÍNEA DE GASTOS GENERALES', 'I', [18, 56, 16, 16, 16, 16, 16, 11]);
            self::contraPresupuesto($h, $f, ['ÍTEM' => 'item', "DESCRIPCIÓN ($s)" => 'descripcion'], $cifras, $d[$c]);
            $h->freezePane('D'.($f + 1));
        }
        self::compras($libro->createSheet()->setTitle('PROVEEDORES'), $empresa, $d, 'COMPRAS POR PROVEEDOR', ['PROVEEDOR' => 'proveedor', 'ÓRDENES' => 'ordenes'], $d['proveedores']);
        self::compras($libro->createSheet()->setTitle('FUERA DE PRESUPUESTO'), $empresa, $d, 'COMPRAS FUERA DE PRESUPUESTO', ['DE DÓNDE SALE' => 'texto', 'COMPRAS' => 'compras'], $d['fuera']);
        $libro->setActiveSheetIndex(0);

        return self::guardar($libro, self::nombre('gastos', $d));
    }

    /** @return list<string> lo que hay que saber para leer las cifras */
    private static function notas(array $d): array
    {
        $a = $d['avisos'];

        return array_values(array_filter([
            'Montos sin IGV. El acumulado, lo que está en trámite y el saldo son hasta el '.Carbon::parse($d['hasta'])->format('d/m/Y').'. Las compras van en la fecha de su orden; las planillas se reparten por igual entre los días de su quincena o mes.',
            $a['sin_cambio'] ? "Faltan sumar {$a['sin_cambio']} compras en otra moneda: no hay tipo de cambio de su fecha." : null,
            count($a['sin_planilla']) ? 'La mano de obra de las quincenas sin planilla es un estimado con el precio del APU.' : null,
            $a['personal_en_total'] ? 'El pago del personal de las planillas mensuales está en el total de gastos generales y no en sus líneas.' : null,
        ]));
    }

    /**
     * Un cuadro de lo presupuestado contra lo gastado, con el saldo y el total en fórmulas. Devuelve la fila del total.
     *
     * @param  array<string, string>  $textos  título => campo
     * @param  array<string, string>  $cifras
     */
    private static function contraPresupuesto(Worksheet $h, int $t, array $textos, array $cifras, iterable $filas): int
    {
        self::titulos($h, $t, [...array_keys($textos), ...array_keys($cifras), 'SALDO', '% GASTADO']);
        $c = array_map(fn ($i) => chr(ord('B') + count($textos) + $i), range(0, 5));
        $cierre = fn (int $f) => $h->setCellValue("$c[4]$f", "=$c[0]$f-$c[2]$f-$c[3]$f")->setCellValue("$c[5]$f", "=IF($c[0]$f>0,$c[2]$f/$c[0]$f,\"\")");
        $f = $t;
        foreach ($filas as $x) {
            $f++;
            foreach (array_values($textos) as $i => $campo) {
                self::texto($h, chr(ord('B') + $i).$f, $x[$campo])->getAlignment()->setWrapText(true);
            }
            foreach (array_values($cifras) as $i => $campo) {
                $h->setCellValue($c[$i].$f, (float) $x[$campo]);
            }
            $cierre($f);
            if (bccomp($x['saldo'], '0', 2) < 0) {
                $h->getStyle("$c[4]$f")->getFont()->setBold(true)->getColor()->setRGB('C00000');
            }
        }
        $z = $f + 1;
        self::texto($h, "B$z", 'TOTAL');
        foreach (array_slice($c, 0, 4) as $k) {
            $h->setCellValue("$k$z", $f === $t ? 0 : "=SUM($k".($t + 1).":$k$f)");
        }
        $cierre($z);
        self::cuadro($h, 'B'.($t + 1).":$c[5]$z", "B$z:$c[5]$z", "$c[0]".($t + 1).":$c[4]$z");
        $h->getStyle("$c[5]".($t + 1).":$c[5]$z")->getNumberFormat()->setFormatCode('0.00%');

        return $z;
    }

    private static function compras(Worksheet $h, Empresa $empresa, array $d, string $titulo, array $textos, iterable $filas): void
    {
        $t = self::cabecera($h, $empresa, $d, $titulo, 'E', [60, 14, 22, 22]);
        [$nombre, $cuantas] = array_values($textos);
        self::titulos($h, $t, [...array_keys($textos), 'GASTADO ('.self::simbolo($d).')', 'EN TRÁMITE']);
        $f = $t;
        foreach ($filas as $x) {
            $f++;
            self::texto($h, "B$f", $x[$nombre])->getAlignment()->setWrapText(true);
            $h->setCellValue("C$f", $x[$cuantas])->setCellValue("D$f", (float) $x['gastado'])->setCellValue("E$f", (float) $x['tramite']);
        }
        $z = $f + 1;
        self::texto($h, "B$z", 'TOTAL');
        foreach (['D', 'E'] as $c) {
            $h->setCellValue("$c$z", $f === $t ? 0 : "=SUM($c".($t + 1).":$c$f)");
        }
        self::cuadro($h, 'B'.($t + 1).":E$z", "B$z:E$z", 'D'.($t + 1).":E$z");
    }
}
