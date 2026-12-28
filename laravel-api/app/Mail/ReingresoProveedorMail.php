<?php

namespace App\Mail;

use App\Models\ReingresoAlmacen;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Correo a un «Correo de recepción» de la empresa cuando el proveedor envía
 * la guía de un reingreso (Bloque F): «El proveedor PEPITO SAC ha enviado la
 * guía E001-0056 por el reingreso de material faltante de la Orden de Compra
 * N° 00001-2026.» + el PDF de la guía (no se guarda en el servidor).
 */
class ReingresoProveedorMail extends Mailable
{
    /** @param  array{nombre: string, contenido: string}  $pdf */
    public function __construct(public ReingresoAlmacen $reingreso, public array $pdf) {}

    public function envelope(): Envelope
    {
        $r = $this->reingreso;
        $empresa = $r->item->envio->empresa;

        return new Envelope(
            from: new Address($empresa->correo_envio, $empresa->correo_envio_nombre ?: $empresa->razon_social),
            subject: "Reingreso de material - Guía {$r->guia} - {$r->proveedor->razon_social}",
        );
    }

    public function content(): Content
    {
        $r = $this->reingreso;
        $e = $r->item->envio;

        return new Content(view: 'correos.reingreso_proveedor', with: [
            'r' => $r,
            'i' => $r->item,
            'e' => $e,
            'empresa' => $e->empresa,
            'mensaje' => self::mensaje($r),
            'nombre' => $this->pdf['nombre'],
        ]);
    }

    public function attachments(): array
    {
        return [Attachment::fromData(fn () => $this->pdf['contenido'], $this->pdf['nombre'])->withMime('application/pdf')];
    }

    public static function mensaje(ReingresoAlmacen $r): string
    {
        $r->loadMissing(['proveedor', 'item.envio.orden.tipoOrden', 'item.envio.requerimiento']);
        $orden = $r->item->envio->orden;

        return "El proveedor {$r->proveedor->razon_social} ha enviado la guía {$r->guia} por el reingreso de material faltante de la "
            .($orden ? OrdenProveedorMail::nombreOrden($orden)." N° {$orden->numero}." : "guía {$r->item->envio->guia} del requerimiento N° {$r->item->envio->requerimiento->numero}.");
    }
}
