<?php

namespace App\Services;

use App\Models\Orden;
use App\Models\Requerimiento;
use Barryvdh\DomPDF\Facade\Pdf;
use Symfony\Component\HttpFoundation\Response;

/**
 * PDF de una orden de compra o servicio con el modelo del usuario (A4
 * vertical): empresa con logo, título, número y fecha; proveedor; proyecto,
 * requerimiento, condición de pago y contrato; productos; totales y monto
 * en letras; firmas (elaborado y aprobado por) y términos y condiciones.
 * Si la orden aún no está aprobada, lo dice («SIN VALIDEZ»).
 */
class OrdenPdf
{
    public function generar(Orden $orden): Response
    {
        return response($this->contenido($orden), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.self::nombreArchivo($orden).'"',
        ]);
    }

    /** «orden-OC-00001-2026.pdf» */
    public static function nombreArchivo(Orden $orden): string
    {
        $orden->loadMissing('tipoOrden:id,abreviatura');

        return 'orden-'.($orden->tipoOrden?->abreviatura ? $orden->tipoOrden->abreviatura.'-' : '').$orden->numero.'.pdf';
    }

    /** Los bytes del PDF (también para adjuntarlo al correo del proveedor). */
    public function contenido(Orden $orden): string
    {
        $pdf = Pdf::loadHTML($this->html($orden))->setPaper('a4', 'portrait')->setOption('isFontSubsettingEnabled', true);

        $dompdf = $pdf->getDomPDF();
        $dompdf->render();
        $canvas = $dompdf->getCanvas();
        $fuente = $dompdf->getFontMetrics()->getFont('DejaVu Sans');
        $canvas->page_text($canvas->get_width() - 100, $canvas->get_height() - 22, 'Página {PAGE_NUM} de {PAGE_COUNT}', $fuente, 7, [0.4, 0.4, 0.4]);

        return $dompdf->output();
    }

    /** El HTML del PDF (plantilla documentos/orden). */
    public function html(Orden $orden): string
    {
        $o = OrdenFormato::detalle($orden);
        $firmas = collect($o['firmas'])->keyBy('quien');
        $lleva = [];
        if (AprobacionOrdenes::usaAdministrador($o['modo_firmas']) || $firmas->has('administrador')) {
            $lleva[] = ['firma' => $firmas->get('administrador'),
                'pendiente' => $o['ambito'] === 'proyecto' ? 'Administrador de obra' : 'Administrador corporativo'];
        }
        if (AprobacionOrdenes::usaGerente($o['modo_firmas']) || $firmas->has('gerente')) {
            $lleva[] = ['firma' => $firmas->get('gerente'), 'pendiente' => 'Gerente general'];
        }
        $dinero = fn ($n, $dec = 2) => number_format((float) $n, $dec, '.', ',');
        $precio = function ($n) use ($dinero) {
            $txt = $dinero($n, 4);
            // hasta 4 decimales, mínimo 2: 25.5000 → 25.50; 1.1234 → 1.1234
            return preg_replace('/(\.\d{2}\d*?)0+$/', '$1', $txt);
        };

        return view('documentos.orden', [
            'o' => $o,
            'logo' => ReporteListadoPdf::logoEnLinea($orden->empresa),
            'fecha' => $orden->fecha?->format('d/m/Y'),
            'simbolo' => $o['moneda']['simbolo'] ?? '',
            'firmas' => $lleva,
            'dinero' => $dinero,
            'precio' => $precio,
            'cantidad' => fn ($n) => rtrim(rtrim(number_format((float) $n, 4, '.', ','), '0'), '.'),
            'impreso' => now(Requerimiento::ZONA)->format('d/m/Y H:i'),
        ])->render();
    }
}
