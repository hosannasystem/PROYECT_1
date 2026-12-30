<?php

namespace App\Services;

use App\Models\Empresa;
use App\Models\Proyecto;
use Illuminate\Support\Carbon;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/** El reporte del personal (ReportePersonal) en Excel, con sus gráficos, y en PDF. */
class ReportePersonalDocumento extends ReporteObraDocumento
{
    /** Las partidas que entran en el PDF; en el Excel van todas. */
    private const EN_PDF = 15;

    /** @return array{nombre: string, contenido: string} */
    public static function pdf(Proyecto $proyecto, array $d): array
    {
        return ['nombre' => self::nombre('personal', $d).'.pdf', 'contenido' => ResumenMetradosDocumento::imprimir(self::html($proyecto, $d), true)];
    }

    public static function html(Proyecto $proyecto, array $d): string
    {
        $empresa = Empresa::findOrFail($proyecto->empresa_id);

        return view('documentos.reporte-personal', $d + [
            'empresa' => $empresa, 'logo' => ReporteListadoPdf::logoEnLinea($empresa), 'tope' => self::EN_PDF, 'notas' => self::notas($d), 'que' => self::quincena(...), 'cuando' => self::cuando(...),
            'm' => fn ($n) => $n === null ? '—' : number_format((float) $n, 2), 'n' => self::numero(...), 'pct' => fn ($n) => $n === null ? '—' : number_format($n, 1).' %', 'f' => fn (string $x) => Carbon::parse($x)->format('d/m/Y'),
        ])->render();
    }

