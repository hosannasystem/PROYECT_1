<?php

namespace App\Mail;

use App\Models\Empresa;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Correo al proveedor con la valorización aprobada de sus equipos, en PDF. */
class ValorizacionProveedorMail extends Mailable
{
    /**
     * @param  array  $hoja  la de HojaValorizacionProveedor
     * @param  array{nombre: string, contenido: string}  $pdf
     */
    public function __construct(public Empresa $empresa, public string $proyecto, public array $hoja, public array $pdf) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            from: new Address($this->empresa->correo_envio, $this->empresa->correo_envio_nombre ?: $this->empresa->razon_social),
            subject: 'Valorización de equipos N° '.str_pad((string) $this->hoja['numero'], 2, '0', STR_PAD_LEFT)." ({$this->hoja['periodo']}) - {$this->empresa->razon_social}",
        );
    }

    public function content(): Content
    {
        return new Content(view: 'correos.valorizacion_proveedor', with: ['f' => fn (string $d) => date('d/m/Y', strtotime($d))]);
    }

    public function attachments(): array
    {
        return [Attachment::fromData(fn () => $this->pdf['contenido'], $this->pdf['nombre'])->withMime('application/pdf')];
    }
}
