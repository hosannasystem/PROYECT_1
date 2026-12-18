<?php

namespace App\Mail;

use App\Models\Comprobante;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Correo a un «Correo de recepción» de la empresa con el comprobante que
 * envió el proveedor (Bloque E3): «El proveedor X ha enviado la FACTURA N°
 * E001-0056 por el monto total de S/ 4.00 según la Orden de Compra N°
 * 00001-2026.» + los archivos (PDF/XML) que le tocan a ese correo. Los
 * archivos no se guardan en el servidor: solo viajan en este correo.
 * Si `anulado` es true, es el aviso de anulación (sin archivos).
 */
class ComprobanteProveedorMail extends Mailable
{
    /**
     * @param  array<int, array{nombre: string, contenido: string, mime: string}>  $adjuntos
     */
    public function __construct(
        public Comprobante $comprobante,
        public array $adjuntos = [],
        public bool $anulado = false,
    ) {}

    public function envelope(): Envelope
    {
        $c = $this->comprobante;
        $empresa = $c->orden->empresa;

        return new Envelope(
            from: new Address($empresa->correo_envio, $empresa->correo_envio_nombre ?: $empresa->razon_social),
            subject: ($this->anulado ? 'ANULADO: ' : '')."{$c->tipo_comprobante} {$c->serie_numero} - {$c->proveedor->razon_social}",
        );
    }

    public function content(): Content
    {
        $c = $this->comprobante;

        return new Content(view: 'correos.comprobante_proveedor', with: [
            'c' => $c,
            'empresa' => $c->orden->empresa,
            'mensaje' => self::mensaje($c),
            'anulado' => $this->anulado,
            'nombres' => array_column($this->adjuntos, 'nombre'),
        ]);
    }

    public function attachments(): array
    {
        return array_map(fn ($a) => Attachment::fromData(fn () => $a['contenido'], $a['nombre'])->withMime($a['mime']), $this->adjuntos);
    }

    /** «El proveedor PEDRITO SAC ha enviado la FACTURA N° E001-0056 por el monto total de S/ 4.00 según la Orden de Compra N° 00001-2026.» */
    public static function mensaje(Comprobante $c): string
    {
        $c->loadMissing(['proveedor', 'moneda', 'orden.tipoOrden']);

        return "El proveedor {$c->proveedor->razon_social} ha enviado la {$c->tipo_comprobante} N° {$c->serie_numero}"
            .' por el monto total de '.($c->moneda?->simbolo ?? '').' '.number_format((float) $c->monto, 2, '.', ',')
            .' según la '.OrdenProveedorMail::nombreOrden($c->orden)." N° {$c->orden->numero}.";
    }
}