    /** @return array{nombre: string, contenido: string} */
    public static function excel(Proyecto $proyecto, array $d): array
    {
        $empresa = Empresa::findOrFail($proyecto->empresa_id);
        $libro = new Spreadsheet;
        $libro->getDefaultStyle()->getFont()->setName('Arial')->setSize(9);
        $hoja = fn (string $nombre) => ($libro->getSheetCount() === 1 && $libro->getActiveSheet()->getTitle() === 'Worksheet' ? $libro->getActiveSheet() : $libro->createSheet())->setTitle($nombre);
        $t = $d['total'];

        // Resumen
        $h = $hoja('RESUMEN');
        $a = self::cabecera($h, $empresa, $d, 'REPORTE DEL PERSONAL', 'F', [34, 16, 16, 16, 16]) - 1;
        foreach (['PERSONAS QUE TRABAJARON' => [$t['personas'], '0'], 'PROMEDIO DE PERSONAS POR DÍA' => [$t['promedio'], '0.0'], 'HORAS TRABAJADAS' => [(float) $t['horas'], '#,##0.00'], 'ASISTENCIA' => [$t['porcentaje'] === null ? null : $t['porcentaje'] / 100, '0.0%'],
            ($d['con_mensual'] ? 'COSTO DE PLANILLAS (S/)' : 'COSTO DE PLANILLA QUINCENAL (S/)') => [$t['costo'] === null ? null : (float) $t['costo'], '#,##0.00']] as $que => [$v, $como]) {
            $a++;
            self::texto($h, "B$a", $que)->getFont()->setBold(true);
            $v === null ? self::texto($h, "C$a", '—') : $h->setCellValue("C$a", $v)->getStyle("C$a")->getNumberFormat()->setFormatCode($como);
        }
        $z = self::filas($h, $a + 2, ['CARGO', 'PERSONAS', 'DÍAS TRABAJADOS', 'HORAS'], $d['cargos'], ['cargo', 'personas', 'dias', 'horas'], ['D', 'E'], ['E' => '#,##0.00']);
        foreach (self::notas($d) as $i => $nota) {
            self::texto($h, 'B'.($z + 2 + $i), $nota)->getFont()->setItalic(true);
        }

        // Personas por día o mes
        $h = $hoja('PERSONAS POR DÍA');
        $cols = $d['columnas']->all();
        $ultima = self::col(5 + count($cols));
        $a = self::cabecera($h, $empresa, $d, $d['por'] === 'dia' ? 'PERSONAS POR DÍA' : 'PROMEDIO DE PERSONAS POR DÍA, MES A MES', max($ultima, 'H'), [18, 12, 13, 12, ...array_fill(0, max(3, count($cols)), 13)]);
        $z = self::filas($h, $a, [$d['por'] === 'dia' ? 'DÍA' : 'MES', 'PERSONAS', 'HORAS', 'DÍAS CON GENTE', ...$cols], $d['tiempo']->map(fn ($x) => ['clave' => self::cuando($x['clave'])] + $x + array_combine(array_map(fn ($i) => "c$i", array_keys($cols)), $x['cargos'])),
            ['clave', 'personas', 'horas', 'dias', ...array_map(fn ($i) => "c$i", array_keys($cols))], ['D', 'E'], ['D' => '#,##0.00']);
        if ($n = $d['tiempo']->count()) {
            self::grafico($h, $d['por'] === 'dia' ? 'Personas por día' : 'Promedio de personas por día', ['B'.($z + 2), 'I'.($z + 20)], "'PERSONAS POR DÍA'!\$B\$".($a + 1).':$B$'.($a + $n), ["'PERSONAS POR DÍA'!\$C\$$a" => "'PERSONAS POR DÍA'!\$C\$".($a + 1).':$C$'.($a + $n)], $n);
        }

        // Asistencia
        $h = $hoja('ASISTENCIA');
        $letras = $d['letras'];
        $ultima = self::col(7 + $letras->count());
        $a = self::cabecera($h, $empresa, $d, 'ASISTENCIA Y FALTAS (DÍAS DE TODAS LAS PERSONAS)', $ultima, [20, 11, 11, 11, 13, 12, ...array_fill(0, $letras->count(), 12)]);
        self::filas($h, $a, ['MES', 'PERSONAS', 'TRABAJÓ', 'FALTÓ', 'JUSTIFICADAS', '% ASISTENCIA', ...$letras->map(fn ($l) => "{$l['abreviatura']}: {$l['descripcion']}")], $d['meses']->map(fn ($x) => ['mes' => self::cuando($x['mes']), 'porcentaje' => $x['porcentaje'] === null ? null : $x['porcentaje'] / 100] + $x + $letras->mapWithKeys(fn ($l) => ["l{$l['id']}" => $x['letras'][$l['id']] ?? 0])->all()),
            ['mes', 'personas', 'asistio', 'faltas', 'justificadas', 'porcentaje', ...$letras->map(fn ($l) => "l{$l['id']}")], ['D', 'E', 'F', ...$letras->keys()->map(fn ($i) => self::col(8 + $i))], ['G' => '0.0%']);
        $h->getRowDimension($a)->setRowHeight(40);

        // Horas contra APU
        $h = $hoja('HORAS CONTRA APU');
        $a = self::cabecera($h, $empresa, $d, 'HORAS USADAS CONTRA LAS DEL APU', 'G', [22, 56, 15, 15, 15, 13]);
        $z = self::filas($h, $a, ['CARGO', '', 'HORAS USADAS', 'HORAS DEL APU', 'DIFERENCIA', '% USADO'], $d['horas_cargos'], ['cargo', null, 'reales', 'apu', 'diferencia', 'uso'], ['D', 'E', 'F'], ['D' => '#,##0.00', 'E' => '#,##0.00', 'F' => '#,##0.00', 'G' => '0.0%'], self::formulasApu(...));
        if ($n = $d['horas_cargos']->count()) {
            $r = fn (string $c) => "'HORAS CONTRA APU'!\$$c\$".($a + 1).":\$$c\$".($a + $n);
            self::grafico($h, 'Horas por cargo', ['B'.($z + 2), 'G'.($z + 18)], $r('B'), ["'HORAS CONTRA APU'!\$E\$$a" => $r('E'), "'HORAS CONTRA APU'!\$D\$$a" => $r('D')], $n, ['C7D2FE', '4F46E5']);
            $z += 18;
        }
        self::filas($h, $z + 2, ['ÍTEM', 'PARTIDA', 'HORAS USADAS', 'HORAS DEL APU', 'DIFERENCIA', '% USADO'], $d['partidas']->map(fn ($x) => ['item' => ($x['obra'] ? "{$x['obra']} · " : '').$x['item']] + $x), ['item', 'descripcion', 'reales', 'apu', 'diferencia', 'uso'], ['D', 'E', 'F'],
            ['D' => '#,##0.00', 'E' => '#,##0.00', 'F' => '#,##0.00', 'G' => '0.0%'], self::formulasApu(...));

        // Planillas
        $h = $hoja('PLANILLAS');
        $a = self::cabecera($h, $empresa, $d, 'COSTO DE PLANILLAS (S/)', 'E', [40, 14, 18, 18]);
        $p = $d['planilla'];
        $z = self::filas($h, $a, ['QUINCENA', 'PERSONAS', 'MONTO'], $p['quincenas']->map(fn ($x) => ['que' => self::quincena($x['desde'])] + $x), ['que', 'personas', 'monto'], ['D'], ['D' => '#,##0.00']);
        $z = self::filas($h, $z + 2, ['CARGO', 'PERSONAS', 'MONTO'], $p['cargos'], ['cargo', 'personas', 'monto'], ['D'], ['D' => '#,##0.00']);
        if ($d['con_mensual']) {
            self::filas($h, $z + 2, ['PLANILLA MENSUAL (RÉGIMEN GENERAL)', 'PERSONAS', 'MONTO'], $p['mensual']->map(fn ($x) => ['que' => self::cuando($x['mes'])] + $x), ['que', 'personas', 'monto'], ['D'], ['D' => '#,##0.00']);
        }

        // Personas
        $h = $hoja('PERSONAS');
        $con = $d['con_pagos'];
        $a = self::cabecera($h, $empresa, $d, 'PERSONAS', $con ? 'J' : 'I', [40, 14, 24, 12, 11, 11, 13, 13, ...($con ? [15] : [])]);
        self::filas($h, $a, ['NOMBRE', 'DNI', 'CARGO', 'HORAS', 'TRABAJÓ', 'FALTÓ', 'JUSTIFICADAS', '% ASISTENCIA', ...($con ? ['PAGADO (S/)'] : [])], $d['personas']->map(fn ($x) => ['porcentaje' => $x['porcentaje'] === null ? null : $x['porcentaje'] / 100] + $x),
            ['nombre', 'dni', 'cargo', 'horas', 'asistio', 'faltas', 'justificadas', 'porcentaje', ...($con ? ['pagado'] : [])], ['E', 'F', 'G', 'H', ...($con ? ['J'] : [])], ['E' => '#,##0.00', 'I' => '0.0%', 'J' => '#,##0.00']);
        $h->freezePane('C'.($a + 1));

        // Ingresos y salidas
        $h = $hoja('INGRESOS Y SALIDAS');
        $a = self::cabecera($h, $empresa, $d, 'INGRESOS Y SALIDAS', 'E', [40, 14, 24, 18]);
        foreach (['ingreso' => ['INGRESOS', 'INGRESÓ'], 'salida' => ['SALIDAS', 'SALIÓ']] as $c => [$titulo, $que]) {
            self::texto($h, "B$a", $titulo)->getFont()->setBold(true);
            $a = self::filas($h, $a + 1, ['NOMBRE', 'DNI', 'CARGO', $que], $d[$titulo === 'INGRESOS' ? 'ingresos' : 'salidas']->map(fn ($x) => [$c => self::cuando($x[$c])] + $x), ['nombre', 'dni', 'cargo', $c]) + 2;
        }

        return self::guardar($libro, self::nombre('personal', $d));
    }

