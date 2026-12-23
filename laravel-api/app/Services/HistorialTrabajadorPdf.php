<?php

namespace App\Services;

use App\Models\Empresa;
use App\Models\Proyecto;
use App\Models\Tareo;
use App\Models\TrabajadorRecomendacion;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Symfony\Component\HttpFoundation\Response;

/**
 * PDF de la hoja de vida para imprimir (A4 vertical): el resumen y las tablas
 * de cada pestaña, con lo mismo que ve en pantalla quien lo pide. La línea de
 * tiempo no va: repite lo de las tablas. Se arma en memoria: NO se guarda.
 */
class HistorialTrabajadorPdf
{
    private const MESES = ['Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Setiembre', 'Octubre', 'Noviembre', 'Diciembre'];

    /** @param  array<string, mixed>  $hoja  la hoja de vida que se ve en pantalla */
    public function generar(Proyecto $obra, array $hoja): Response
    {
        $pdf = Pdf::loadHTML($this->html($obra, $hoja))->setPaper('a4')->setOption('isFontSubsettingEnabled', true);
        $dompdf = $pdf->getDomPDF();
        $dompdf->render();
        $canvas = $dompdf->getCanvas();
        $canvas->page_text($canvas->get_width() - 96, $canvas->get_height() - 22, 'Página {PAGE_NUM} de {PAGE_COUNT}', $dompdf->getFontMetrics()->getFont('DejaVu Sans'), 6.5, [0.4, 0.4, 0.4]);

        return response($dompdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="hoja-de-vida-'.$hoja['persona']['dni'].'.pdf"',
            // Datos de una persona: que ningún intermediario ni el navegador lo guarde en caché.
            'Cache-Control' => 'no-store, private, max-age=0',
            'Pragma' => 'no-cache',
        ]);
    }

    /** La página ya llenada, antes de pasarla a PDF (también sirve para las pruebas). */
    public function html(Proyecto $obra, array $hoja): string
    {
        $empresa = Empresa::findOrFail($obra->empresa_id);
        $marca = $hoja['resumen']['marca'];

        return view('documentos.historial-trabajador', [
            'empresa' => $empresa,
            'logo' => ReporteListadoPdf::logoEnLinea($empresa),
            'h' => $hoja,
            'r' => $hoja['resumen'],
            'marca' => $marca && $marca['valor'] !== TrabajadorRecomendacion::SIN_MARCA ? $marca : null,
            'fecha' => fn (?string $f) => $f ? CarbonImmutable::parse($f)->format('d/m/Y') : '—',
            'dia' => fn (?string $iso) => $iso ? CarbonImmutable::parse($iso)->setTimezone(Tareo::ZONA)->format('d/m/Y') : '—',
            'mes' => fn (string $m) => self::MESES[(int) substr($m, 5) - 1].' '.substr($m, 0, 4),
            'num' => fn ($n) => rtrim(rtrim(number_format((float) $n, 3, '.', ','), '0'), '.'),
            'plural' => fn (int $n, string $uno, string $varios) => $n.' '.($n === 1 ? $uno : $varios),
            'impreso' => now(Tareo::ZONA)->format('d/m/Y H:i'),
        ])->render();
    }
}
