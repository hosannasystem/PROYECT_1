<?php

namespace App\Services;

use App\Models\Proyecto;
use App\Models\Rooster;
use App\Models\Tareo;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Excel del rooster, como la hoja modelo: DESDE / HASTA / MES arriba, ÍTEM,
 * CÓDIGO, NOMBRES Y APELLIDOS, DNI, CARGO, TIPO DE TRABAJADOR, un día por
 * columna con el color de la leyenda y el CONTEO (GUARDIA, LIBRES). El mismo
 * archivo sirve para subirlo lleno: se leen el CÓDIGO (o el DNI) y las
 * columnas de los días, en el orden del rango DESDE-HASTA.
 */
class RoosterDocumento
{
    public const FIJAS = ['ÍTEM', 'CÓDIGO', 'NOMBRES Y APELLIDOS', 'DNI', 'CARGO', 'TIPO DE TRABAJADOR'];

    private const INICIAL = ['D', 'L', 'M', 'M', 'J', 'V', 'S'];

    /** «#9DDCF9» → «9DDCF9»; la letra oscura o blanca según el fondo (igual que la pantalla). */
    public static function colores(?string $hex): array
    {
        if (! preg_match('/^#?([0-9a-f]{2})([0-9a-f]{2})([0-9a-f]{2})$/i', (string) $hex, $m)) {
            return ['E5E7EB', '1F2937'];
        }
        $luz = hexdec($m[1]) * 0.299 + hexdec($m[2]) * 0.587 + hexdec($m[3]) * 0.114;

        return [strtoupper($m[1].$m[2].$m[3]), $luz > 150 ? '1F2937' : 'FFFFFF'];
    }

    public static function nombreArchivo(Rooster $r): string
    {
        $p = Proyecto::find($r->proyecto_id);

        return Str::slug("rooster-{$p->codigo}-".($r->regimen === 'construccion_civil' ? 'rcc' : 'comun')."-{$r->desdeTexto()}-al-{$r->hastaTexto()}");
    }

    public function excel(Rooster $r): Response
    {
        $x = $r->resumen();
        $leyenda = collect($x['leyenda'])->keyBy('id');
        $p = Proyecto::find($r->proyecto_id);
        $libro = new Spreadsheet;
        $hoja = $libro->getActiveSheet();
        $hoja->setTitle('Rooster');
        $col = fn (int $i) => Coordinate::stringFromColumnIndex($i);
        $nf = count(self::FIJAS);
        $fechas = $x['fechas'];
        $nd = count($fechas);
        $ultima = $col($nf + $nd + 2);
        $azul = '0B1F5C';
        $pinta = function (string $rango, string $fondo, string $letra = '111827', bool $negrita = false) use ($hoja) {
            $s = $hoja->getStyle($rango);
            $s->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($fondo);
            $s->getFont()->setBold($negrita)->getColor()->setRGB($letra);
        };
        $corta = fn (string $f) => CarbonImmutable::parse($f)->format('d/m/Y');

        // Fila 1: título; fila 2: proyecto y estado.
        $hoja->setCellValue('A1', 'ROOSTER — '.mb_strtoupper(Rooster::REGIMENES[$r->regimen]));
        $hoja->mergeCells("A1:{$ultima}1");
        $pinta("A1:{$ultima}1", 'DC2626', 'FFFFFF', true);
        $hoja->setCellValue('A2', "PROYECTO: {$p->codigo} — {$p->nombre}   ·   ESTADO: ".mb_strtoupper($r->estadoTexto()));
        $hoja->getStyle('A2')->getFont()->setBold(true);

        // Fila 3: DESDE / HASTA y los meses; fila 4: títulos y número del día; fila 5: inicial del día.
        $hoja->setCellValue('A3', 'DESDE');
        $hoja->setCellValue('B3', $corta($x['desde']));
        $hoja->setCellValue('C3', 'HASTA   '.$corta($x['hasta']));
        $hoja->mergeCells("C3:{$col($nf)}3");
        $pinta("A3:{$col($nf)}3", '1E40AF', 'FFFFFF', true);
        $c = $nf + 1;
        foreach ($this->meses($fechas) as [$mes, $dias]) {
            $hoja->setCellValue($col($c).'3', $mes);
            $hoja->mergeCells($col($c).'3:'.$col($c + $dias - 1).'3');
            $c += $dias;
        }
        $pinta($col($nf + 1)."3:{$col($nf + $nd)}3", $azul, 'FFFFFF', true);
        $hoja->setCellValue($col($nf + $nd + 1).'3', 'CONTEO');
        $hoja->mergeCells($col($nf + $nd + 1)."3:{$ultima}3");
        $pinta($col($nf + $nd + 1)."3:{$ultima}3", '0EA5E9', 'FFFFFF', true);

        foreach (self::FIJAS as $i => $titulo) {
            $hoja->setCellValue($col($i + 1).'4', $titulo);
            $hoja->mergeCells($col($i + 1).'4:'.$col($i + 1).'5');
        }
        $pinta("A4:{$col($nf)}5", $azul, 'FFFFFF', true);
        foreach ($fechas as $i => $f) {
            $d = CarbonImmutable::parse($f);
            $c = $col($nf + $i + 1);
            $hoja->setCellValue("{$c}4", $d->day);
            $hoja->setCellValue("{$c}5", self::INICIAL[$d->dayOfWeek]);
            $pinta("{$c}4:{$c}5", $d->dayOfWeek === 0 ? '3B82F6' : '1E3A8A', 'FFFFFF', true);
            $hoja->getColumnDimension($c)->setWidth(4.5);
        }
        foreach (['GUARDIA', 'LIBRES'] as $i => $titulo) {
            $c = $col($nf + $nd + $i + 1);
            $hoja->setCellValue("{$c}4", $titulo);
            $hoja->mergeCells("{$c}4:{$c}5");
            $hoja->getColumnDimension($c)->setWidth(10);
        }
        $pinta($col($nf + $nd + 1)."4:{$ultima}5", '0EA5E9', 'FFFFFF', true);
        $hoja->getStyle("A3:{$ultima}5")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER)->setWrapText(true);

