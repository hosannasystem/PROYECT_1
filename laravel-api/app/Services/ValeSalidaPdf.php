<?php

namespace App\Services;

use App\Models\Requerimiento;
use App\Models\TrasladoAlmacenSalida;
use App\Models\ValeSalida;
use App\Models\ValeSalidaDespacho;
use Barryvdh\DomPDF\Facade\Pdf;
use Symfony\Component\HttpFoundation\Response;

/**
 * PDF del VALE DE SALIDA en A5 horizontal, una hoja por entrega del
 * almacenero (salida 1, salida 2…): datos de la empresa, número del vale,
 * control del formato (versión y fecha), lo pedido, lo entregado en esa
 * salida y lo que falta, y las firmas (solicitado, autorizado, entregado y
 * recibido por). Sin entrega es el vale como se pidió, con lo entregado hasta hoy.
 */
class ValeSalidaPdf
{
    public function generar(ValeSalida $vale, ?ValeSalidaDespacho $despacho = null): Response
    {
        return response($this->contenido($vale, $despacho), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="vale-salida-'.$vale->numero.($despacho ? '-salida-'.$despacho->numero : '').'.pdf"',
        ]);
    }

    public function contenido(ValeSalida $vale, ?ValeSalidaDespacho $despacho = null): string
    {
        $vale->loadMissing(['empresa', 'proyecto:id,codigo,nombre', 'almacen:id,codigo,nombre', 'area:id,nombre',
            'items.unidadMedida:id,nombre,abreviatura', 'items.material:id,codigo', 'items.responsables']);
        $despacho?->loadMissing('items.responsables.responsable');
        $porItem = ($despacho?->items ?? collect())->keyBy('vale_salida_item_id');
        $estaSalida = $despacho ? $porItem->map->cantidad : $vale->items->pluck('cantidad_entregada', 'id');
        // Entregado hasta esta salida (incluida): para que una copia vieja diga lo que faltaba entonces.
        $hastaAqui = $despacho === null ? $estaSalida : \App\Models\ValeSalidaDespachoItem::query()
            ->join('vale_salida_despachos as d', 'd.id', '=', 'vale_salida_despacho_items.vale_salida_despacho_id')
            ->where('d.vale_salida_id', $vale->id)->where('d.numero', '<=', $despacho->numero)
            ->groupBy('vale_salida_item_id')->selectRaw('vale_salida_item_id, SUM(vale_salida_despacho_items.cantidad) AS c')
            ->pluck('c', 'vale_salida_item_id');
        $n = fn ($x) => rtrim(rtrim(number_format((float) $x, 3, '.', ','), '0'), '.');
        // Anulado, rechazado o cerrado: ya no falta entregar nada.
        $espera = $despacho || in_array($vale->estado, ValeSalida::ESPERAN, true);
        $filas = $vale->items->map(function ($i) use ($espera, $estaSalida, $hastaAqui, $porItem, $n) {
            $di = $porItem->get($i->id);

            return [
                'i' => $i,
                'sale' => (float) ($estaSalida[$i->id] ?? 0),
                'falta' => $espera ? round((float) $i->cantidad - (float) ($hastaAqui[$i->id] ?? 0), 3) : 0,
                // Retornable: a quién se entregó en esta salida y en qué estado.
                'reciben' => $di ? $di->responsables->sortBy(fn ($r) => $r->responsable?->trabajador_codigo)
                    ->map(fn ($r) => $r->responsable?->trabajador_codigo.' '.$r->responsable?->trabajador_nombre.' ('.$n($r->cantidad).')')->implode(', ') : '',
                'estado' => $di && $di->estado_material
                    ? (TrasladoAlmacenSalida::ESTADOS_MATERIAL[$di->estado_material] ?? $di->estado_material).' · '.(TrasladoAlmacenSalida::CONDICIONES[$di->condicion] ?? $di->condicion)
                    : '',
            ];
        });
        $hora = fn ($t) => $t ? $t->copy()->setTimezone(Requerimiento::ZONA) : null;

        $pdf = Pdf::loadView('documentos.vale-salida', [
            'vale' => $vale,
            'despacho' => $despacho,
            'empresa' => $vale->empresa,
            'logo' => ReporteListadoPdf::logoEnLinea($vale->empresa),
            'filas' => $filas,
            'solicitado' => $hora($vale->solicitado_en),
            'autorizado' => $hora($vale->autorizado_en),
            'entregado' => $hora($despacho?->created_at),
            'n' => $n,
            'impreso' => now(Requerimiento::ZONA)->format('d/m/Y H:i'),
        ])->setPaper('a5', 'landscape')->setOption('isFontSubsettingEnabled', true);

        $dompdf = $pdf->getDomPDF();
        $dompdf->render();
        $canvas = $dompdf->getCanvas();
        $fuente = $dompdf->getFontMetrics()->getFont('DejaVu Sans');
        $canvas->page_text($canvas->get_width() - 90, $canvas->get_height() - 18, 'Página {PAGE_NUM} de {PAGE_COUNT}', $fuente, 6, [0.4, 0.4, 0.4]);

        return $dompdf->output();
    }
}
