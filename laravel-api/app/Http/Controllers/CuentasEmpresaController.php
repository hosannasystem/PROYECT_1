<?php

namespace App\Http\Controllers;

use App\Models\CuentaBancariaProveedor;
use App\Models\CuentaEmpresa;
use App\Models\Moneda;
use App\Models\MovimientoCuenta;
use App\Models\User;
use App\Services\AprobacionPrecios;
use App\Services\CuentasEmpresa;
use App\Services\MovimientosCuentaExcel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** «Cuentas de la empresa»: el gerente y el administrador corporativo las crean; Tesorería registra sus movimientos. */
class CuentasEmpresaController extends Controller
{
    private const DIGITADOS = ['fecha_valor' => ['nullable', 'date_format:Y-m-d'], 'origen' => ['nullable', 'string', 'max:60'], 'referencia' => ['nullable', 'string', 'max:60']];

    private const MENSAJES = ['fecha_valor.*' => 'Esa fecha no es válida.', 'origen.*' => 'El origen va hasta 60 letras.', 'referencia.*' => 'La referencia va hasta 60 letras.'];

    public function index(Request $request)
    {
        $this->puedeVer($request);
        $empresa = $request->user()->empresa_id;
        $cuentas = CuentasEmpresa::lista($empresa);

        return response()->json(['data' => $cuentas, 'edita' => CuentasEmpresa::edita($request->user()), 'administra' => CuentasEmpresa::administra($request->user()), 'hoy' => CuentasEmpresa::hoy(),
            'totales' => $cuentas->groupBy('moneda')->sortKeys()->map(fn ($f, $m) => ['moneda' => $m, 'saldo' => round($f->sum('saldo'), 2), 'cuentas' => $f->count()])->values(),
            'monedas' => Moneda::where('empresa_id', $empresa)->where('activo', true)->orderBy('id')->get(['id', 'codigo', 'simbolo']), 'tipos' => CuentaEmpresa::TIPOS, 'bancos' => CuentaBancariaProveedor::BANCOS_SUGERIDOS]);
    }

    public function movimientos(Request $request, int $cuenta)
    {
        return response()->json($this->detalle($request, $cuenta));
    }

    /** Los movimientos con el modelo del usuario; con «modelo», vacío para llenarlo. */
    public function excel(Request $request, int $cuenta)
    {
        return MovimientosCuentaExcel::descargar($this->detalle($request, $cuenta), $request->boolean('modelo'));
    }

    /** Sube el modelo lleno: sin «guardar» solo lo revisa. */
    public function importar(Request $request, int $cuenta)
    {
        $c = $this->cuenta($request, $cuenta);
        abort_unless($c->activo, 409, 'Esa cuenta está inactiva.');
        $request->validate(['archivo' => ['required', 'file', 'max:5120', 'mimes:xlsx,xls'], 'guardar' => ['nullable', 'boolean'], 'incluir' => ['nullable', 'array', 'max:'.MovimientosCuentaExcel::MAX], 'incluir.*' => ['integer']],
            ['archivo.required' => 'Elige el archivo de Excel.', 'archivo.max' => 'El archivo pesa demasiado (máximo 5 MB).', 'archivo.*' => 'El archivo debe ser de Excel (.xlsx o .xls).', '*' => 'Vuelve a elegir el archivo.']);
        $ruta = $request->file('archivo')->getRealPath();
        if (! $request->boolean('guardar')) {
            return response()->json(MovimientosCuentaExcel::revisar($c, $ruta));
        }
        $r = MovimientosCuentaExcel::guardar($request->user(), $c, $ruta, array_map('intval', $request->input('incluir', [])));

        return response()->json($r + ['message' => ($r['registrados'] === 1 ? '1 movimiento registrado' : "{$r['registrados']} movimientos registrados").($r['completados'] ? ' y '.($r['completados'] === 1 ? '1 completado.' : "{$r['completados']} completados.") : '.'), 'aviso' => CuentasEmpresa::aviso($c)]);
    }

    /** Origen, referencia y fecha de valor, también de los pagos a proveedores. */
    public function completar(Request $request, string $clase, int $movimiento)
    {
        $d = $request->validate(self::DIGITADOS, self::MENSAJES);
        CuentasEmpresa::completar($request->user()->empresa_id, $clase, $movimiento, $this->digitados($d));

        return response()->json(['message' => 'Movimiento guardado.']);
    }

    public function store(Request $request)
    {
        return $this->guardar($request, new CuentaEmpresa);
    }

    public function update(Request $request, int $cuenta)
    {
        return $this->guardar($request, $this->cuenta($request, $cuenta));
    }