    /**
     * Un cuadro desde la fila $t. Devuelve su última fila.
     *
     * @param  list<?string>  $campos  null: celda vacía  @param  list<string>  $suman  columnas con total  @param  array<string, string>  $formatos  por columna
     * @param  ?callable  $extra  (hoja, fila, es el total): fórmulas de esa fila
     */
    private static function filas(Worksheet $h, int $t, array $titulos, iterable $filas, array $campos, array $suman = [], array $formatos = [], ?callable $extra = null): int
    {
        self::titulos($h, $t, $titulos);
        $f = $t;
        foreach ($filas as $x) {
            $f++;
            foreach ($campos as $i => $campo) {
                $v = $campo === null ? null : $x[$campo];
                $c = self::col($i + 2).$f;
                $texto = $v === null || in_array($campo, ['dni', 'item', 'descripcion', 'nombre', 'cargo', 'que', 'clave', 'mes', 'ingreso', 'salida'], true);
                $texto ? self::texto($h, $c, $v === null && $campo !== null ? '—' : $v) : $h->setCellValue($c, (float) $v);
            }
            $extra && $extra($h, $f, false);
        }
        $ultima = self::col(count($titulos) + 1);
        if ($f === $t) {
            self::texto($h, 'B'.++$f, 'Nada en estas fechas')->getFont()->setItalic(true);

            return $f;
        }
        $z = $f;
        if ($suman) {
            $z++;
            self::texto($h, "B$z", 'TOTAL');
            foreach ($suman as $c) {
                $h->setCellValue("$c$z", "=SUM($c".($t + 1).":$c$f)");
            }
            $extra && $extra($h, $z, true);
        }
        self::bordes($h, 'B'.($t + 1).":$ultima$z");
        if ($suman) {
            $h->getStyle("B$z:$ultima$z")->getFont()->setBold(true);
            self::fondo($h, "B$z:$ultima$z", 'F2F2F2');
        }
        foreach ($formatos as $c => $como) {
            $h->getStyle("$c".($t + 1).":$c$z")->getNumberFormat()->setFormatCode($como);
        }

        return $z;
    }

