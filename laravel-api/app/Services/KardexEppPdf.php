<?php

namespace App\Services;

use App\Models\Empresa;
use App\Models\EppFolio;
use App\Models\Proyecto;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\Response;

/**
 * PDF del kardex de EPP para imprimir: A4 horizontal, un folio por hoja, con
 * la tabla de la hoja modelo (6 entregas), el logo de la empresa y el
 * código, versión y fecha del formato que Recursos Humanos puso en su
 * configuración. Se arma en memoria: NO se guarda en el servidor.
 */
class KardexEppPdf
{
    /** @param  Collection<int, EppFolio>  $folios  con items.entregas */
    public function generar(Proyecto $obra, array $persona, Collection $folios): Response
    {
        $pdf = Pdf::loadHTML($this->html($obra, $persona, $folios))->setPaper('a4', 'landscape')->setOption('isFontSubsettingEnabled', true);
        $dompdf = $pdf->getDomPDF();
        $dompdf->render();
        $canvas = $dompdf->getCanvas();
        $canvas->page_text($canvas->get_width() - 96, $canvas->get_height() - 22, 'Página {PAGE_NUM} de {PAGE_COUNT}', $dompdf->getFontMetrics()->getFont('DejaVu Sans'), 6.5, [0.4, 0.4, 0.4]);
        $nombre = 'kardex-epp-'.$persona['dni'].($folios->count() === 1 ? '-folio-'.$folios->first()->numero : '').'.pdf';

        return response($dompdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$nombre.'"',
            // Datos personales: que ningún intermediario ni el navegador lo guarde en caché.
            'Cache-Control' => 'no-store, private, max-age=0',
            'Pragma' => 'no-cache',
        ]);
    }

    /** La página ya llenada, antes de pasarla a PDF (también sirve para las pruebas). */
    public function html(Proyecto $obra, array $persona, Collection $folios): string
    {
        $empresa = Empresa::findOrFail($obra->empresa_id);

        return view('documentos.kardex-epp', [
            'empresa' => $empresa,
            'logo' => ReporteListadoPdf::logoEnLinea($empresa),
            'ctl' => FichaTrabajadorPdf::control($obra->empresa_id, 'kardex_epp'),
            'titulo' => 'KARDEX DE ENTREGA DE EPP',
            'obra' => $obra,
            'p' => $persona,
            'folios' => $folios,
            'max' => EppFolio::MAX_ENTREGAS,
            'fecha' => now(EppFolio::ZONA)->format('d/m/Y H:i'),
        ])->render();
    }
}
