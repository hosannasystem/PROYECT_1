<?php

namespace App\Services;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Barryvdh\DomPDF\Facade\Pdf;

/**
 * Helper reusable para generar documentos PDF con un código QR embebido
 * (ej. un link de verificación pública). Usa dompdf (PHP puro, sin
 * binarios externos) y bacon/bacon-qr-code con salida SVG — a propósito
 * no depende de `ext-gd`, para no asumir que el hosting la tiene.
 *
 * Uso:
 *   $qr = $generador->generarQrSvg('https://tudominio.com/verificar/ABC123');
 *   $pdf = $generador->generarDesdeVista('documentos.ejemplo', ['qrSvg' => $qr, ...]);
 *   return $pdf->stream('documento.pdf');
 */
class PdfConQrGenerator
{
    public function generarDesdeVista(string $vista, array $datos = [])
    {
        return Pdf::loadView($vista, $datos)->setPaper('a4', 'portrait');
    }

    public function generarQrSvg(string $contenido, int $tamanoPx = 180): string
    {
        $renderer = new ImageRenderer(
            new RendererStyle($tamanoPx, 1),
            new SvgImageBackEnd()
        );

        $svg = (new Writer($renderer))->writeString($contenido);

        // dompdf no soporta el encabezado XML que agrega bacon/bacon-qr-code
        // al SVG como imagen inline — se descarta, el SVG solo ya alcanza.
        return preg_replace('/<' . '\?xml.*?\?' . '>/', '', $svg);
    }
}
