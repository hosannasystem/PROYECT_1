<?php

namespace App\Mail;

use App\Models\Orden;
use App\Services\OrdenPdf;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Correo al proveedor con su orden aprobada: «Hola PEPITO SAC, te hemos
 * enviado la Orden de Compra N° 00001-2026.» + el PDF de la orden.
 */
class OrdenProveedorMail extends Mailable
{
    public function __construct(
        public Orden $orden,
        public string $pdf,
    ) {}

    public function envelope(): Envelope
    {
        $empresa = $this->orden->empresa;

        return new Envelope(
            from: new Address($empresa->correo_envio, $empresa->correo_envio_nombre ?: $empresa->razon_social),
            subject: self::nombreOrden($this->orden)." N° {$this->orden->numero} - {$empresa->razon_social}",
        );
    }

    public function content(): Content
    {
        return new Content(view: 'correos.orden_proveedor', with: [
            'empresa' => $this->orden->empresa,
            'proveedor' => $this->orden->proveedor,
            'nombreOrden' => self::nombreOrden($this->orden),
            'portal' => rtrim(config('app.frontend_url'), '/').'/login?actor=proveedor',
        ]);
    }

    public function attachments(): array
    {
        return [
            Attachment::fromData(fn () => $this->pdf, OrdenPdf::nombreArchivo($this->orden))->withMime('application/pdf'),
        ];
    }

    /** «Orden de Compra», «Orden de Servicio»… */
    public static function nombreOrden(Orden $orden): string
    {
        $orden->loadMissing('tipoOrden:id,nombre');

        return 'Orden de '.mb_convert_case(mb_strtolower($orden->tipoOrden?->nombre ?? ''), MB_CASE_TITLE);
    }
}
