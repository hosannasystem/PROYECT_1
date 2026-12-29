<?php

namespace App\Http\Controllers;

use App\Models\CuentaEmpleado;
use App\Models\Empleado;
use App\Services\AprobacionPrecios;
use App\Services\FueraPresupuesto;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** «Fuera de presupuesto»: el administrador corporativo decide de dónde sale cada compra que no está en el presupuesto. */
class FueraPresupuestoController extends Controller
{
    public function index(Request $request)
    {
        $filas = FueraPresupuesto::lista($this->quien($request)->empresa_id);
        [$decididas, $pendientes] = $filas->partition(fn ($f) => $f['decision'] !== null);

        return response()->json(['pendientes' => $pendientes->values(), 'decididas' => $decididas->values()]);
    }

    public function destinos(Request $request, int $presupuesto)
    {
        return response()->json(FueraPresupuesto::destinos($this->quien($request)->empresa_id, $presupuesto));
    }

    public function decidir(Request $request, int $presupuesto)
    {
        $quien = $this->quien($request);
        $d = $request->validate([
            'items' => ['required', 'array', 'max:200'],
            'items.*' => ['integer', 'distinct'],
            'destino' => ['required', Rule::in(FueraPresupuesto::DESTINOS)],
            'destino_id' => ['nullable', 'integer'],
            'nota' => ['nullable', 'string', 'max:300'],
            'centro_id' => ['nullable', 'integer'], // sin mandarlo, cada compra conserva el suyo
        ], ['items.*' => 'Elige al menos una compra.', 'destino.*' => 'Elige de dónde sale.', 'nota.max' => 'La nota puede tener como máximo 300 letras.']);
        FueraPresupuesto::decidir($quien, $presupuesto, $d['items'], $d['destino'], $d['destino'] === 'utilidad' ? null : ($d['destino_id'] ?? null), $d['nota'] ?? null,
            array_key_exists('centro_id', $d) ? $d['centro_id'] : false);

        return $this->index($request);
    }

    private function quien(Request $request): Empleado
    {
        $actor = $request->user();
        $quien = $actor instanceof CuentaEmpleado ? AprobacionPrecios::administradoresCorporativos($actor->empresa_id)->where('cuenta_empleado_id', $actor->id)->orderBy('id')->first() : null;
        abort_unless($quien, 403, 'Solo el administrador corporativo decide de dónde sale lo que no está en el presupuesto.');

        return $quien;
    }
}
