<?php

namespace App\Services;

use App\Models\Requerimiento;
use App\Models\TrasladoAlmacenSalida;
use App\Models\ValeEntrada;
use Barryvdh\DomPDF\Facade\Pdf;
use Symfony\Component\HttpFoundation\Response;

/**
 * PDF del VALE DE ENTRADA en A5 horizontal: datos de la empresa, número,
 * PARCIAL o TOTAL, control del formato (versión y fecha), el vale de salida
 * de referencia, lo que devuelve cada responsable y, si ya se recibió, lo
 * que llegó (estado de ingreso, condición, ubicación, comentario); firmas
 * (devuelto, autorizado y recibido por).
 */
class ValeEntradaPdf
{
    public function generar(ValeEntrada $vale): Response
    {
        return response($this->contenido($vale), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="vale-entrada-'.$vale->numero.'.pdf"',
        ]);
    }

    public function contenido(ValeEntrada $vale): string
    {
        $vale->loadMissing(['empresa', 'proyecto:id,codigo,nombre', 'almacen:id,codigo,nombre', 'area:id,nombre', 'salida',
            'items.salidaItem.unidadMedida:id,nombre,abreviatura', 'items.salidaItem.material:id,codigo']);
        $n = fn ($x) => rtrim(rtrim(number_format((float) $x, 3, '.', ','), '0'), '.');
        $hora = fn ($t) => $t ? $t->copy()->setTimezone(Requerimiento::ZONA) : null;

        $pdf = Pdf::loadView('documentos.vale-entrada', [
            'vale' => $vale,
            'empresa' => $vale->empresa,
            'logo' => ReporteListadoPdf::logoEnLinea($vale->empresa),
            'estados' => TrasladoAlmacenSalida::ESTADOS_MATERIAL,
            'condiciones' => TrasladoAlmacenSalida::CONDICIONES,
            'solicitado' => $hora($vale->solicitado_en),
            'autorizado' => $hora($vale->autorizado_en),
            'recibido' => $hora($vale->recibido_en),
            'n' => $n,
            'impreso' => now(Requerimiento::ZONA)->format('d/m/Y H:i'),
        ])->setPaper('a5', 'landscape')->setOption('isFontSubsettingEnabled', true);

        $dompdf = $pdf->getDomPDF();
        $dompdf->render();
        $canvas = $dompdf->getCanvas();
        $fuente = $dompdf->getFontMetrics()->getFont('DejaVu Sans');
        $canvas->page_text($canvas->get_width() - 90, $canvas->get_height() - 18, 'Página {PAGE_NUM} de {PAGE_COUNT}', $fuente, 6, [0.4, 0.4, 0.4]);

        return $dompdf->output();
    }
}
