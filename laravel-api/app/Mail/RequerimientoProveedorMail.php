<?php

namespace App\Mail;

use App\Models\Proveedor;
use App\Models\Requerimiento;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Correo al proveedor con el requerimiento (hoja del usuario, paso 5):
 * «Hola PEPITO SAC, te hemos enviado el Requerimiento N° 0001-0007-2026,
 * para tu atención.» + PDF con solo sus productos.
 */
class RequerimientoProveedorMail extends Mailable
{
    public function __construct(
        public Requerimiento $requerimiento,
        public Proveedor $proveedor,
        public string $pdf,
    ) {}

    public function envelope(): Envelope
    {
        $empresa = $this->requerimiento->empresa;

        return new Envelope(
            from: new Address($empresa->correo_envio, $empresa->correo_envio_nombre ?: $empresa->razon_social),
            subject: "Requerimiento N° {$this->requerimiento->numero} - {$empresa->razon_social}",
        );
    }

    public function content(): Content
    {
        return new Content(view: 'correos.requerimiento_proveedor', with: [
            'empresa' => $this->requerimiento->empresa,
            'portal' => rtrim(config('app.frontend_url'), '/').'/login?actor=proveedor',
        ]);
    }

    public function attachments(): array
    {
        return [
            Attachment::fromData(fn () => $this->pdf, 'requerimiento-'.$this->requerimiento->numero.'.pdf')->withMime('application/pdf'),
        ];
    }
}