        // Trabajadores desde la fila 6.
        $f = 5;
        foreach ($x['trabajadores'] as $t) {
            $f++;
            $fijas = [(string) $t['item'], $t['codigo'], $t['nombre_completo'], (string) $t['dni'], (string) $t['cargo'], mb_strtoupper((string) $t['tipo_texto'])];
            foreach ($fijas as $i => $v) {
                $hoja->setCellValueExplicit($col($i + 1).$f, $v, DataType::TYPE_STRING);
            }
            foreach ($fechas as $i => $fecha) {
                $casilla = $t['dias'][$fecha] ?? null;
                if (! $casilla) {
                    continue;
                }
                $c = $col($nf + $i + 1).$f;
                $hoja->setCellValueExplicit($c, (string) $casilla['abreviatura'], DataType::TYPE_STRING);
                [$fondo, $letra] = self::colores($leyenda->get($casilla['leyenda_id'])['color'] ?? null);
                $pinta($c, $fondo, $letra, true);
            }
            $hoja->setCellValue($col($nf + $nd + 1).$f, $t['conteo']['guardia']);
            $hoja->setCellValue($col($nf + $nd + 2).$f, $t['conteo']['libres']);
        }
        $hoja->getStyle("A3:{$ultima}".max($f, 5))->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        if ($f > 5) {
            $hoja->getStyle($col($nf + 1)."6:{$ultima}$f")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        }
        foreach ([8, 12, 36, 11, 20, 18] as $i => $ancho) {
            $hoja->getColumnDimension($col($i + 1))->setWidth($ancho);
        }
        $hoja->freezePane($col(4).'6');

        // Leyenda (sin nada en las columnas CÓDIGO y DNI: al subir el Excel se leerían como trabajadores).
        $f += 2;
        $hoja->setCellValue("A$f", 'LEYENDA');
        $hoja->getStyle("A$f")->getFont()->setBold(true);
        foreach ($x['leyenda'] as $l) {
            if (! $l['activo']) {
                continue;
            }
            $f++;
            $hoja->setCellValueExplicit("A$f", (string) $l['abreviatura'], DataType::TYPE_STRING);
            [$fondo, $letra] = self::colores($l['color']);
            $pinta("A$f", $fondo, $letra, true);
            $hoja->getStyle("A$f")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $hoja->setCellValueExplicit("C$f", (string) $l['descripcion'], DataType::TYPE_STRING);
        }
        $f += 2;
        foreach (['ELABORADO POR:' => $x['enviado'], 'APROBADO POR:' => $x['aprobado_por'], 'CERRADO POR:' => $x['cerrado']] as $titulo => $quien) {
            $hoja->setCellValue("A$f", $titulo);
            $hoja->getStyle("A$f")->getFont()->setBold(true);
            $hoja->setCellValueExplicit("C$f", $quien ? $quien['nombre'].' · '.CarbonImmutable::parse($quien['en'])->setTimezone(Tareo::ZONA)->format('d/m/Y H:i') : '—', DataType::TYPE_STRING);
            $f++;
        }

