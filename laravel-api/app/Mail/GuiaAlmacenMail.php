<?php

namespace App\Mail;

use App\Models\EnvioAlmacen;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Correo al «correo de guías» del almacén con el PDF de la guía que subió
 * el logístico (Bloque F): «Hola, se envía la guía del requerimiento N°
 * 0001-0007-2026 del área de CONTROL DE CALIDAD con número de Orden de
 * Compra N° 00001-2026 para tu registro de ingreso a almacén.» El PDF no se
 * guarda en el servidor: solo viaja en este correo.
 */
class GuiaAlmacenMail extends Mailable
{
    /** @param  array{nombre: string, contenido: string}  $pdf */
    public function __construct(public EnvioAlmacen $envio, public array $pdf) {}

    public function envelope(): Envelope
    {
        $e = $this->envio;
        $empresa = $e->empresa;

        return new Envelope(
            from: new Address($empresa->correo_envio, $empresa->correo_envio_nombre ?: $empresa->razon_social),
            subject: "Guía {$e->guia} - Requerimiento N° {$e->requerimiento->numero} - {$e->almacen->nombre}",
        );
    }

    public function content(): Content
    {
        $e = $this->envio;

        return new Content(view: 'correos.guia_almacen', with: [
            'e' => $e,
            'empresa' => $e->empresa,
            'mensaje' => self::mensaje($e),
            'nombre' => $this->pdf['nombre'],
        ]);
    }

    public function attachments(): array
    {
        return [Attachment::fromData(fn () => $this->pdf['contenido'], $this->pdf['nombre'])->withMime('application/pdf')];
    }

    public static function mensaje(EnvioAlmacen $e): string
    {
        $e->loadMissing(['requerimiento', 'orden.tipoOrden']);

        return "Hola, se envía la guía del requerimiento N° {$e->requerimiento->numero} del área de {$e->requerimiento->area_nombre}"
            .($e->orden ? ' con número de '.OrdenProveedorMail::nombreOrden($e->orden)." N° {$e->orden->numero}" : ' (la orden se generará con lo que recibas)')
            .' para tu registro de ingreso a almacén.';
    }
}
