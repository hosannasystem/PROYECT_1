<?php

namespace App\Mail;

use App\Models\Empresa;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Botón «Probar envío» de la pantalla «Correo de envío» del gerente. */
class PruebaCorreoEnvioMail extends Mailable
{
    public function __construct(public Empresa $empresa) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            from: new Address($this->empresa->correo_envio, $this->empresa->correo_envio_nombre ?: $this->empresa->razon_social),
            subject: 'Prueba del correo de envío - '.$this->empresa->razon_social,
        );
    }

    public function content(): Content
    {
        return new Content(view: 'correos.prueba_correo_envio', with: ['empresa' => $this->empresa]);
    }
}
