<?php

namespace App\Http\Controllers;

use App\Models\Cliente;
use App\Models\CuentaEmpresa;
use App\Models\Empresa;
use App\Models\Moneda;
use App\Models\Prestamo;
use App\Services\AccesoIngresos;
use App\Services\CuentasEmpresa;
use App\Services\DeudaPrestamistas;
use App\Services\DeudaPrestamistasDocumento;
use App\Services\Prestamos;
use App\Services\PrestamosDocumento;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** «Préstamos»: los ven el gerente, el administrador corporativo y Tesorería; los registra quien diga la configuración de ingresos. */
class PrestamosController extends Controller
{
    private const MONTO = ['numeric', 'max:999999999999', 'decimal:0,2'];

    private const CUENTA = ['cuenta_empresa_id.*' => 'Elige la cuenta.', 'monto_cuenta.*' => 'Escribe un monto con hasta 2 decimales.', 'operacion.required' => 'Escribe el número de operación.', 'operacion.*' => 'El número va hasta 40 letras.', 'otro.*' => 'Vuelve a intentarlo.'];

    public function index(Request $request)
    {
        $f = $this->filtros($request);
        $u = $request->user();

        return response()->json(Prestamos::lista($u->empresa_id, $f, (int) ($f['pagina'] ?? 1)) + ['hoy' => CuentasEmpresa::hoy(), 'dias' => Prestamos::DIAS, 'realiza' => AccesoIngresos::realiza($u), 'ingresos_por' => AccesoIngresos::quien($u->empresa_id), 'estados' => Prestamos::ESTADOS]);
    }

    /** Para elegir en los formularios: quién presta, la moneda y las cuentas. */
    public function opciones(Request $request)
    {
        $this->puedeVer($request);
        $empresa = $request->user()->empresa_id;

        return response()->json(['clientes' => Cliente::where('empresa_id', $empresa)->whereIn('tipo', Prestamo::PRESTAN)->where('activo', true)->orderBy('razon_social')->get(['id', 'tipo', 'documento', 'razon_social']),
            'monedas' => Moneda::where('empresa_id', $empresa)->where('activo', true)->orderBy('id')->get(['id', 'codigo', 'simbolo']), 'max_cuotas' => Prestamos::MAX_CUOTAS,
            'cuentas' => CuentasEmpresa::lista($empresa)->where('activo', true)->map(fn ($c) => array_intersect_key($c, array_flip(['id', 'banco', 'numero', 'tipo', 'moneda_id', 'moneda', 'moneda_codigo', 'saldo', 'saldo_fecha'])))->values()]);
    }

    public function excel(Request $request, PrestamosDocumento $documento)
    {
        $f = $this->filtros($request);

        return $documento->excel(Empresa::findOrFail($request->user()->empresa_id), Prestamos::completo($request->user()->empresa_id, $f));
    }

    /** «Deuda a prestamistas», en «Pagos por realizar»: cuota por cuota. */
    public function cuotas(Request $request)
    {
        $f = $this->filtrosCuotas($request);
        $u = $request->user();

        return response()->json(DeudaPrestamistas::lista($u->empresa_id, $f, (int) ($f['pagina'] ?? 1)) + ['hoy' => CuentasEmpresa::hoy(), 'dias' => Prestamos::DIAS, 'realiza' => AccesoIngresos::realiza($u)]);
    }

    public function cuotasExcel(Request $request, DeudaPrestamistasDocumento $documento)
    {
        return $documento->excel(...$this->cuotasCompleto($request, DeudaPrestamistasDocumento::MAX_EXCEL, 'un solo Excel', 'Usa un filtro o la búsqueda.'));
    }

    /** Solo lo que falta pagar. */
    public function cuotasPdf(Request $request, DeudaPrestamistasDocumento $documento)
    {
        $request->merge(['vista' => 'pendientes']);

        return $documento->pdf(...$this->cuotasCompleto($request, DeudaPrestamistasDocumento::MAX_PDF, 'un PDF', 'Usa un filtro o descarga el Excel.'));
    }

    public function show(Request $request, int $prestamo)
    {
        $this->puedeVer($request);

        return response()->json(Prestamos::detalle($request->user()->empresa_id, $prestamo));
    }

