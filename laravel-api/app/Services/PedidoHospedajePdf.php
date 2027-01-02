<?php

namespace App\Services;

use App\Models\PedidoHospedaje;
use App\Models\Requerimiento;

/** El «Pedido de hospedaje» impreso, como el modelo de la empresa. Sin conformidad, esas columnas salen vacías. */
class PedidoHospedajePdf
{
    public static function generar(PedidoHospedaje $p): string
    {
        return ResumenMetradosDocumento::imprimir(self::html($p), true);
    }

    public static function html(PedidoHospedaje $p): string
    {
        $p->load(['habitaciones', 'personas', 'cuartos', 'nochesConformes', 'empresa', 'proyecto', 'proveedor', 'fase', 'requerimiento']);

        return view('documentos.pedido-hospedaje', ['p' => $p, 'empresa' => $p->empresa, 'logo' => ReporteListadoPdf::logoEnLinea($p->empresa), 'habitaciones' => PedidosHospedaje::habitaciones($p), 'cuartos' => $p->cuartos->pluck('numero', 'id'), 'conf' => ConformidadHospedaje::resumen($p), 'filas' => ConformidadHospedaje::datos($p)['filas'], 'creado' => $p->created_at->copy()->setTimezone(Requerimiento::ZONA)])->render();
    }
}
