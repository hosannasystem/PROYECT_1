<?php

namespace App\Services;

use App\Models\Requerimiento;
use Barryvdh\DomPDF\Facade\Pdf;
use Symfony\Component\HttpFoundation\Response;

/**
 * PDF de un requerimiento con el formato del modelo de la empresa (A4
 * vertical): logo y datos de la empresa, número correlativo - código de
 * área - año, datos del solicitante, detalle y firmas.
 */
class RequerimientoPdf
{
    public function generar(Requerimiento $req): Response
    {
        $req->loadMissing(['empresa', 'tipoRequerimiento', 'proyecto', 'items.unidadMedida', 'items.fase', 'aprobaciones.area']);
        $hora = fn ($t) => $t ? $t->copy()->setTimezone(Requerimiento::ZONA) : null;

        $pdf = Pdf::loadView('documentos.requerimiento', [
            'req' => $req,
            'empresa' => $req->empresa,
            'logo' => ReporteListadoPdf::logoEnLinea($req->empresa),
            'partes' => explode('-', $req->numero),
            'solicitado' => $hora($req->created_at),
            'firmas' => $req->aprobaciones->map(fn ($a) => ['a' => $a, 'cuando' => $hora($a->decidido_en)]),
            'estado' => Requerimiento::ESTADOS[$req->estado] ?? $req->estado,
            'impreso' => now(Requerimiento::ZONA)->format('d/m/Y H:i'),
        ])->setPaper('a4', 'portrait')->setOption('isFontSubsettingEnabled', true);

        $dompdf = $pdf->getDomPDF();
        $dompdf->render();
        $canvas = $dompdf->getCanvas();
        $fuente = $dompdf->getFontMetrics()->getFont('DejaVu Sans');
        $canvas->page_text($canvas->get_width() - 100, $canvas->get_height() - 22, 'Página {PAGE_NUM} de {PAGE_COUNT}', $fuente, 7, [0.4, 0.4, 0.4]);

        return response($dompdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="requerimiento-'.$req->numero.'.pdf"',
        ]);
    }
}
