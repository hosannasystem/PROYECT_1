<?php

namespace App\Http\Controllers;

use App\Models\Comprobante;
use App\Services\OrdenPdf;
use App\Services\PagosProveedores;
use App\Services\RequerimientoPdf;
use App\Services\ValorizacionAlimentacionDocumento;
use App\Services\ValorizacionHospedajeDocumento;
use App\Services\ValorizacionProveedorDocumento;
use Illuminate\Http\Request;

/** «Programar pagos» (Logística): lo pendiente de pago a proveedores, con la fecha en que se pagará. */
class ProgramarPagosController extends Controller
{
    public function index(Request $request)
    {
        $f = $request->validate(['buscar' => ['nullable', 'string', 'max:100']]);

        return response()->json(PagosProveedores::lista($request->user()->empresa_id, (string) ($f['buscar'] ?? '')));
    }

    public function programar(Request $request, int $comprobante)
    {
        $d = $request->validate(['fecha' => ['required', 'date_format:Y-m-d', 'before:2100-01-01']], ['fecha.required' => 'Elige la fecha de pago.', 'fecha.*' => 'Esa fecha no es válida.']);
        $fila = PagosProveedores::programar($request->user(), $comprobante, $d['fecha']);

        return response()->json(['message' => "Pago {$fila['programacion']['numero']} programado.", 'data' => $fila]);
    }

    public function quitar(Request $request, int $comprobante)
    {
        return response()->json(['message' => 'Se quitó la programación.', 'data' => PagosProveedores::quitar($request->user()->empresa_id, $comprobante)]);
    }

    public function glosa(Request $request, int $comprobante)
    {
        $d = $request->validate(['glosa' => ['present', 'nullable', 'string', 'max:20000']], ['glosa.*' => 'Esa glosa no es válida.']);

        return response()->json(['message' => 'Glosa guardada.', 'data' => PagosProveedores::glosa($request->user()->empresa_id, $comprobante, (string) $d['glosa'])]);
    }

    public function ordenPdf(Request $request, int $comprobante, OrdenPdf $pdf)
    {
        return $pdf->generar($this->comprobante($request, $comprobante)->orden);
    }

    /** El requerimiento o la valorización de la que salió la orden. */
    public function origenPdf(Request $request, int $comprobante, RequerimientoPdf $requerimiento, ValorizacionProveedorDocumento $valorizacion)
    {
        $orden = $this->comprobante($request, $comprobante)->orden;

        if ($orden->valorizacion_alimentacion_id) {
            return ValorizacionAlimentacionDocumento::pdf($orden->valorizacionAlimentacion);
        }
        if ($orden->valorizacion_hospedaje_id) {
            return ValorizacionHospedajeDocumento::en('pdf', $orden->valorizacionHospedaje);
        }

        return $orden->valorizacion_proveedor_id ? $valorizacion->pdf($orden->valorizacion) : $requerimiento->generar($orden->requerimiento);
    }

    private function comprobante(Request $request, int $id): Comprobante
    {
        return PagosProveedores::buscar($request->user()->empresa_id, $id);
    }
}
