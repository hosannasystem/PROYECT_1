<?php

namespace App\Services;

use App\Models\Proveedor;
use App\Models\Requerimiento;
use App\Models\RequerimientoItemAsignacion;
use Barryvdh\DomPDF\Facade\Pdf;
use Symfony\Component\HttpFoundation\Response;

/**
 * PDF de un requerimiento con el formato del modelo de la empresa (A4
 * vertical): logo y datos de la empresa, número correlativo - código de
 * área - año, datos del solicitante, detalle y firmas.
 *
 * Para un proveedor (Bloque E1) lleva solo sus productos vigentes y la
 * columna ATENDER con OK en los que ya atendió.
 */
class RequerimientoPdf
{
    public function generar(Requerimiento $req, ?Proveedor $proveedor = null): Response
    {
        return response($this->contenido($req, $proveedor), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="requerimiento-'.$req->numero.'.pdf"',
        ]);
    }

    /** Los bytes del PDF (también para adjuntarlo al correo del proveedor). */
    public function contenido(Requerimiento $req, ?Proveedor $proveedor = null): string
    {
        if ($proveedor) {
            $req = clone $req; // no recortar los productos del objeto de quien llama
        }
        $req->loadMissing(['empresa', 'tipoRequerimiento', 'proyecto', 'items.unidadMedida', 'items.fase', 'aprobaciones.area',
            'items.partida.presupuesto.proyecto', 'items.repartos.partida.presupuesto.proyecto', 'items.gasto.presupuesto.proyecto', 'items.centroAdicional.presupuesto.proyecto', 'items.partidaCorporativa.grupo', 'items.partidaCorporativa.presupuesto']); // a qué se carga cada producto (también lo ve el proveedor)
        $atender = null; // item_id → estado de la respuesta del proveedor
        if ($proveedor) {
            $atender = RequerimientoItemAsignacion::whereIn('requerimiento_item_id', $req->items->pluck('id'))
                ->where('estado', '<>', RequerimientoItemAsignacion::RETIRADO)
                ->whereHas('envio', fn ($q) => $q->where('proveedor_id', $proveedor->id))
                ->pluck('estado', 'requerimiento_item_id')->all();
            $req->setRelation('items', $req->items->filter(fn ($i) => isset($atender[$i->id]))->values());
        }
        $hora = fn ($t) => $t ? $t->copy()->setTimezone(Requerimiento::ZONA) : null;

        $pdf = Pdf::loadView('documentos.requerimiento', [
            'req' => $req,
            'empresa' => $req->empresa,
            'logo' => ReporteListadoPdf::logoEnLinea($req->empresa),
            'partes' => explode('-', $req->numero),
            'solicitado' => $hora($req->created_at),
            'firmas' => $req->aprobaciones->map(fn ($a) => ['a' => $a, 'cuando' => $hora($a->decidido_en)]),
            'estado' => Requerimiento::ESTADOS[$req->estado] ?? $req->estado,
            'proveedor' => $proveedor,
            'atender' => $atender,
            'impreso' => now(Requerimiento::ZONA)->format('d/m/Y H:i'),
        ])->setPaper('a4', 'portrait')->setOption('isFontSubsettingEnabled', true);

        $dompdf = $pdf->getDomPDF();
        $dompdf->render();
        $canvas = $dompdf->getCanvas();
        $fuente = $dompdf->getFontMetrics()->getFont('DejaVu Sans');
        $canvas->page_text($canvas->get_width() - 100, $canvas->get_height() - 22, 'Página {PAGE_NUM} de {PAGE_COUNT}', $fuente, 7, [0.4, 0.4, 0.4]);

        return $dompdf->output();
    }
}