    private static function formulasApu(Worksheet $h, int $f, bool $total): void
    {
        $h->setCellValue("F$f", "=D$f-E$f")->setCellValue("G$f", "=IF(E$f>0,D$f/E$f,\"\")");
    }

    /** «2026-12-16» → 2.ª QUINCENA DE DICIEMBRE 2026. */
    private static function quincena(string $desde): string
    {
        return (str_ends_with($desde, '-01') ? '1' : '2').'.ª QUINCENA DE '.self::cuando(substr($desde, 0, 7));
    }

    /** Personas: enteras o, si es un promedio, con un decimal. */
    private static function numero(int|float|null $n): string
    {
        return $n === null ? '—' : number_format($n, floor($n) == $n ? 0 : 1);
    }

    /** @return list<string> lo que hay que saber para leer las cifras */
    private static function notas(array $d): array
    {
        $a = $d['avisos'];
        $abiertos = $d['meses']->where('abierto', true);

        return array_values(array_filter([
            'Asistencia: días trabajados entre días trabajados más faltas sin justificar. Los permisos, descansos y días libres no cuentan. Una planilla entra entera si su quincena o su mes toca estas fechas.',
            $abiertos->isNotEmpty() ? 'Tareo sin cerrar, todavía puede cambiar: '.$abiertos->map(fn ($x) => self::cuando($x['mes']))->join(', ').'.' : null,
            $a['sin_planilla']->isNotEmpty() ? 'Falta la planilla: '.$a['sin_planilla']->map(self::quincena(...))->join('; ').'.' : null,
            $a['sin_reporte'] ? "Días con tareo y sin reporte diario aprobado: {$a['sin_reporte']}. Sus horas no están en la comparación con el APU." : null,
            $a['sin_tareo'] ? "Días con reporte diario aprobado y sin tareo: {$a['sin_tareo']}. Su gente no está en la asistencia." : null,
            $d['con_mensual'] ? null : 'La planilla mensual del régimen general no está incluida: la ven solo el gerente y el administrador corporativo.',
        ]));
    }
}
