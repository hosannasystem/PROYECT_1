<?php

namespace App\Http\Controllers;

use App\Models\CuentaEmpresa;
use App\Models\Empresa;
use App\Models\PagoProveedor;
use App\Services\CuentasEmpresa;
use App\Services\PagosPendientesDocumento;
use App\Services\PagosRealizadosDocumento;
use App\Services\PagosTesoreria;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** «Pagar a proveedores» (Tesorería). */
class PagosTesoreriaController extends Controller
{
    /** De cuándo a cuándo se pagó: las dos fechas o ninguna. */
    private const FECHAS = ['desde' => ['nullable', 'required_with:hasta', 'date_format:Y-m-d'], 'hasta' => ['nullable', 'required_with:desde', 'date_format:Y-m-d', 'after_or_equal:desde']];

    private const FECHAS_MAL = ['desde.*' => 'Elige las dos fechas.', 'hasta.after_or_equal' => 'La segunda fecha no puede ser anterior a la primera.', 'hasta.*' => 'Elige las dos fechas.'];

    public function index(Request $request)
    {
        $f = $request->validate(['vista' => ['nullable', Rule::in(['pendientes', 'pagados'])], 'buscar' => ['nullable', 'string', 'max:100'], 'tipo' => ['nullable', 'string', 'max:100'], 'page' => ['nullable', 'integer', 'min:1'], ...self::FECHAS], self::FECHAS_MAL);
        $empresa = $request->user()->empresa_id;
        $buscar = (string) ($f['buscar'] ?? '');

        return response()->json(($f['vista'] ?? null) === 'pagados' ? PagosTesoreria::pagados($empresa, $f, (int) ($f['page'] ?? 1)) : PagosTesoreria::pendientes($empresa, $buscar, $f['tipo'] ?? null));
    }

    public function pdf(Request $request, PagosPendientesDocumento $documento)
    {
        [$empresa, $d] = $this->porPagar($request);
        if (($n = $d['data']->count()) > PagosPendientesDocumento::MAX_PDF) {
            throw ValidationException::withMessages(['filtro' => ["Son $n comprobantes, demasiados para un PDF (máximo ".PagosPendientesDocumento::MAX_PDF.'). Usa un filtro o descarga el Excel.']]);
        }

        return $documento->pdf($empresa, $d);
    }

    public function excel(Request $request, PagosPendientesDocumento $documento)
    {
        return $documento->excel(...$this->porPagar($request));
    }

    public function excelPagados(Request $request, PagosRealizadosDocumento $documento)
    {
        $f = $request->validate(['buscar' => ['nullable', 'string', 'max:100'], 'tipo' => ['nullable', 'string', 'max:100'], ...self::FECHAS], self::FECHAS_MAL);
        $empresa = $request->user()->empresa_id;

        return $documento->excel(Empresa::findOrFail($empresa), PagosTesoreria::pagadosCompleto($empresa, $f));
    }

    /** @return array{0: Empresa, 1: array} */
    private function porPagar(Request $request): array
    {
        $f = $request->validate(['buscar' => ['nullable', 'string', 'max:100'], 'tipo' => ['nullable', 'string', 'max:100'], 'filtro' => ['nullable', Rule::in(array_keys(PagosTesoreria::FILTROS))]], ['*' => 'Ese filtro no es válido.']);
        $empresa = $request->user()->empresa_id;

        return [Empresa::findOrFail($empresa), PagosTesoreria::porPagar($empresa, (string) ($f['buscar'] ?? ''), $f['filtro'] ?? null, $f['tipo'] ?? null)];
    }

    public function cuentas(Request $request, int $comprobante)
    {
        return response()->json(PagosTesoreria::cuentas($request->user()->empresa_id, $comprobante));
    }