    public function store(Request $request)
    {
        return $this->guardar($request, null);
    }

    public function update(Request $request, int $prestamo)
    {
        return $this->guardar($request, $prestamo);
    }

    public function anular(Request $request, int $prestamo)
    {
        Prestamos::anular($request->user(), $prestamo, $this->motivo($request));

        return response()->json(['message' => 'Préstamo anulado. Lo recibido salió del saldo de la cuenta.']);
    }

    public function pagar(Request $request, int $prestamo, int $numero)
    {
        $this->puedeRegistrar($request);
        $request->merge(['operacion' => $this->texto($request->input('operacion'))]);
        $d = $request->validate(['fecha' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.CuentasEmpresa::hoy()], 'cuenta_empresa_id' => ['required', 'integer'], 'monto_cuenta' => ['nullable', 'gt:0', ...self::MONTO], 'operacion' => ['required', 'string', 'max:40'], 'otro' => ['nullable', 'boolean']],
            ['fecha.before_or_equal' => 'La fecha no puede ser futura.', 'fecha.*' => 'Escribe la fecha del pago.'] + self::CUENTA);
        $c = Prestamos::pagar($request->user(), $prestamo, $numero, $d + ['monto_cuenta' => null], $request->boolean('otro'));

        return response()->json(['message' => "Cuota $numero pagada.", 'aviso' => $d['fecha'] < $c->saldo_fecha->toDateString() ? $this->anterior($c) : CuentasEmpresa::aviso($c)], 201);
    }

    public function anularPago(Request $request, int $prestamo, int $numero)
    {
        Prestamos::anularPago($request->user(), $prestamo, $numero, $this->motivo($request));

        return response()->json(['message' => "Pago de la cuota $numero anulado. El saldo de la cuenta volvió a como estaba."]);
    }

    private function guardar(Request $request, ?int $id)
    {
        $this->puedeRegistrar($request);
        $request->merge(array_map($this->texto(...), $request->only(['descripcion', 'fin', 'tiempo', 'operacion'])));
        $d = $request->validate([
            'cliente_id' => ['required', 'integer'],
            'descripcion' => ['required', 'string', 'max:300'],
            'fin' => ['required', 'string', 'max:300'],
            'tiempo' => ['required', 'string', 'max:60'],
            'moneda_id' => ['required', Rule::exists('monedas', 'id')->where('empresa_id', $request->user()->empresa_id)],
            'monto' => ['required', 'gt:0', ...self::MONTO],
            'fecha' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:'.CuentasEmpresa::hoy()],
            'cuenta_empresa_id' => ['required', 'integer'],
            'monto_cuenta' => ['nullable', 'gt:0', ...self::MONTO],
            'operacion' => ['required', 'string', 'max:40'],
            'otro' => ['nullable', 'boolean'],
            'cuotas' => ['required', 'array', 'list', 'max:'.Prestamos::MAX_CUOTAS],
            'cuotas.*.vencimiento' => ['required', 'date_format:Y-m-d', 'before:2100-01-01'],
            'cuotas.*.monto' => ['required', 'min:0', ...self::MONTO],
            'cuotas.*.interes' => ['required', 'min:0', ...self::MONTO],
        ], ['cliente_id.*' => 'Elige quién presta.', 'descripcion.required' => 'Escribe la descripción.', 'descripcion.*' => 'La descripción va hasta 300 letras.', 'fin.required' => 'Escribe para qué es.', 'fin.*' => 'Va hasta 300 letras.', 'tiempo.required' => 'Escribe el tiempo (ejemplo: 1 año).', 'tiempo.*' => 'El tiempo va hasta 60 letras.',
            'moneda_id.*' => 'Elige la moneda.', 'monto.*' => 'Escribe el monto, con hasta 2 decimales.', 'fecha.before_or_equal' => 'La fecha no puede ser futura.', 'fecha.*' => 'Escribe cuándo entró el dinero.', 'cuotas.required' => 'Agrega al menos una cuota.', 'cuotas.max' => 'Van hasta '.Prestamos::MAX_CUOTAS.' cuotas.',
            'cuotas.*.vencimiento.*' => 'La cuota :position necesita su fecha de vencimiento.', 'cuotas.*.monto.*' => 'Revisa el monto de la cuota :position.', 'cuotas.*.interes.*' => 'Revisa el interés de la cuota :position (si no tiene, pon 0).', 'cuotas.*' => 'Revisa las cuotas.'] + self::CUENTA);
        $p = Prestamos::guardar($request->user(), $id, $d + ['monto_cuenta' => null], $request->boolean('otro'));
        $c = CuentaEmpresa::with('moneda')->find($d['cuenta_empresa_id']);

        return response()->json(['message' => $id === null ? 'Préstamo guardado.' : 'Cambios guardados.', 'id' => $p->id, 'aviso' => $d['fecha'] < $c->saldo_fecha->toDateString() ? $this->anterior($c) : null], $id === null ? 201 : 200);
    }

    private function anterior(CuentaEmpresa $c): string
    {
        return "El saldo inicial de {$c->corta} es del {$c->saldo_fecha->format('d/m/Y')}: esto es anterior y ya está incluido, por eso el saldo no cambia.";
    }

    private function motivo(Request $request): string
    {
        $this->puedeRegistrar($request);
        $request->merge(['motivo' => $this->texto($request->input('motivo'))]);

        return $request->validate(['motivo' => ['required', 'string', 'max:300']], ['motivo.required' => 'Escribe por qué lo anulas.', 'motivo.*' => 'El motivo va hasta 300 letras.'])['motivo'];
    }

    private function filtros(Request $request): array
    {
        $this->puedeVer($request);
        $f = $request->validate(['desde' => ['nullable', 'required_with:hasta', 'date_format:Y-m-d'], 'hasta' => ['nullable', 'required_with:desde', 'date_format:Y-m-d', 'after_or_equal:desde'], 'estado' => ['nullable', Rule::in(array_keys(Prestamos::ESTADOS))],
            'buscar' => ['nullable', 'string', 'max:100'], 'pagina' => ['nullable', 'integer', 'min:1', 'max:1000000']], ['desde.*' => 'Elige las dos fechas.', 'hasta.*' => 'Elige las dos fechas.', '*' => 'Ese filtro no es válido.']);

        return ['buscar' => trim((string) ($f['buscar'] ?? '')) ?: null] + $f + ['desde' => null, 'hasta' => null, 'estado' => null];
    }

    /** @return array{0: Empresa, 1: array} */
    private function cuotasCompleto(Request $request, int $max, string $para, string $consejo): array
    {
        $f = $this->filtrosCuotas($request);
        $empresa = $request->user()->empresa_id;
        if (($n = DeudaPrestamistas::cuantas($empresa, $f)) > $max) {
            throw ValidationException::withMessages(['filtro' => ["Son $n cuotas, demasiadas para $para (máximo $max). $consejo"]]);
        }

        return [Empresa::findOrFail($empresa), DeudaPrestamistas::completo($empresa, $f)];
    }

    private function filtrosCuotas(Request $request): array
    {
        $this->puedeVer($request);
        $f = $request->validate(['vista' => ['nullable', Rule::in(['pendientes', 'pagadas'])], 'filtro' => ['nullable', Rule::in(array_keys(DeudaPrestamistas::FILTROS))], 'buscar' => ['nullable', 'string', 'max:100'], 'pagina' => ['nullable', 'integer', 'min:1', 'max:1000000']], ['*' => 'Ese filtro no es válido.']);
        $vista = $f['vista'] ?? 'pendientes';

        return ['vista' => $vista, 'filtro' => $vista === 'pagadas' ? null : $f['filtro'] ?? null, 'buscar' => trim((string) ($f['buscar'] ?? '')) ?: null, 'pagina' => $f['pagina'] ?? 1];
    }

    private function texto(mixed $v): mixed
    {
        return is_string($v) ? (mb_strtoupper(trim(preg_replace('/\s+/u', ' ', $v))) ?: null) : $v;
    }

    private function puedeVer(Request $request): void
    {
        abort_unless(AccesoIngresos::ve($request->user()), 403, 'Los préstamos los ven el gerente, el administrador corporativo y Tesorería.');
    }

    private function puedeRegistrar(Request $request): void
    {
        abort_unless(AccesoIngresos::realiza($request->user()), 403, 'No te toca registrar préstamos. El gerente configura quién lo realiza.');
    }
}
