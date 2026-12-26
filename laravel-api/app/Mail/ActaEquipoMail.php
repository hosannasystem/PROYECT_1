<?php

namespace App\Mail;

use App\Models\Empresa;
use App\Models\EquipoActa;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Acta de inspección, con sus fotos, al «correo de equipos» del proyecto. El PDF no se guarda en el servidor: solo viaja en este correo. */
class ActaEquipoMail extends Mailable
{
    /** @param  array{nombre: string, contenido: string}  $pdf */
    public function __construct(public Empresa $empresa, public EquipoActa $acta, public array $pdf, public int $fotos) {}

    public function envelope(): Envelope
    {
        $a = $this->acta;

        return new Envelope(
            from: new Address($this->empresa->correo_envio, $this->empresa->correo_envio_nombre ?: $this->empresa->razon_social),
            subject: $a->titulo()." - {$a->equipo_codigo} {$a->equipo_nombre} - {$a->proyecto->codigo}".($a->envios > 0 ? ' (corregida)' : ''),
        );
    }

    public function content(): Content
    {
        return new Content(view: 'correos.acta_equipo', with: ['a' => $this->acta, 'empresa' => $this->empresa, 'nombre' => $this->pdf['nombre'], 'fotos' => $this->fotos]);
    }

    public function attachments(): array
    {
        return [Attachment::fromData(fn () => $this->pdf['contenido'], $this->pdf['nombre'])->withMime('application/pdf')];
    }
}
