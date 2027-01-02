<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Auth\ProveedorAuthController;
use App\Models\CuentaBancariaProveedor;
use App\Models\Moneda;
use App\Models\Proveedor;
use App\Services\ReglasProveedor;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Pantallas del proveedor que entró (actor «proveedor»): «Datos generales»
 * y «Cuentas bancarias» (pasos 1 y 3 del Proveedor). Ve y corrige lo suyo;
 * el RUC no cambia (es con lo que entra). Las mismas reglas del registro.
 * Si ya estaba aprobado y cambia sus cuentas bancarias, vuelve a pendiente.
 */
class MisDatosProveedorController extends Controller
{
    public function __construct(private ReglasProveedor $reglas) {}

    /** Sus datos, sus cuentas y las listas para los desplegables. */
    public function ver(Request $request)
    {
        $proveedor = $request->user();

        return response()->json(['data' => $this->datos($proveedor) + [
            'listas' => [
                'monedas' => Moneda::where('empresa_id', $proveedor->empresa_id)
                    ->where(fn ($q) => $q->where('activo', true)
                        // Más las que ya usan sus cuentas, aunque se hayan desactivado.
                        ->orWhereIn('id', $proveedor->cuentasBancarias()->pluck('moneda_id')))
                    ->orderByRaw("CASE codigo WHEN 'PEN' THEN 0 WHEN 'USD' THEN 1 ELSE 2 END")->orderBy('codigo')
                    ->get(['id', 'codigo', 'nombre', 'simbolo', 'activo']),
                'nomenclaturas' => CuentaBancariaProveedor::NOMENCLATURAS,
                'bancos' => CuentaBancariaProveedor::BANCOS_SUGERIDOS,
                'largo_cci' => CuentaBancariaProveedor::LARGO_CCI,
                'max_cuentas' => ReglasProveedor::MAX_CUENTAS,
            ],
        ]]);
    }

    /** Corrige sus datos generales (todo menos el RUC). */
    public function guardarDatos(Request $request)
    {
        $proveedor = $request->user();
        $campos = array_values(array_diff(Proveedor::CAMPOS_DATOS, ['ruc']));
        $datos = ReglasProveedor::normalizarDatos($request->only($campos));

        $this->reglas->validarDatos($datos, $proveedor->empresa_id, conRuc: false, ignorarId: $proveedor->id);

        $proveedor->fill(collect($campos)->mapWithKeys(fn ($c) => [$c => $datos[$c] ?? null])->all());
        $proveedor->save();

        return response()->json([
            'message' => 'Datos guardados.',
            'data' => $this->datos($proveedor->fresh()),
            'proveedor' => ProveedorAuthController::perfil($proveedor),
        ]);
    }

    /**
     * Guarda toda la lista de cuentas de una vez (todo o nada): las que
     * traen `id` se corrigen, las nuevas se agregan y las que ya no vienen
     * se quitan. Debe quedar al menos una.
     */
    public function guardarCuentas(Request $request)
    {
        $proveedor = $request->user();
        $entrada = is_array($request->input('cuentas')) ? $request->input('cuentas') : [];
        $cuentas = ReglasProveedor::normalizarCuentas($entrada);

        $actuales = $proveedor->cuentasBancarias()->get()->keyBy('id');
        $monedaPrevia = [];
        foreach ($cuentas as $i => $c) {
            $id = is_array($c) ? ($c['id'] ?? null) : null;
            if ($id === null) {
                continue;
            }
            if (! is_int($id) && ! ctype_digit((string) $id) || ! $actuales->has((int) $id)) {
                throw ValidationException::withMessages(["cuentas.$i" => ['Esta cuenta no existe o no es tuya. Vuelve a cargar la página.']]);
            }
            $cuentas[$i]['id'] = (int) $id;
            // Una moneda ya desactivada sirve solo para la cuenta que ya la tenía.
            $monedaPrevia[$i] = $actuales[(int) $id]->moneda_id;
        }

        $this->reglas->validarCuentas($request->has('cuentas') ? $cuentas : [], $proveedor->empresa_id, obligatorias: true, monedaPrevia: $monedaPrevia);

        // ¿Cambió algo de verdad? (banco, nomenclatura, número, CCI o moneda)
        $firma = fn ($lista) => collect($lista)->map(fn ($c) => implode('|', ReglasProveedor::camposCuenta(is_array($c) ? $c : $c->toArray())))->sort()->values()->all();
        $cambio = $firma($actuales->values()) !== $firma($cuentas);
        $volvioAPendiente = $cambio && $proveedor->estado === Proveedor::ESTADO_APROBADO;

        try {
            DB::transaction(function () use ($proveedor, $cuentas, $actuales, $cambio, $volvioAPendiente) {
                $quedan = collect($cuentas)->pluck('id')->filter()->all();
                $proveedor->cuentasBancarias()->whereNotIn('id', $quedan)->delete();
                // Si dos cuentas intercambian número, la regla de «no repetir»
                // chocaría a mitad de camino: primero un número provisional.
                foreach ($quedan as $id) {
                    $actuales[$id]->forceFill(['numero_cuenta' => "0--{$id}"])->saveQuietly();
                }
                foreach ($cuentas as $c) {
                    $campos = ReglasProveedor::camposCuenta($c);
                    if (isset($c['id'])) {
                        $actuales[$c['id']]->fill($campos)->save();
                    } else {
                        $proveedor->cuentasBancarias()->create($campos);
                    }
                }
                if ($cambio) {
                    $proveedor->cuentas_cambiadas_en = now();
                    if ($volvioAPendiente) {
                        $proveedor->estado = Proveedor::ESTADO_PENDIENTE;
                    }
                    $proveedor->save();
                }
            });
        } catch (QueryException $e) {
            if (str_contains($e->getMessage(), 'proveedor_cuentas_bancarias_proveedor_id_banco_numero_cuenta_unique')) {
                throw ValidationException::withMessages(['cuentas' => ['Hay una cuenta repetida. Revisa la lista.']]);
            }
            throw $e;
        }

        return response()->json([
            'message' => $volvioAPendiente
                ? 'Cuentas bancarias guardadas. Por seguridad vuelves a «Pendiente de aprobación» hasta que Logística revise el cambio.'
                : 'Cuentas bancarias guardadas.',
            'volvio_a_pendiente' => $volvioAPendiente,
            'data' => $this->datos($proveedor->fresh()),
            'proveedor' => ProveedorAuthController::perfil($proveedor->fresh()),
        ]);
    }

    private function datos(Proveedor $p): array
    {
        return [
            'datos' => collect(Proveedor::CAMPOS_DATOS)->mapWithKeys(fn ($c) => [$c => $c === 'fecha_inicio_actividad' ? $p->fecha_inicio_actividad?->format('Y-m-d') : $p->{$c}])->all() + [
                'rubros' => $p->rubros->pluck('nombre'), // los pone Logística: solo se ven
                'estado' => $p->estado,
                'estado_texto' => Proveedor::ESTADOS[$p->estado] ?? $p->estado,
                'created_at' => $p->created_at?->toIso8601String(),
            ],
            'cuentas' => $p->cuentasBancarias()->with('moneda:id,codigo,nombre')->get()->map(fn ($c) => [
                'id' => $c->id,
                'banco' => $c->banco,
                'nomenclatura' => $c->nomenclatura,
                'numero_cuenta' => $c->numero_cuenta,
                'cci' => $c->cci,
                'moneda_id' => $c->moneda_id,
            ])->values(),
        ];
    }
}
