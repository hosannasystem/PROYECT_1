<?php

namespace App\Http\Controllers;

use App\Models\Cliente;
use App\Models\Empresa;
use App\Models\Ingreso;
use App\Models\Moneda;
use App\Services\AccesoIngresos;
use App\Services\CobrosIngreso;
use App\Services\Ingresos;
use App\Services\IngresosDocumento;
use App\Services\PagosProveedores;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** «Ingresos»: los ven el gerente, el administrador corporativo y Tesorería; los registra quien diga la configuración. */
class IngresosController extends Controller
{
    public function index(Request $request)
    {
        $f = $this->filtros($request);
        $u = $request->user();

        return response()->json(Ingresos::lista($u->empresa_id, $f, (int) ($f['pagina'] ?? 1)) + ['hoy' => PagosProveedores::hoy(), 'realiza' => AccesoIngresos::realiza($u), 'ingresos_por' => AccesoIngresos::quien($u->empresa_id), 'tipos' => Ingreso::TIPOS, 'estados' => Ingresos::ESTADOS, 'filtros' => Ingresos::FILTROS,
            'monedas' => Moneda::where('empresa_id', $u->empresa_id)->where('activo', true)->orderBy('id')->get(['id', 'codigo', 'simbolo'])]);
    }

    /** Para elegir en el formulario: solo clientes, sin los prestamistas. */
    public function clientes(Request $request)
    {
        $this->puedeVer($request);

        return response()->json(['data' => Cliente::where('empresa_id', $request->user()->empresa_id)->where('tipo', 'CLIENTE')->where('activo', true)->orderBy('razon_social')->get(['id', 'tipo', 'documento', 'razon_social'])]);
    }

    public function excel(Request $request, IngresosDocumento $documento)
    {
        $f = $this->filtros($request);

        return $documento->excel(Empresa::findOrFail($request->user()->empresa_id), Ingresos::completo($request->user()->empresa_id, $f));
    }

    public function store(Request $request)
    {
        return $this->guardar($request, null);
    }

    public function update(Request $request, int $ingreso)
    {
        return $this->guardar($request, $ingreso);
    }

    public function anular(Request $request, int $ingreso)
    {
        Ingresos::anular($request->user(), $ingreso, $this->motivo($request));

        return response()->json(['message' => 'Ingreso anulado.']);
    }

    public function pagos(Request $request, int $ingreso)
    {
        $this->puedeVer($request);

        return response()->json(CobrosIngreso::detalle($request->user()->empresa_id, $ingreso));
    }

    /** Lo que pagó el cliente: entra a una cuenta de la empresa. */
    public function pagar(Request $request, int $ingreso)
    {
        $this->puedeRegistrar($request);
        $request->merge(['operacion' => $this->texto($request->input('operacion'))]);
        $monto = ['numeric', 'gt:0', 'max:999999999999', 'decimal:0,2'];
        $d = $request->validate(['parte' => ['required', Rule::in(array_keys(CobrosIngreso::PARTES))], 'monto' => ['required', ...$monto], 'fecha' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01'], 'cuenta_empresa_id' => ['required', 'integer'], 'monto_cuenta' => ['nullable', ...$monto],
            'operacion' => ['required', 'string', 'max:40'], 'otro' => ['nullable', 'boolean']],
            ['parte.*' => 'Elige qué pagó.', 'monto.*' => 'Escribe cuánto pagó, con hasta 2 decimales.', 'fecha.*' => 'Escribe la fecha del pago.', 'cuenta_empresa_id.*' => 'Elige a qué cuenta entró.', 'monto_cuenta.*' => 'Escribe cuánto entró, con hasta 2 decimales.', 'operacion.required' => 'Escribe el número de operación.', 'operacion.*' => 'El número va hasta 40 letras.', 'otro.*' => 'Vuelve a intentarlo.']);
        $c = CobrosIngreso::registrar($request->user(), $ingreso, $d + ['monto_cuenta' => null], $request->boolean('otro'));
        $i = Ingresos::una($request->user()->empresa_id, $ingreso);

        return response()->json(['message' => $i['estado'] === 'pagado' ? 'Pago registrado. El ingreso quedó PAGADO.' : "Pago registrado. Falta cobrar {$i['moneda']} ".number_format($i['falta'], 2).'.',
            'aviso' => $d['fecha'] < $c->saldo_fecha->toDateString() ? "El saldo inicial de {$c->corta} es del {$c->saldo_fecha->format('d/m/Y')}: este pago es anterior y ya está incluido, por eso el saldo no cambia." : null], 201);
    }

    public function anularPago(Request $request, int $ingreso, int $pago)
    {
        CobrosIngreso::anular($request->user(), $ingreso, $pago, $this->motivo($request));

        return response()->json(['message' => 'Pago anulado. El saldo de la cuenta volvió a como estaba.']);
    }

