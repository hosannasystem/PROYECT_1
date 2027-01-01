<?php

namespace App\Http\Controllers;

use App\Models\Cliente;
use App\Models\CuentaBancariaProveedor;
use App\Services\AccesoIngresos;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** «Clientes y prestamistas»: los ven el gerente, el administrador corporativo y Tesorería; los registra quien diga la configuración. */
class ClientesController extends Controller
{
    public function index(Request $request)
    {
        $u = $request->user();
        abort_unless(AccesoIngresos::ve($u), 403, 'Los clientes y prestamistas los ven el gerente, el administrador corporativo y Tesorería.');

        return response()->json(['data' => Cliente::where('empresa_id', $u->empresa_id)->orderByDesc('activo')->orderBy('razon_social')->orderBy('id')->get(['id', 'tipo', 'documento', 'razon_social', 'direccion', 'contacto', 'telefono', 'correo', 'activo', 'actualizado_nombre', ...Cliente::CUENTA]),
            'tipos' => Cliente::TIPOS, 'tipos_cuenta' => Cliente::TIPOS_CUENTA, 'bancos' => CuentaBancariaProveedor::BANCOS_SUGERIDOS, 'realiza' => AccesoIngresos::realiza($u), 'ingresos_por' => AccesoIngresos::quien($u->empresa_id)]);
    }

    public function store(Request $request)
    {
        return $this->guardar($request, new Cliente);
    }

    public function update(Request $request, int $cliente)
    {
        return $this->guardar($request, Cliente::where('empresa_id', $request->user()->empresa_id)->find($cliente) ?? abort(404, 'Ese registro no existe.'));
    }

    /** Quién registra los ingresos: lo configura el gerente. */
    public function configurar(Request $request)
    {
        $d = $request->validate(['ingresos_por' => ['required', Rule::in(array_keys(AccesoIngresos::OPCIONES))]], ['*' => 'Elige una de las opciones.']);
        DB::table('empresas')->where('id', $request->user()->empresa_id)->update($d + ['updated_at' => now()]);

        return response()->json(['message' => 'Configuración guardada.']);
    }

    private function guardar(Request $request, Cliente $c)
    {
        $u = $request->user();
        abort_unless(AccesoIngresos::realiza($u), 403, 'No te toca registrar clientes ni prestamistas. El gerente configura quién lo realiza.');
        $texto = fn (string $k) => is_string($v = $request->input($k)) ? (mb_strtoupper(trim(preg_replace('/\s+/u', ' ', $v))) ?: null) : $v;
        $junto = fn (string $k) => is_string($v = $request->input($k)) ? (preg_replace('/\s+/u', '', $v) ?: null) : $v;
        $request->merge(['razon_social' => $texto('razon_social'), 'direccion' => $texto('direccion'), 'contacto' => $texto('contacto'), 'documento' => $junto('documento'), 'telefono' => $junto('telefono'), 'cuenta_banco' => $texto('cuenta_banco'), 'cuenta_numero' => $junto('cuenta_numero'), 'cuenta_cci' => $junto('cuenta_cci'),
            'correo' => is_string($request->input('correo')) ? (mb_strtolower(trim($request->input('correo'))) ?: null) : $request->input('correo')]);
        // Sin banco, número ni CCI no hay cuenta. A un cliente no se le transfiere.
        if ($request->input('tipo') === 'CLIENTE' || ! $request->anyFilled(['cuenta_banco', 'cuenta_numero', 'cuenta_cci'])) {
            $request->merge(array_fill_keys(Cliente::CUENTA, null));
        }
        $d = $request->validate([
            'tipo' => ['required', Rule::in(Cliente::TIPOS)],
            'documento' => ['required', 'string', 'regex:/^(\d{8}|(10|15|17|20)\d{9})$/', Rule::unique('clientes', 'documento')->where('empresa_id', $u->empresa_id)->ignore($c->id)],
            'razon_social' => ['required', 'string', 'max:200'],
            'direccion' => ['nullable', 'string', 'max:200'],
            'contacto' => ['nullable', 'string', 'max:150'],
            'telefono' => ['nullable', 'string', 'regex:/^\d{6,15}$/'],
            'correo' => ['nullable', 'string', 'email', 'max:150'],
            'activo' => ['required', 'boolean'],
            'cuenta_banco' => ['nullable', 'required_with:cuenta_numero,cuenta_cci', 'string', 'max:100'],
            'cuenta_tipo' => ['nullable', 'required_with:cuenta_banco', Rule::in(Cliente::TIPOS_CUENTA)],
            'cuenta_numero' => ['nullable', Rule::requiredIf($request->filled('cuenta_banco') && ! $request->filled('cuenta_cci')), 'string', 'max:30', 'regex:/^[0-9][0-9-]*$/'],
            'cuenta_cci' => ['nullable', 'string', 'regex:/^\d{20}$/'],
        ], ['tipo.*' => 'Elige si es cliente, prestamista – caja u otros prestamistas.', 'documento.required' => 'Escribe el RUC o el DNI.', 'documento.unique' => 'Ya hay un registro con ese RUC o DNI.', 'documento.*' => 'Escribe un DNI (8) o un RUC (11) válido.',
            'razon_social.required' => 'Escribe la razón social o el nombre.', 'razon_social.*' => 'La razón social va hasta 200 letras.', 'direccion.*' => 'La dirección va hasta 200 letras.', 'contacto.*' => 'El contacto va hasta 150 letras.', 'telefono.*' => 'El teléfono lleva solo números, de 6 a 15.', 'correo.*' => 'Ese correo no es válido.', 'activo.*' => 'Elige el estado.',
            'cuenta_banco.required_with' => 'Escribe el banco de la cuenta.', 'cuenta_banco.*' => 'El banco va hasta 100 letras.', 'cuenta_tipo.*' => 'Elige el tipo de cuenta.', 'cuenta_numero.required' => 'Escribe el número de cuenta o el CCI.', 'cuenta_numero.*' => 'El número de cuenta lleva solo números y guiones, hasta 30.', 'cuenta_cci.*' => 'El CCI tiene 20 números.']);
        $c->forceFill($d + array_fill_keys(Cliente::CUENTA, null) + ['direccion' => null, 'contacto' => null, 'telefono' => null, 'correo' => null, 'empresa_id' => $u->empresa_id, 'actualizado_nombre' => AccesoIngresos::nombre($u)])->save();

        return response()->json(['message' => $c->wasRecentlyCreated ? 'Registrado.' : 'Cambios guardados.', 'id' => $c->id], $c->wasRecentlyCreated ? 201 : 200);
    }
}
