<?php

namespace App\Services;

use App\Models\Empresa;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * PDF de un listado tipo Excel (proyectos, adicionales, empleados):
 * A4 horizontal, encabezado con logo y datos de la empresa, tabla con
 * el azul de sus hojas de Excel y pie «Página X de Y».
 *
 * $columnas: [['titulo' => 'Nombre', 'ancho' => '18%'], ...]
 * $filas:    [['celdas' => ['1', 'OBRA…', …], 'atenuada' => false], ...]
 * $pie:      líneas de texto debajo de la tabla (totales).
 */
class ReporteListadoPdf
{
    public function generar(Empresa $empresa, string $titulo, ?string $subtitulo, array $columnas, array $filas, string $nombreArchivo, array $pie = []): Response
    {
        $pdf = Pdf::loadView('documentos.listado', [
            'empresa' => $empresa,
            'logo' => self::logoEnLinea($empresa),
            'titulo' => $titulo,
            'subtitulo' => $subtitulo,
            'columnas' => $columnas,
            'filas' => $filas,
            'pie' => $pie,
            // Hora de Perú (el servidor trabaja en UTC).
            'fecha' => now('America/Lima')->format('d/m/Y H:i'),
        ])->setPaper('a4', 'landscape')
            // Solo las letras usadas de la fuente: el PDF pesa decenas de KB, no ~900.
            ->setOption('isFontSubsettingEnabled', true);

        // Pie de página con el número de página (se dibuja al final, cuando
        // dompdf ya sabe cuántas páginas hay).
        $dompdf = $pdf->getDomPDF();
        $dompdf->render();
        $canvas = $dompdf->getCanvas();
        $fuente = $dompdf->getFontMetrics()->getFont('DejaVu Sans');
        $canvas->page_text($canvas->get_width() - 110, $canvas->get_height() - 24, 'Página {PAGE_NUM} de {PAGE_COUNT}', $fuente, 7, [0.4, 0.4, 0.4]);

        $archivo = Str::slug($nombreArchivo).'-'.now('America/Lima')->format('Y-m-d').'.pdf';

        return response($dompdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$archivo.'"',
        ]);
    }

    /** El logo va dentro del PDF (data URI). dompdf no lee webp: en ese caso, sin logo. */
    public static function logoEnLinea(Empresa $empresa): ?string
    {
        $ruta = $empresa->logo_path;
        if (! $ruta || ! Storage::disk('public')->exists($ruta)) {
            return null;
        }
        $tipo = Storage::disk('public')->mimeType($ruta);
        if (! in_array($tipo, ['image/png', 'image/jpeg'], true)) {
            return null;
        }

        return 'data:'.$tipo.';base64,'.base64_encode(Storage::disk('public')->get($ruta));
    }
}
