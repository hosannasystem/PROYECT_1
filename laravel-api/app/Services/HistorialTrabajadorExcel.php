<?php

namespace App\Services;

use App\Models\Proyecto;
use App\Models\Tareo;
use App\Models\TrabajadorRecomendacion;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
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
 * Excel de la lista del «Historial del trabajador»: una fila por persona de la
 * obra con su resumen, con los mismos filtros y orden de la pantalla. Todo
 * texto va como TEXTO (nunca fórmula) y las cantidades como números.
 */
class HistorialTrabajadorExcel
{
    /** Título => ancho. */
    private const COLUMNAS = [
        'ÍTEM' => 6, 'DNI' => 12, 'TRABAJADOR' => 34, 'TIPO' => 12, 'CARGO' => 22, 'ESTADO' => 10,
        'PROMEDIO DE CONDUCTA' => 13, 'CONDUCTA' => 12, 'ACCIONES' => 10, 'POSITIVAS' => 10, 'NEGATIVAS' => 10, 'POR CONCILIAR' => 11,
        'DÍAS QUE ASISTIÓ' => 11, 'FALTAS' => 9, 'FALTAS JUSTIFICADAS' => 13, 'ASISTENCIA %' => 12,
        'ENTREGAS DE EPP' => 11, 'ÚLTIMA ENTREGA' => 12, 'HERRAMIENTAS POR DEVOLVER' => 15, 'VENCIDAS' => 10,
        'RECOMENDACIÓN' => 17, 'MOTIVO' => 44,
    ];

    /** Columnas de texto que van a la izquierda. */
    private const A_LA_IZQUIERDA = ['C', 'E', 'V'];

    /** @param  Collection<int, array<string, mixed>>  $filas  las de la lista, con todas sus páginas */
    public static function generar(Proyecto $obra, Collection $filas, bool $filtrada): Response
    {
        $libro = new Spreadsheet;
        $hoja = $libro->getActiveSheet();
        $hoja->setTitle('Historial');
        $ultima = Coordinate::stringFromColumnIndex(count(self::COLUMNAS));
        $texto = fn (string $celda, $v) => $hoja->setCellValueExplicit($celda, (string) ($v ?? ''), DataType::TYPE_STRING);

        $texto('A1', 'HISTORIAL DEL TRABAJADOR');
        $texto('A2', "OBRA: {$obra->codigo} — {$obra->nombre}");
        $texto('A3', 'Al '.now(Tareo::ZONA)->format('d/m/Y H:i').' · '.$filas->count().($filas->count() === 1 ? ' persona' : ' personas').($filtrada ? ' (lista filtrada)' : '').' · Cuenta todas las obras donde estuvo cada persona');
        $hoja->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $hoja->getStyle('A2')->getFont()->setBold(true);

        $f = 5;
        $i = 0;
        foreach (self::COLUMNAS as $titulo => $ancho) {
            $col = Coordinate::stringFromColumnIndex(++$i);
            $texto("$col$f", $titulo);
            $hoja->getColumnDimension($col)->setWidth($ancho);
        }
        $cab = $hoja->getStyle("A$f:{$ultima}$f");
        $cab->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('002060');
        $cab->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $hoja->getRowDimension($f)->setRowHeight(32);

        foreach ($filas->values() as $n => $p) {
            $f++;
            [$c, $a, $e, $h] = [$p['conducta'], $p['asistencia'], $p['epp'], $p['herramientas']];
            $marca = ($p['marca']['valor'] ?? TrabajadorRecomendacion::SIN_MARCA) === TrabajadorRecomendacion::SIN_MARCA ? null : $p['marca'];
            $valores = [
                $n + 1, (string) $p['dni'], $p['nombre_completo'], $p['tipo'] === 'staff' ? 'Staff' : 'Trabajador', $p['cargo'], $p['activo'] ? 'Activo' : 'Retirado',
                $c['promedio'], $c['texto'] ?? 'Sin acciones', $c['acciones'], $c['positivas'], $c['negativas'], $c['por_conciliar'],
                $a['asistio'], $a['faltas'], $a['justificadas'], $a['porcentaje'],
                $e['entregas'], $e['ultima'] ? CarbonImmutable::parse($e['ultima'])->format('d/m/Y') : null, $h['por_devolver'], $h['vencidas'],
                $marca['texto'] ?? null, $marca['motivo'] ?? null,
            ];
            foreach ($valores as $k => $v) {
                $celda = Coordinate::stringFromColumnIndex($k + 1).$f;
                if (is_int($v) || is_float($v)) {
                    $hoja->setCellValue($celda, $v);
                } elseif ($v !== null) {
                    $texto($celda, $v);
                }
            }
            foreach (['H' => $c['tipo'], 'U' => ['recomendado' => 'positivo', 'no_recomendado' => 'negativo'][$marca['valor'] ?? ''] ?? null] as $col => $tono) {
                if ($tono) {
                    $hoja->getStyle("$col$f")->getFont()->setBold(true)->getColor()->setRGB($tono === 'positivo' ? '15803D' : 'B91C1C');
                }
            }
        }

        $tabla = $hoja->getStyle("A5:{$ultima}$f");
        $tabla->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB('94A3B8');
        $tabla->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER)->setWrapText(true);
        if ($f > 5) {
            foreach (self::A_LA_IZQUIERDA as $col) {
                $hoja->getStyle("{$col}6:$col$f")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
            }
            $hoja->getStyle("G6:G$f")->getNumberFormat()->setFormatCode('0.0');
            $hoja->getStyle("P6:P$f")->getNumberFormat()->setFormatCode('0.0');
            $hoja->setAutoFilter("A5:{$ultima}$f");
        }
        $hoja->freezePane('D6');

        return response()->streamDownload(function () use ($libro) {
            (new Xlsx($libro))->save('php://output');
        }, Str::slug("historial-{$obra->codigo}-".now(Tareo::ZONA)->toDateString()).'.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            // Datos de personas: que nadie lo guarde en caché.
            'Cache-Control' => 'no-store, private, max-age=0',
        ]);
    }
}
