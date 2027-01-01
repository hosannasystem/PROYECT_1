<?php

namespace App\Services;

use App\Models\PedidoAlimentacion;
use App\Models\Requerimiento;

/** El «Pedido de alimentación» impreso, como el modelo de la empresa. Sin conformidad, esas columnas salen vacías. */
class PedidoAlimentacionPdf
{
    public static function generar(PedidoAlimentacion $p): string
    {
        return ResumenMetradosDocumento::imprimir(self::html($p), true);
    }

    public static function html(PedidoAlimentacion $p): string
    {
        $p->load(['dias', 'empresa', 'proyecto', 'proveedor', 'fase', 'requerimiento']);

        return view('documentos.pedido-alimentacion', ['p' => $p, 'empresa' => $p->empresa, 'logo' => ReporteListadoPdf::logoEnLinea($p->empresa), 'comidas' => PedidoAlimentacion::COMIDAS,
            'totales' => PedidosAlimentacion::totales($p), 'dias' => PedidosAlimentacion::porDia($p), 'conf' => ConformidadComidas::resumen($p), 'celdas' => $p->dias->keyBy(fn ($d) => "{$d->fecha->toDateString()}|{$d->comida}"), 'creado' => $p->created_at->copy()->setTimezone(Requerimiento::ZONA)])->render();
    }
}