    /** Ingreso, egreso o transferencia a otra cuenta de la empresa. */
    public function mover(Request $request, int $cuenta)
    {
        $c = $this->cuenta($request, $cuenta);
        $d = $request->validate([
            'tipo' => ['required', Rule::in(MovimientoCuenta::TIPOS)],
            'fecha' => ['required', 'date_format:Y-m-d'],
            'monto' => ['required', 'numeric', 'gt:0', 'max:999999999999', 'decimal:0,2'],
            'concepto' => ['required', 'string', 'max:200'],
            'operacion' => ['nullable', 'string', 'max:40'],
            'destino_id' => ['required_if:tipo,transferencia', 'nullable', 'integer'],
            'monto_destino' => ['nullable', 'numeric', 'gt:0', 'max:999999999999', 'decimal:0,2'],
        ] + self::DIGITADOS, self::MENSAJES + ['tipo.*' => 'Elige qué registras.', 'fecha.required' => 'Escribe la fecha.', 'fecha.*' => 'Esa fecha no es válida.', 'monto.required' => 'Escribe el monto.', 'monto.*' => 'El monto debe ser mayor que 0, con hasta 2 decimales.',
            'concepto.required' => 'Escribe de qué es.', 'concepto.*' => 'Va hasta 200 letras.', 'operacion.*' => 'El número va hasta 40.', 'destino_id.*' => 'Elige a qué cuenta entra.', 'monto_destino.*' => 'El monto que entra debe ser mayor que 0, con hasta 2 decimales.']);
        abort_unless($c->activo, 409, 'Esa cuenta está inactiva.');
        $destino = null;
        if ($d['tipo'] === 'transferencia') {
            $destino = CuentaEmpresa::where('empresa_id', $c->empresa_id)->where('activo', true)->whereKeyNot($c->id)->find($d['destino_id']) ?? $this->error('destino_id', 'Elige otra cuenta activa de la empresa.');
            if ($destino->moneda_id !== $c->moneda_id && empty($d['monto_destino'])) {
                $this->error('monto_destino', 'Escribe cuánto entró, porque la otra cuenta es en otra moneda.');
            }
        }
        if ($d['fecha'] > CuentasEmpresa::hoy()) {
            $this->error('fecha', 'La fecha no puede ser futura.');
        }
        foreach (array_filter([$c, $destino]) as $x) {
            if ($d['fecha'] < $x->saldo_fecha->toDateString()) {
                $this->error('fecha', "El saldo inicial de {$x->corta} es del {$x->saldo_fecha->format('d/m/Y')}: lo anterior ya está incluido.");
            }
        }
        CuentasEmpresa::mover($request->user(), $c, ['tipo' => $d['tipo'], 'fecha' => $d['fecha'], 'monto' => $d['monto'], 'concepto' => $this->texto($d['concepto'], 'concepto', 'Escribe de qué es.'),
            'operacion' => ($o = mb_strtoupper(trim((string) ($d['operacion'] ?? '')))) === '' ? null : $o, 'destino_id' => $destino?->id,
            'monto_destino' => $destino ? ($destino->moneda_id === $c->moneda_id ? $d['monto'] : $d['monto_destino']) : null] + $this->digitados($d, $d['fecha']));

        return response()->json(['message' => ['ingreso' => 'Ingreso registrado.', 'egreso' => 'Egreso registrado.', 'transferencia' => 'Transferencia registrada.'][$d['tipo']], 'aviso' => $d['tipo'] === 'ingreso' ? null : CuentasEmpresa::aviso($c)], 201);
    }

    public function anular(Request $request, int $movimiento)
    {
        $d = $request->validate(['motivo' => ['required', 'string', 'max:300']], ['motivo.required' => 'Escribe por qué lo anulas.', 'motivo.*' => 'El motivo va hasta 300 letras.']);
        CuentasEmpresa::anular($request->user(), $movimiento, $this->texto($d['motivo'], 'motivo', 'Escribe por qué lo anulas.'));

        return response()->json(['message' => 'Movimiento anulado.']);
    }