    private function motivo(Request $request): string
    {
        $this->puedeRegistrar($request);
        $request->merge(['motivo' => $this->texto($request->input('motivo'))]);

        return $request->validate(['motivo' => ['required', 'string', 'max:300']], ['motivo.required' => 'Escribe por qué lo anulas.', 'motivo.*' => 'El motivo va hasta 300 letras.'])['motivo'];
    }

    private function guardar(Request $request, ?int $id)
    {
        $this->puedeRegistrar($request);
        $empresa = $request->user()->empresa_id;
        $junto = fn ($v) => is_string($v) ? (mb_strtoupper(preg_replace('/\s+/u', '', $v)) ?: null) : $v;
        $numero = $junto($request->input('numero'));
        $request->merge(['descripcion' => $this->texto($request->input('descripcion')), 'serie' => $junto($request->input('serie')), 'numero' => is_string($numero) && ltrim($numero, '0') !== '' ? ltrim($numero, '0') : $numero,
            // Detracción 0 = no lleva.
            'detraccion' => is_numeric($request->input('detraccion')) && (float) $request->input('detraccion') === 0.0 ? null : $request->input('detraccion')]);
        $monto = ['numeric', 'gt:0', 'max:999999999999', 'decimal:0,2'];
        $d = $request->validate([
            'tipo' => ['required', Rule::in(array_keys(Ingreso::TIPOS))],
            'cliente_id' => ['required', 'integer'],
            'descripcion' => ['required', 'string', 'max:300'],
            'serie' => ['nullable', 'required_with:numero', 'string', 'regex:/^[A-Z0-9]{1,10}$/'],
            'numero' => ['nullable', 'required_with:serie', 'string', 'regex:/^\d{1,15}$/'],
            'fecha_emision' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:'.PagosProveedores::hoy()],
            'fecha_vencimiento' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:fecha_emision', 'before:2100-01-01'],
            'moneda_id' => ['required', Rule::exists('monedas', 'id')->where('empresa_id', $empresa)],
            'total' => ['required', ...$monto],
            'detraccion' => ['nullable', ...$monto, 'lt:total'],
        ], ['tipo.*' => 'Elige el tipo de ingreso.', 'cliente_id.*' => 'Elige el cliente.', 'descripcion.required' => 'Escribe la descripción.', 'descripcion.*' => 'La descripción va hasta 300 letras.', 'serie.required_with' => 'Falta la serie.', 'serie.*' => 'La serie lleva letras y números, hasta 10.', 'numero.required_with' => 'Falta el número.', 'numero.*' => 'El número lleva solo dígitos.',
            'fecha_emision.before_or_equal' => 'La emisión no puede ser futura.', 'fecha_emision.*' => 'Escribe la fecha de emisión.', 'fecha_vencimiento.after_or_equal' => 'No puede ser antes de la emisión.', 'fecha_vencimiento.*' => 'Esa fecha no es válida.', 'moneda_id.*' => 'Elige la moneda.', 'total.*' => 'Escribe el total, con hasta 2 decimales.', 'detraccion.lt' => 'Debe ser menor que el total.', 'detraccion.*' => 'La detracción lleva hasta 2 decimales.']);
        $i = Ingresos::guardar($request->user(), $id, $d + ['serie' => null, 'numero' => null, 'fecha_vencimiento' => null, 'detraccion' => null]);

        return response()->json(['message' => $id === null ? 'Ingreso guardado.' : 'Cambios guardados.', 'id' => $i->id], $id === null ? 201 : 200);
    }

    private function filtros(Request $request): array
    {
        $this->puedeVer($request);
        $f = $request->validate(['desde' => ['nullable', 'required_with:hasta', 'date_format:Y-m-d'], 'hasta' => ['nullable', 'required_with:desde', 'date_format:Y-m-d', 'after_or_equal:desde'], 'tipo' => ['nullable', Rule::in(array_keys(Ingreso::TIPOS))], 'estado' => ['nullable', Rule::in(array_keys(Ingresos::FILTROS))],
            'buscar' => ['nullable', 'string', 'max:100'], 'pagina' => ['nullable', 'integer', 'min:1', 'max:1000000']], ['desde.*' => 'Elige las dos fechas.', 'hasta.*' => 'Elige las dos fechas.', '*' => 'Ese filtro no es válido.']);

        return ['buscar' => trim((string) ($f['buscar'] ?? '')) ?: null] + $f + ['desde' => null, 'hasta' => null, 'tipo' => null, 'estado' => null];
    }

    private function texto(mixed $v): mixed
    {
        return is_string($v) ? (mb_strtoupper(trim(preg_replace('/\s+/u', ' ', $v))) ?: null) : $v;
    }

    private function puedeVer(Request $request): void
    {
        abort_unless(AccesoIngresos::ve($request->user()), 403, 'Los ingresos los ven el gerente, el administrador corporativo y Tesorería.');
    }

    private function puedeRegistrar(Request $request): void
    {
        abort_unless(AccesoIngresos::realiza($request->user()), 403, 'No te toca registrar ingresos. El gerente configura quién lo realiza.');
    }
}