    public function reprogramar(Request $request, int $comprobante)
    {
        $d = $request->validate(['fecha' => ['required', 'date_format:Y-m-d', 'before:2100-01-01'], 'comentario' => ['required', 'string', 'max:300']],
            ['fecha.required' => 'Elige la nueva fecha.', 'fecha.*' => 'Esa fecha no es válida.', 'comentario.required' => 'Escribe por qué lo reprogramas.', 'comentario.*' => 'El comentario va hasta 300 letras.']);
        $fila = PagosTesoreria::reprogramar($request->user(), $comprobante, $d['fecha'], $this->texto($d['comentario'], 'comentario', 'Escribe por qué lo reprogramas.'));

        return response()->json(['message' => "Pago {$fila['programacion']['numero']} reprogramado.", 'data' => $fila]);
    }

    public function pagar(Request $request, int $comprobante)
    {
        $d = $request->validate([
            'tipo' => ['required', Rule::in([PagoProveedor::PROVEEDOR, PagoProveedor::DETRACCION])],
            'fecha' => ['required', 'date_format:Y-m-d'],
            'banco' => ['required', 'string', 'max:100'],
            'cuenta' => ['nullable', 'string', 'max:30'],
            'cuenta_empresa_id' => ['nullable', 'integer'],
            'monto_cuenta' => ['nullable', 'numeric', 'gt:0', 'max:999999999999', 'decimal:0,2'],
            'operacion' => ['required', 'string', 'max:40', 'regex:/^\s*[A-Za-z0-9][A-Za-z0-9\-\/ ]*$/'],
        ], [
            'tipo.*' => 'Elige qué se paga.', 'fecha.required' => 'Escribe la fecha de pago.', 'fecha.*' => 'Esa fecha no es válida.', 'banco.required' => 'Escribe el banco.', 'banco.*' => 'El banco va hasta 100 letras.',
            'cuenta_empresa_id.*' => 'Elige de qué cuenta sale el dinero.', 'monto_cuenta.*' => 'Lo que salió debe ser mayor que 0, con hasta 2 decimales.', 'cuenta.*' => 'La cuenta va hasta 30 letras o números.', 'operacion.required' => 'Digita el número.', 'operacion.regex' => 'El número lleva solo letras, números, guiones o barras.', 'operacion.max' => 'El número va hasta 40.',
        ]);
        $cuenta = trim((string) ($d['cuenta'] ?? ''));
        $fila = PagosTesoreria::pagar($request->user(), $comprobante, ['tipo' => $d['tipo'], 'fecha' => $d['fecha'], 'banco' => $this->texto($d['banco'], 'banco', 'Escribe el banco.'),
            'cuenta' => $cuenta === '' ? null : mb_strtoupper($cuenta), 'operacion' => $this->texto($d['operacion'], 'operacion', 'Digita el número.'),
            'cuenta_empresa_id' => $d['cuenta_empresa_id'] ?? null, 'monto_cuenta' => $d['monto_cuenta'] ?? null]);
        $sale = empty($d['cuenta_empresa_id']) ? null : CuentaEmpresa::with('moneda:id,simbolo')->find($d['cuenta_empresa_id']);
        $que = $d['tipo'] === PagoProveedor::DETRACCION ? 'Detracción pagada.' : 'Pago al proveedor registrado.';

        return response()->json(['message' => $que.($fila['pagado'] ? ' El comprobante quedó pagado.' : ($d['tipo'] === PagoProveedor::DETRACCION ? ' Falta pagar al proveedor.' : ' Falta la detracción.')), 'aviso' => $sale ? CuentasEmpresa::aviso($sale) : null, 'data' => $fila]);
    }

    public function anular(Request $request, int $comprobante, string $tipo)
    {
        $d = $request->validate(['motivo' => ['required', 'string', 'max:300']], ['motivo.required' => 'Escribe por qué anulas el pago.', 'motivo.*' => 'El motivo va hasta 300 letras.']);

        return response()->json(['message' => 'Pago anulado.', 'data' => PagosTesoreria::anular($request->user(), $comprobante, $tipo, $this->texto($d['motivo'], 'motivo', 'Escribe por qué anulas el pago.'))]);
    }

    private function texto(string $t, string $campo, string $vacio): string
    {
        $t = mb_strtoupper(trim(preg_replace('/\s+/u', ' ', $t)));

        return $t !== '' ? $t : throw ValidationException::withMessages([$campo => [$vacio]]);
    }
}
