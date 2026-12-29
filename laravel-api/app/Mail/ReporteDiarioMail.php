<?php

namespace App\Mail;

use App\Models\Empresa;
use App\Models\Proyecto;
use App\Models\ReporteDiario;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Reporte diario aprobado, con sus fotos, a los correos de la obra. El PDF no se guarda en el servidor: solo viaja en este correo. */
class ReporteDiarioMail extends Mailable
{
    /** @param  array{nombre: string, contenido: string}  $pdf */
    public function __construct(public Empresa $empresa, public Proyecto $proyecto, public ReporteDiario $reporte, public array $pdf, public int $fotos, public bool $corregido) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            from: new Address($this->empresa->correo_envio, $this->empresa->correo_envio_nombre ?: $this->empresa->razon_social),
            subject: "Reporte diario {$this->reporte->fecha->format('d/m/Y')} - {$this->proyecto->codigo} {$this->proyecto->nombre}".($this->corregido ? ' (corregido)' : ''),
        );
    }

    public function content(): Content
    {
        return new Content(view: 'correos.reporte_diario', with: ['r' => $this->reporte, 'nombre' => $this->pdf['nombre']]);
    }

    public function attachments(): array
    {
        return [Attachment::fromData(fn () => $this->pdf['contenido'], $this->pdf['nombre'])->withMime('application/pdf')];
    }
}
