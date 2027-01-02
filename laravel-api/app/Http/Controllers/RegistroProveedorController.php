<?php

namespace App\Http\Controllers;

use App\Models\CuentaBancariaProveedor;
use App\Models\EnlaceProveedor;
use App\Models\Moneda;
use App\Models\Proveedor;
use App\Services\ReglasProveedor;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Página pública del link del proveedor (sin usuario): con el token del
 * link, el proveedor ve a qué empresa se registra, llena sus datos
 * generales, sus cuentas bancarias y crea su clave. Queda «pendiente» hasta
 * que Logística lo apruebe; después entra con su RUC y su clave.
 * Si el link no existe, está desactivado o su empresa está desactivada: 404.
 */
class RegistroProveedorController extends Controller
{
    public function __construct(private ReglasProveedor $reglas) {}

    /** Lo que la página necesita para mostrar el formulario. */
    public function ver(string $token)
    {
        $enlace = $this->enlace($token);
        $empresa = $enlace->empresa;

        return response()->json(['data' => [
            'empresa' => [
                'razon_social' => $empresa->razon_social,
                'logo_url' => $empresa->logo_url,
            ],
            'monedas' => Moneda::where('empresa_id', $empresa->id)->where('activo', true)
                ->orderByRaw("CASE codigo WHEN 'PEN' THEN 0 WHEN 'USD' THEN 1 ELSE 2 END")->orderBy('codigo')
                ->get(['id', 'codigo', 'nombre', 'simbolo']),
            'nomenclaturas' => CuentaBancariaProveedor::NOMENCLATURAS,
            'bancos' => CuentaBancariaProveedor::BANCOS_SUGERIDOS,
            'largo_cci' => CuentaBancariaProveedor::LARGO_CCI,
            'max_cuentas' => ReglasProveedor::MAX_CUENTAS,
        ]]);
    }

    /** Registra al proveedor (todo o nada): datos, cuentas y clave. */
    public function registrar(Request $request, string $token)
    {
        $enlace = $this->enlace($token);
        $empresaId = $enlace->empresa_id;

        $datos = ReglasProveedor::normalizarDatos($request->only(Proveedor::CAMPOS_DATOS));
        $cuentas = ReglasProveedor::normalizarCuentas(is_array($request->input('cuentas')) ? $request->input('cuentas') : []);

        // Los errores de los datos y de las cuentas se muestran juntos.
        $errores = [];
        try {
            $this->reglas->validarDatos(
                $datos + $request->only(['password', 'password_confirmation']),
                $empresaId,
                extra: ['password' => ['required', 'string', 'min:8', 'max:100', 'confirmed']],
                mensajesExtra: ['password.confirmed' => 'Las dos claves no son iguales.'],
            );
        } catch (ValidationException $e) {
            $errores = $e->errors();
        }
        try {
            $this->reglas->validarCuentas($request->has('cuentas') ? $cuentas : [], $empresaId, obligatorias: true);
        } catch (ValidationException $e) {
            $errores += $e->errors();
        }
        if ($errores) {
            throw ValidationException::withMessages($errores);
        }

        try {
            $proveedor = DB::transaction(function () use ($datos, $cuentas, $enlace, $request) {
                $proveedor = new Proveedor($datos);
                $proveedor->empresa_id = $enlace->empresa_id;
                $proveedor->enlace_proveedor_id = $enlace->id;
                $proveedor->estado = Proveedor::ESTADO_PENDIENTE;
                $proveedor->password = $request->input('password');
                $proveedor->save();
                $proveedor->rubros()->sync($enlace->rubros()->pluck('rubros_proveedor.id')); // los que Logística eligió en el link
                foreach ($cuentas as $c) {
                    $proveedor->cuentasBancarias()->create(ReglasProveedor::camposCuenta($c));
                }

                return $proveedor;
            });
        } catch (QueryException $e) {
            // Dos registros del mismo RUC al mismo tiempo.
            if (str_contains($e->getMessage(), 'proveedores_empresa_id_ruc_unique')) {
                throw ValidationException::withMessages(['ruc' => ['Este RUC ya está registrado como proveedor de esta empresa. Entra con tu RUC y tu clave.']]);
            }
            throw $e;
        }

        return response()->json([
            'message' => 'Registro enviado. Logística revisará tus datos y te aprobará.',
            'data' => [
                'ruc' => $proveedor->ruc,
                'razon_social' => $proveedor->razon_social,
                'empresa' => $enlace->empresa->razon_social,
            ],
        ], 201);
    }

    private function enlace(string $token): EnlaceProveedor
    {
        $enlace = strlen($token) <= 64 ? EnlaceProveedor::usable($token) : null;
        abort_if($enlace === null, 404, 'Este link no existe o ya no está activo. Pide uno nuevo a la empresa.');

        return $enlace;
    }
}