    private function guardar(Request $request, CuentaEmpresa $c)
    {
        abort_unless(CuentasEmpresa::administra($request->user()), 403, 'Las cuentas las crean y corrigen el gerente y el administrador corporativo.');
        $empresa = $request->user()->empresa_id;
        $d = $request->validate([
            'banco' => ['required', 'string', 'max:100'],
            'tipo' => ['required', Rule::in(CuentaEmpresa::TIPOS)],
            'numero' => ['required', 'string', 'max:30', 'regex:/^\s*[A-Za-z0-9][A-Za-z0-9\- ]*$/'],
            'cci' => ['nullable', 'regex:/^\d{20}$/'],
            'codigo' => ['required', 'string', 'max:15', 'regex:/^\s*[A-Za-z0-9][A-Za-z0-9\- ]*$/'],
            'cuenta_contable' => ['required', 'string', 'max:20', 'regex:/^\s*[0-9][0-9.]*\s*$/'],
            'moneda_id' => ['required', Rule::exists('monedas', 'id')->where('empresa_id', $empresa)],
            'saldo_inicial' => ['required', 'numeric', 'between:-999999999999,999999999999', 'decimal:0,2'],
            'saldo_fecha' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.CuentasEmpresa::hoy()],
            'activo' => ['required', 'boolean'],
        ], ['banco.*' => 'Escribe el banco.', 'tipo.*' => 'Elige el tipo de cuenta.', 'numero.required' => 'Escribe el número de cuenta.', 'numero.*' => 'El número lleva hasta 30 letras, números o guiones.', 'cci.*' => 'El CCI tiene 20 dígitos.', 'moneda_id.*' => 'Elige la moneda.',
            'codigo.required' => 'Escribe el código de la cuenta (ej.: BCP1).', 'codigo.*' => 'El código lleva hasta 15 letras, números o guiones.', 'cuenta_contable.required' => 'Escribe la cuenta contable (ej.: 1012).', 'cuenta_contable.*' => 'La cuenta contable lleva solo números y puntos, hasta 20.',
            'saldo_inicial.*' => 'Escribe el saldo inicial, con hasta 2 decimales.', 'saldo_fecha.before_or_equal' => 'La fecha del saldo no puede ser futura.', 'saldo_fecha.*' => 'Escribe la fecha del saldo.']);
        $d['banco'] = $this->texto($d['banco'], 'banco', 'Escribe el banco.');
        $d['numero'] = mb_strtoupper(preg_replace('/\s+/u', '', $d['numero']));
        $d['codigo'] = mb_strtoupper(preg_replace('/\s+/u', '', $d['codigo']));
        $d['cuenta_contable'] = trim($d['cuenta_contable']);
        $u = $request->user();
        $quien = $u instanceof User ? $u->name : AprobacionPrecios::administradoresCorporativos($empresa)->where('cuenta_empleado_id', $u->id)->firstOrFail()->nombre_completo;

        DB::transaction(function () use ($c, $d, $empresa, $quien) {
            DB::table('empresas')->where('id', $empresa)->lockForUpdate()->first();
            if (CuentaEmpresa::where('empresa_id', $empresa)->where('banco', $d['banco'])->where('numero', $d['numero'])->when($c->exists, fn ($q) => $q->whereKeyNot($c->id))->exists()) {
                $this->error('numero', 'Esa cuenta ya está registrada.');
            }
            if (CuentaEmpresa::where('empresa_id', $empresa)->where('codigo', $d['codigo'])->when($c->exists, fn ($q) => $q->whereKeyNot($c->id))->exists()) {
                $this->error('codigo', 'Ese código ya lo tiene otra cuenta.');
            }
            if ($c->exists && (int) $d['moneda_id'] !== $c->moneda_id && (DB::table('pagos_proveedor')->where('cuenta_empresa_id', $c->id)->exists() || DB::table('movimientos_cuenta')->where('cuenta_empresa_id', $c->id)->orWhere('destino_id', $c->id)->exists())) {
                $this->error('moneda_id', 'Ya tiene movimientos: su moneda no se cambia.');
            }
            $c->forceFill($d + ['cci' => null, 'empresa_id' => $empresa, 'actualizado_nombre' => $quien])->save();
        });

        return response()->json(['message' => 'Cuenta guardada.', 'id' => $c->id], $c->wasRecentlyCreated ? 201 : 200);
    }

    private function detalle(Request $request, int $cuenta): array
    {
        $this->puedeVer($request);
        $f = $request->validate(['desde' => ['nullable', 'date_format:Y-m-d'], 'hasta' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:desde'], 'modelo' => ['nullable', 'boolean']]);

        return CuentasEmpresa::detalle($this->cuenta($request, $cuenta), $f['desde'] ?? CuentasEmpresa::desdePorDefecto(), $f['hasta'] ?? CuentasEmpresa::hoy());
    }

    /** @return array{fecha_valor: ?string, origen: ?string, referencia: ?string} */
    private function digitados(array $d, ?string $fecha = null): array
    {
        $texto = fn (string $k) => ($t = mb_strtoupper(trim(preg_replace('/\s+/u', ' ', (string) ($d[$k] ?? ''))))) === '' ? null : $t;

        return ['fecha_valor' => ($d['fecha_valor'] ?? null) === $fecha ? null : $d['fecha_valor'] ?? null, 'origen' => $texto('origen'), 'referencia' => $texto('referencia')];
    }

    private function cuenta(Request $request, int $id): CuentaEmpresa
    {
        return CuentaEmpresa::where('empresa_id', $request->user()->empresa_id)->with('moneda:id,codigo,simbolo')->find($id) ?? abort(404, 'Esa cuenta no existe.');
    }

    private function puedeVer(Request $request): void
    {
        abort_unless(CuentasEmpresa::ve($request->user()), 403, 'Las cuentas de la empresa las ven Tesorería, el gerente y el administrador corporativo.');
    }

    private function texto(string $t, string $campo, string $vacio): string
    {
        $t = mb_strtoupper(trim(preg_replace('/\s+/u', ' ', $t)));

        return $t !== '' ? $t : $this->error($campo, $vacio);
    }

    private function error(string $campo, string $texto): never
    {
        throw ValidationException::withMessages([$campo => [$texto]]);
    }
}
