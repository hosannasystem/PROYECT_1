<?php

namespace App\Services;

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
 * Excel de la fuerza laboral (lo que calcula FuerzaLaboral):
 * - «En general»: la tabla de cantidades por letra con el total de personas
 *   distintas y, debajo, la lista de todo el personal del rango.
 * - «Por leyenda»: solo la lista de las personas de una letra (p. ej. F).
 * Todo texto va como TEXTO (nunca fórmula).
 */
class FuerzaLaboralDocumento
{
    public const COLUMNAS = [
        'N°', 'CÓDIGO DE PERSONAL', 'APELLIDOS Y NOMBRES', 'DNI Nº', 'FECHA NACIMIENTO', 'GÉNERO', 'CARGO / OCUPACIÓN', 'EDAD',
        'TIPO DE TRABAJADOR', 'FECHA DE INGRESO', 'CONDICIÓN DEL TRABAJADOR', 'FECHA DE SUBIDA A OBRA', 'FECHA DE BAJADA DE DÍAS LIBRES',
    ];

    private const AZUL = '0B1F5C';

    /** $datos: el resultado de FuerzaLaboral::calcular; $letra: una fila de 'cantidades' (por leyenda) o null (en general). */
    public function excel(array $datos, ?array $letra = null): Response
    {
        $libro = new Spreadsheet;
        $hoja = $libro->getActiveSheet();
        $hoja->setTitle('Fuerza laboral');
        $col = fn (int $i) => Coordinate::stringFromColumnIndex($i);
        $ultima = $col(count(self::COLUMNAS));
        $texto = fn (string $celda, $v) => $hoja->setCellValueExplicit($celda, (string) ($v ?? ''), DataType::TYPE_STRING);
        $pinta = function (string $rango, string $fondo, string $letraColor = 'FFFFFF') use ($hoja) {
            $s = $hoja->getStyle($rango);
            $s->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($fondo);
            $s->getFont()->setBold(true)->getColor()->setRGB($letraColor);
        };
        $corta = fn (?string $f) => $f ? CarbonImmutable::parse($f)->format('d/m/Y') : '';

        // Cabecera: título, proyecto, régimen y rango.
        $texto('A1', $letra ? "VER FUERZA LABORAL — {$letra['abreviatura']} ({$letra['descripcion']})" : 'VER FUERZA LABORAL — EN GENERAL');
        $hoja->mergeCells("A1:{$ultima}1");
        $pinta("A1:{$ultima}1", 'F59E0B', '111827');
        $texto('A2', "PROYECTO: {$datos['proyecto']['codigo']} — {$datos['proyecto']['nombre']}   ·   RÉGIMEN: ".mb_strtoupper($datos['regimen_texto']));
        $texto('A3', 'DESDE: '.$corta($datos['desde']).'   ·   HASTA: '.$corta($datos['hasta']));
        $hoja->getStyle('A2:A3')->getFont()->setBold(true);
        $f = 3;
        if ($datos['sin_cerrar']) {
            $f++;
            $texto("A$f", "AVISO: {$datos['sin_cerrar']} mes(es) del rango tienen el tareo sin cerrar: los números pueden cambiar.");
            $hoja->getStyle("A$f")->getFont()->setBold(true)->getColor()->setRGB('B45309');
        }

        // En general: la tabla de cantidades.
        if (! $letra) {
            $f += 2;
            $ini = $f;
            foreach (['ÍTEM', 'DESCRIPCIÓN', 'ABREVIATURA', 'CANTIDAD DE PERSONAL'] as $i => $t) {
                $texto($col($i + 1).$f, $t);
            }
            $pinta("A$f:D$f", self::AZUL);
            foreach ($datos['cantidades'] as $c) {
                $f++;
                $hoja->setCellValue("A$f", $c['item']);
                $texto("B$f", $c['descripcion']);
                $texto("C$f", $c['abreviatura']);
                [$fondo, $tinta] = TareoDocumento::color($c['abreviatura']);
                $pinta("C$f", $fondo, $tinta);
                $hoja->setCellValue("D$f", $c['cantidad']);
            }
            $f++;
            $texto("A$f", 'TOTAL DE PERSONAS DISTINTAS');
            $hoja->mergeCells("A$f:C$f");
            $hoja->setCellValue("D$f", $datos['total_personas']);
            $hoja->getStyle("A$f:D$f")->getFont()->setBold(true);
            $hoja->getStyle("A$f")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $hoja->getStyle("A$ini:D$f")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
            $hoja->getStyle("A$ini:A$f")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $hoja->getStyle("C$ini:D$f")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $hoja->getStyle("A$f")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        }

        // La lista de personas.
        $personas = $letra
            ? array_values(array_filter($datos['personas'], fn ($p) => in_array($letra['id'], $p['letras'], true)))
            : $datos['personas'];
        $f += 2;
        $texto("A$f", ($letra ? "PERSONAL CON {$letra['abreviatura']} — {$letra['descripcion']}" : 'TODO EL PERSONAL DEL RANGO').' ('.count($personas).')');
        $hoja->getStyle("A$f")->getFont()->setBold(true);
        $f++;
        $ini = $f;
        foreach (self::COLUMNAS as $i => $t) {
            $texto($col($i + 1).$f, $t);
        }
        $pinta("A$f:{$ultima}$f", self::AZUL);
        $hoja->getStyle("A$f:{$ultima}$f")->getAlignment()->setWrapText(true)->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);
        $hoja->getRowDimension($f)->setRowHeight(30);
        foreach ($personas as $n => $p) {
            $f++;
            $hoja->setCellValue("A$f", $n + 1);
            $valores = [
                $p['codigo'], $p['nombre_completo'], $p['dni'], $corta($p['fecha_nacimiento']), $p['genero'], $p['cargo'], null,
                $p['tipo_texto'] ? mb_strtoupper($p['tipo_texto']) : '', $corta($p['fecha_ingreso']), $p['condicion']['descripcion'] ?? '',
                $corta($p['fecha_subida']), $corta($p['fecha_bajada']),
            ];
            foreach ($valores as $i => $v) {
                if ($i === 6) {
                    if ($p['edad'] !== null) {
                        $hoja->setCellValue("H$f", $p['edad']);
                    }

                    continue;
                }
                $texto($col($i + 2).$f, $v);
            }
        }
        $hoja->getStyle("A$ini:{$ultima}".max($f, $ini))->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        foreach ([6, 14, 34, 11, 12, 12, 24, 7, 13, 12, 20, 13, 14] as $i => $ancho) {
            $hoja->getColumnDimension($col($i + 1))->setWidth($ancho);
        }

        return response()->streamDownload(function () use ($libro) {
            (new Xlsx($libro))->save('php://output');
        }, self::nombreArchivo($datos, $letra).'.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    public static function nombreArchivo(array $datos, ?array $letra = null): string
    {
        $reg = $datos['regimen'] === 'construccion_civil' ? 'rcc' : 'comun';

        return Str::slug("fuerza-laboral-{$datos['proyecto']['codigo']}-$reg-{$datos['desde']}-al-{$datos['hasta']}".($letra ? "-{$letra['abreviatura']}" : '-general'));
    }
}
