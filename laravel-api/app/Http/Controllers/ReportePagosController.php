<?php

namespace App\Http\Controllers;

use App\Models\Empresa;
use App\Services\PagosProveedores;
use App\Services\ReportePagos;
use App\Services\ReportePagosDocumento;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** «Reporte de pagos»: Tesorería, Contabilidad, el gerente y el administrador corporativo. */
class ReportePagosController extends Controller
{
    public function index(Request $request)
    {
        $f = $this->filtros($request);

        return response()->json(ReportePagos::ver($request->user()->empresa_id, $f, (int) ($f['pagina'] ?? 1)) + ['hoy' => PagosProveedores::hoy(), 'opciones' => ReportePagos::opciones($request->user()->empresa_id)]);
    }

    public function pdf(Request $request, ReportePagosDocumento $documento)
    {
        [$empresa, $d, $filtros] = $this->datos($request);
        if (($n = $d['data']->count()) > ReportePagosDocumento::MAX_PDF) {
            throw ValidationException::withMessages(['hasta' => ["Son $n pagos, demasiados para un PDF (máximo ".ReportePagosDocumento::MAX_PDF.'). Elige menos días o descarga el Excel.']]);
        }

        return $documento->pdf($empresa, $d, $filtros);
    }

    public function excel(Request $request, ReportePagosDocumento $documento)
    {
        return $documento->excel(...$this->datos($request));
    }

    private function datos(Request $request): array
    {
        $f = $this->filtros($request);
        $empresa = $request->user()->empresa_id;

        return [Empresa::findOrFail($empresa), ReportePagos::ver($empresa, $f), ReportePagos::filtros($empresa, $f)];
    }

    /** Sin fechas: lo que va del mes. */
    private function filtros(Request $request): array
    {
        abort_unless(ReportePagos::ve($request->user()), 403, 'El reporte de pagos lo ven Tesorería, Contabilidad, el gerente y el administrador corporativo.');
        $f = $request->validate(['desde' => ['nullable', 'required_with:hasta', 'date_format:Y-m-d'], 'hasta' => ['nullable', 'required_with:desde', 'date_format:Y-m-d', 'after_or_equal:desde'],
            'proveedor_id' => ['nullable', 'integer', 'min:1'], 'proyecto_id' => ['nullable', 'integer', 'min:0'], 'cuenta_id' => ['nullable', 'integer', 'min:0'], 'tipo' => ['nullable', 'string', 'max:100'],
            'pago' => ['nullable', Rule::in(array_keys(ReportePagos::PAGOS))], 'buscar' => ['nullable', 'string', 'max:100'], 'pagina' => ['nullable', 'integer', 'min:1']],
            ['desde.*' => 'Elige las dos fechas.', 'hasta.after_or_equal' => 'La segunda fecha no puede ser anterior a la primera.', 'hasta.*' => 'Elige las dos fechas.', '*' => 'Ese filtro no es válido.']);
        $hoy = PagosProveedores::hoy();
        $f['desde'] ??= substr($hoy, 0, 8).'01';
        $f['hasta'] ??= $hoy;
        if (Carbon::parse($f['desde'])->diffInDays(Carbon::parse($f['hasta'])) >= ReportePagos::DIAS) {
            throw ValidationException::withMessages(['hasta' => ['Elige como máximo un año.']]);
        }

        return $f + ['proveedor_id' => null, 'proyecto_id' => null, 'cuenta_id' => null, 'tipo' => null, 'pago' => null, 'buscar' => null];
    }
}
