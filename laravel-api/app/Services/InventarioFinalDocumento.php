<?php

namespace App\Services;

use App\Models\Empresa;
use App\Models\InventarioFinal;
use App\Models\InventarioFinalItem;
use App\Models\ResponsableAlmacen;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\Response;

/**
 * Excel y PDF del inventario final, con el diseño de la hoja del usuario:
 * datos de la empresa y del proyecto, historial de responsables del
 * almacén, tipo de inventario, tabla de materiales y firmas (elaborado,
 * revisado, recibido) con fecha y hora.
 */
class InventarioFinalDocumento
{
    public const COLUMNAS = ['ITEM', 'DESCRIPCIÓN', 'CANTIDAD', 'UNIDAD DE MEDIDA', 'ÁREA', 'ESTADO DE MATERIAL', 'CONDICIÓN DE MATERIAL',
        'CÓDIGO DE INVENTARIO', 'NÚMERO DE GUÍA', 'UBICACIÓN ACTUAL DE MATERIAL EN ALMACÉN'];

    private const GRIS = 'BFBFBF';

    /** Datos de la cabecera (también los usa la pantalla). */
    public function cabecera(InventarioFinal $inv): array
    {
        $inv->loadMissing('almacen.proyecto');
        $empresa = Empresa::find($inv->empresa_id);
        $proyecto = $inv->almacen->proyecto;

        return [
            'empresa' => [
                'razon_social' => $empresa?->razon_social,
                'ruc' => $empresa?->ruc,
                'direccion' => $empresa?->direccion,
                'correo' => $empresa?->correo,
            ],
            'proyecto' => $proyecto ? ['codigo' => $proyecto->codigo, 'nombre' => $proyecto->nombre] : null,
            'fecha_fin_obra' => $proyecto?->fecha_fin ? substr((string) $proyecto->getRawOriginal('fecha_fin'), 0, 10) : null,
            'responsables' => $inv->almacen->responsables()->get()->map(fn (ResponsableAlmacen $r) => [
                'nombre' => $r->empleado_nombre,
                'fecha_inicio' => $r->fecha_inicio?->toDateString(),
                'fecha_fin' => $r->fecha_fin?->toDateString(),
                'motivo' => $r->motivo,
            ])->values()->all(),
        ];
    }

    /** Todo lo que se imprime, ya en texto. */
    private function datos(InventarioFinal $inv): array
    {
        $inv->loadMissing(['almacen.proyecto', 'items.unidadMedida:id,abreviatura,nombre']);
        $c = $this->cabecera($inv);
        $firma = fn (string $titulo, ?string $nombre, ?string $cargo, ?CarbonInterface $en) => [
            'titulo' => $titulo, 'nombre' => $en ? $nombre : '', 'cargo' => $en ? $cargo : '', 'fecha' => $en ? self::fechaHora($en) : '',
        ];
        $firmas = [
            $firma('ELABORADO POR:', $inv->responsable_nombre, $inv->responsable_cargo, in_array($inv->estado, InventarioFinal::EDITABLES, true) ? null : $inv->enviado_en),
            $firma('REVISADO POR:', $inv->revisado_por, $inv->revisado_cargo, $inv->revisado_en),
            $firma('RECIBIDO POR:', $inv->recibido_adm_por, $inv->recibido_adm_cargo, $inv->recibido_adm_en),
        ];
        if ($inv->tipo === InventarioFinal::TRANSFERENCIA) {
            $firmas[] = $firma('RECIBIDO POR (NUEVO ALMACENERO):', $inv->nuevo_responsable_nombre, $inv->recibido_nuevo_cargo, $inv->recibido_nuevo_en);
        }

        return [
            'empresa' => $c['empresa'],
            'logo' => ($e = Empresa::find($inv->empresa_id)) ? ReporteListadoPdf::logoEnLinea($e) : null,
            'proyecto' => $c['proyecto'] ? ':'.$c['proyecto']['nombre'] : '',
            'fecha_fin_obra' => self::fecha($c['fecha_fin_obra']),
            'responsables' => array_map(fn ($r) => [
                'nombre' => $r['nombre'], 'inicio' => self::fecha($r['fecha_inicio']), 'fin' => self::fecha($r['fecha_fin']), 'motivo' => $r['motivo'] ?? '',
            ], $c['responsables']),
            'tipo' => $inv->tipo,
            'numero' => $inv->numero,
            'almacen' => $inv->almacen->codigo.' - '.$inv->almacen->nombre,
            'estado' => InventarioFinal::ESTADOS_TEXTO[$inv->estado] ?? mb_strtoupper($inv->estado),
            'motivo' => $inv->motivo,
            'nuevo' => $inv->nuevo_responsable_nombre,
            'filas' => $inv->items->map(fn ($i) => [
                $i->item,
                $i->descripcion,
                rtrim(rtrim(number_format((float) $i->cantidad, 3, '.', ''), '0'), '.'),
                mb_strtoupper((string) ($i->unidadMedida?->nombre ?? $i->unidadMedida?->abreviatura)),
                $i->area_nombre,
                InventarioFinalItem::ESTADOS_MATERIAL[$i->estado_material] ?? '',
                InventarioFinalItem::CONDICIONES[$i->condicion] ?? '',
                $i->codigo_inventario ?? $i->codigo ?? '',
                $i->guias ?? '',
                $i->ubicacion ?? '',
            ])->all(),
            'firmas' => $firmas,
            'impreso' => now(InventarioFinalDocumento::zona())->format('d/m/Y H:i'),
        ];
    }