        return response()->streamDownload(function () use ($libro) {
            (new Xlsx($libro))->save('php://output');
        }, self::nombreArchivo($r).'.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    /** [[«DICIEMBRE 2026», 7], …] */
    private function meses(array $fechas): array
    {
        $r = [];
        foreach ($fechas as $f) {
            $d = CarbonImmutable::parse($f);
            $mes = TareoDocumento::MESES[$d->month - 1].' '.$d->year;
            if ($r && $r[count($r) - 1][0] === $mes) {
                $r[count($r) - 1][1]++;
            } else {
                $r[] = [$mes, 1];
            }
        }

        return $r;
    }

    /**
     * Lee el Excel lleno. Busca la fila de títulos (CÓDIGO y los números de
     * los días) y exige que los días estén en el orden del rango del rooster
     * (así un día 1 de dos meses distintos no se confunde).
     *
     * @return array<int, array{fila: int, codigo: string, dni: string, dias: array<string, string>}> dias por fecha
     */
    public function leer(string $ruta, array $fechas): array
    {
        try {
            $hoja = IOFactory::load($ruta)->getSheet(0);
        } catch (Throwable) {
            throw ValidationException::withMessages(['archivo' => ['No se pudo leer el archivo. ¿Es un Excel válido?']]);
        }
        $ultimaFila = min($hoja->getHighestDataRow(), 2000);
        $ultimaColumna = min(Coordinate::columnIndexFromString($hoja->getHighestDataColumn()), 80);
        // Una fórmula NO se calcula aquí: se toma el valor que Excel dejó guardado (si no hay, queda vacía).
        $texto = function ($c, $f) use ($hoja) {
            $celda = $hoja->getCell(Coordinate::stringFromColumnIndex($c).$f);
            $v = $celda->isFormula() ? (string) $celda->getOldCalculatedValue() : $celda->getFormattedValue();

            return trim(preg_replace('/\s+/u', ' ', $v));
        };
        $esperados = array_map(fn ($f) => (int) substr($f, 8, 2), $fechas);

        $colCodigo = $colDni = $filaTitulos = null;
        $colDias = [];
        for ($f = 1; $f <= min(20, $ultimaFila) && $filaTitulos === null; $f++) {
            $codigo = $dni = null;
            $dias = [];
            for ($i = 1; $i <= $ultimaColumna; $i++) {
                $t = mb_strtoupper(Str::ascii($texto($i, $f)));
                if (str_starts_with($t, 'COD')) {
                    $codigo ??= $i;
                } elseif ($t === 'DNI') {
                    $dni ??= $i;
                } elseif (preg_match('/^\d{1,2}$/', $t) && (int) $t >= 1 && (int) $t <= 31) {
                    $dias[] = [(int) $t, $i];
                }
            }
            if ($codigo && $dias) {
                if (array_column($dias, 0) !== $esperados) {
                    throw ValidationException::withMessages(['archivo' => ['Los días del Excel no son los del rooster (del '.CarbonImmutable::parse($fechas[0])->format('d/m/Y').' al '.CarbonImmutable::parse(end($fechas))->format('d/m/Y').'). Usa el Excel que se baja de este rooster.']]);
                }
                [$colCodigo, $colDni, $filaTitulos] = [$codigo, $dni, $f];
                foreach ($dias as $k => [, $c]) {
                    $colDias[$fechas[$k]] = $c;
                }
            }
        }
        if ($filaTitulos === null) {
            throw ValidationException::withMessages(['archivo' => ['No encontré la fila de títulos: debe tener la columna CÓDIGO y los días (1, 2, 3…). Usa el Excel que se baja del rooster.']]);
        }

        $leidas = [];
        // La fila de las iniciales de los días (L, M…) va justo debajo: no tiene código ni DNI y se salta sola.
        for ($f = $filaTitulos + 1; $f <= $ultimaFila; $f++) {
            $codigo = str_replace(' ', '', $texto($colCodigo, $f));
            $dni = $colDni ? $texto($colDni, $f) : '';
            if ($codigo === '' && $dni === '') {
                continue;
            }
            $dias = [];
            foreach ($colDias as $fecha => $c) {
                $v = mb_strtoupper(str_replace(' ', '', $texto($c, $f)));
                if ($v !== '') {
                    $dias[$fecha] = $v;
                }
            }
            $leidas[] = ['fila' => $f, 'codigo' => $codigo, 'dni' => $dni, 'dias' => $dias];
        }
        if (! $leidas) {
            throw ValidationException::withMessages(['archivo' => ['El Excel no tiene trabajadores debajo de los títulos.']]);
        }

        return $leidas;
    }
}