    public static function zona(): string
    {
        return 'America/Lima';
    }

    private static function fecha(?string $f): string
    {
        return $f ? implode('/', array_reverse(explode('-', substr($f, 0, 10)))) : '';
    }

    /** 30/12/2026 10:03 a. m. (hora de Perú). */
    public static function fechaHora(CarbonInterface $t): string
    {
        $t = $t->copy()->setTimezone(self::zona());

        return $t->format('d/m/Y h:i').($t->format('A') === 'AM' ? ' a. m.' : ' p. m.');
    }

    private function nombreArchivo(InventarioFinal $inv, string $ext): string
    {
        return 'inventario-'.($inv->tipo === InventarioFinal::FINAL ? 'final' : 'transferencia').'-'.Str::slug($inv->almacen->codigo).'-'.$inv->numero.'.'.$ext;
    }

    public function excel(InventarioFinal $inv): Response
    {
        $d = $this->datos($inv);
        $libro = new Spreadsheet;
        $h = $libro->getActiveSheet();
        $h->setTitle('Inventario');
        $negrita = fn (string $rango) => $h->getStyle($rango)->getFont()->setBold(true);
        $gris = fn (string $rango) => $h->getStyle($rango)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB(self::GRIS);

        $f = 1;
        foreach ([['RAZON SOCIAL', $d['empresa']['razon_social']], ['RUC:', $d['empresa']['ruc']], ['DIRECCION', $d['empresa']['direccion']],
            ['CORREO:', $d['empresa']['correo']], ['PROYECTO', $d['proyecto']], ['FECHA  FINAL DE OBRA', $d['fecha_fin_obra']],
            ['ALMACÉN', $d['almacen']], ['N.º DE INVENTARIO', $d['numero'].'  ('.$d['estado'].')']] as [$t, $v]) {
            $h->setCellValue("A$f", $t);
            $h->setCellValueExplicit("C$f", (string) $v, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $h->mergeCells("C$f:F$f");
            $negrita("A$f:C$f");
            $f++;
        }

        // Responsables del almacén.
        $f++;
        $h->setCellValue("F$f", 'FECHA INICIAL')->setCellValue("G$f", 'FECHA FINAL')->setCellValue("H$f", 'MOTIVO');
        $h->mergeCells("H$f:J$f");
        $gris("F$f:J$f");
        $negrita("F$f:J$f");
        $f++;
        foreach ($d['responsables'] as $n => $r) {
            $h->setCellValue("A$f", 'RESPONSABLE '.($n + 1).':')->setCellValue("C$f", $r['nombre'])
                ->setCellValue("F$f", $r['inicio'])->setCellValue("G$f", $r['fin'])->setCellValue("H$f", $r['motivo']);
            $h->mergeCells("C$f:E$f");
            $h->mergeCells("H$f:J$f");
            $negrita("A$f:G$f");
            $f++;
        }

        $f++;
        $h->setCellValue("A$f", 'TIPO DE INVENTARIO')
            ->setCellValue("C$f", '1. FINAL'.($d['tipo'] === InventarioFinal::FINAL ? '  (X)' : ''))
            ->setCellValue("D$f", '2. TRANSFERENCIA'.($d['tipo'] === InventarioFinal::TRANSFERENCIA ? '  (X)' : ''))
            ->setCellValue("F$f", 'MOTIVO: '.$d['motivo']);
        $h->mergeCells("F$f:J$f");
        $negrita("A$f:J$f");
        if ($d['nuevo']) {
            $f++;
            $h->setCellValue("A$f", 'NUEVO ALMACENERO')->setCellValue("C$f", $d['nuevo']);
            $h->mergeCells("C$f:F$f");
            $negrita("A$f:C$f");
        }

        // Tabla.
        $f++;
        $cab = $f;
        $h->fromArray(self::COLUMNAS, null, "A$f");
        $gris("A$f:J$f");
        $negrita("A$f:J$f");
        $h->getStyle("A$f:J$f")->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_CENTER);
        $h->getRowDimension($f)->setRowHeight(45);
        foreach ($d['filas'] as $fila) {
            $f++;
            foreach ($fila as $k => $valor) {
                $h->setCellValueExplicit(chr(65 + $k).$f, (string) $valor, $k === 0 || $k === 2
                    ? \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_NUMERIC : \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            }
        }
        if (! $d['filas']) {
            $f++;
            $h->setCellValue("A$f", 'El almacén no tiene stock.');
            $h->mergeCells("A$f:J$f");
        }
        $h->getStyle("A$cab:J$f")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        $h->getStyle('A'.($cab + 1).":J$f")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setWrapText(true);
        $h->getStyle('B'.($cab + 1).":B$f")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);

        // Firmas.
        $f += 3;
        $bloques = [['A', 'C'], ['D', 'F'], ['G', 'H'], ['I', 'J']];
        foreach ($d['firmas'] as $n => $fi) {
            [$de, $a] = $bloques[$n];
            $h->getStyle("$de$f:$a$f")->getBorders()->getTop()->setBorderStyle(Border::BORDER_MEDIUM);
            foreach ([$fi['titulo'], $fi['nombre'], $fi['cargo'], $fi['fecha']] as $k => $texto) {
                $h->setCellValue($de.($f + $k), $texto);
                $h->mergeCells($de.($f + $k).":$a".($f + $k));
            }
        }

        foreach (['A' => 7, 'B' => 32, 'C' => 11, 'D' => 14, 'E' => 22, 'F' => 14, 'G' => 15, 'H' => 15, 'I' => 14, 'J' => 22] as $col => $ancho) {
            $h->getColumnDimension($col)->setWidth($ancho);
        }
        $h->getPageSetup()->setOrientation(\PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::ORIENTATION_LANDSCAPE)->setFitToWidth(1)->setFitToHeight(0);

        return response()->streamDownload(function () use ($libro) {
            (new Xlsx($libro))->save('php://output');
        }, $this->nombreArchivo($inv, 'xlsx'), ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    public function pdf(InventarioFinal $inv): Response
    {
        $pdf = Pdf::loadView('documentos.inventario-final', $this->datos($inv) + ['columnas' => self::COLUMNAS])
            ->setPaper('a4', 'landscape')->setOption('isFontSubsettingEnabled', true);
        $dompdf = $pdf->getDomPDF();
        $dompdf->render();
        $canvas = $dompdf->getCanvas();
        $fuente = $dompdf->getFontMetrics()->getFont('DejaVu Sans');
        $canvas->page_text($canvas->get_width() - 110, $canvas->get_height() - 24, 'Página {PAGE_NUM} de {PAGE_COUNT}', $fuente, 7, [0.4, 0.4, 0.4]);

        return response($dompdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$this->nombreArchivo($inv, 'pdf').'"',
        ]);
    }
}
