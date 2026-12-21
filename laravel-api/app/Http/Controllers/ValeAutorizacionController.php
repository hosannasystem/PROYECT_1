<?php

namespace App\Http\Controllers;

use App\Models\CambioUbicacionAlmacen;
use App\Models\CuentaEmpleado;
use App\Models\ValeSalida;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * «Autorizar vales» (/empleado/autorizar-vales): el área que el
 * administrador eligió en «Flujo de vales» autoriza o rechaza (con motivo)
 * los vales de salida de ese proyecto antes de que vayan al almacén. El
 * digitador no autoriza.
 */
class ValeAutorizacionController extends ValeSalidaController
{
    public function bandeja(Request $request)
    {
        $cuenta = $this->cuenta($request);
        $request->validate(['vista' => ['nullable', Rule::in(['pendientes', 'todos'])]]);
        $q = ValeSalida::paraAutorizar($cuenta);
        $pendientes = (clone $q)->where('estado', ValeSalida::POR_AUTORIZAR)->count();
        $vales = $request->query('vista') === 'todos'
            ? $q->where('estado', '<>', ValeSalida::BORRADOR)
            : $q->where('estado', ValeSalida::POR_AUTORIZAR);
        $vales = $vales->with(['area:id,nombre', 'proyecto:id,codigo', 'almacen:id,codigo'])->withCount('items')
            ->orderByRaw("CASE estado WHEN 'por_autorizar' THEN 0 ELSE 1 END")->orderBy('solicitado_en', 'desc')->limit(500)->get();

        return response()->json([
            'data' => $vales->map(fn ($v) => $this->resumen($v) + [
                'autorizado_nombre' => $v->autorizado_nombre,
                'rechazado_nombre' => $v->rechazado_nombre,
            ])->values(),
            'pendientes' => $pendientes,
        ]);
    }

    public function ver(Request $request, ValeSalida $vale)
    {
        $cuenta = $this->cuenta($request);
        $this->verificar($cuenta, $vale);

        return response()->json(['data' => $this->conAutorizacion($cuenta, $vale)]);
    }

    public function autorizar(Request $request, ValeSalida $vale)
    {
        $cuenta = $this->cuenta($request);
        $this->verificar($cuenta, $vale);
        $vale->autorizar($this->autorizador($cuenta, $vale));

        return response()->json(['message' => "Vale {$vale->numero} autorizado: ya lo ve el almacén.", 'data' => $this->conAutorizacion($cuenta, $vale->fresh())]);
    }

    public function rechazar(Request $request, ValeSalida $vale)
    {
        $cuenta = $this->cuenta($request);
        $this->verificar($cuenta, $vale);
        $vale->rechazar($this->autorizador($cuenta, $vale), $request->input('motivo'));

        return response()->json(['message' => "Vale {$vale->numero} rechazado.", 'data' => $this->conAutorizacion($cuenta, $vale->fresh())]);
    }

    /** El detalle del vale, con el stock que hay ahora en cada fila y si puede autorizarlo. */
    private function conAutorizacion(CuentaEmpleado $cuenta, ValeSalida $v): array
    {
        $d = $this->detalle($cuenta, $v);
        $d['items'] = collect($d['items'])->map(function ($i) use ($v) {
            $i['stock'] = CambioUbicacionAlmacen::saldoDe($v->almacen_id, [
                'material_id' => $i['material_id'], 'descripcion' => $i['descripcion'], 'unidad_medida_id' => $i['unidad_medida_id'],
                'area_id' => $i['area_id'], 'ubicacion' => $i['ubicacion'], 'codigo_inventario' => $i['codigo_inventario'],
            ]);

            return $i;
        })->values()->all();
        $d['puede']['autorizar'] = $v->estado === ValeSalida::POR_AUTORIZAR && $this->lugares($cuenta)->contains(fn ($l) => $v->puedeAutorizar($l));

        return $d;
    }

    private function verificar(CuentaEmpleado $cuenta, ValeSalida $v): void
    {
        abort_unless($v->estado !== ValeSalida::BORRADOR && ValeSalida::paraAutorizar($cuenta)->whereKey($v->id)->exists(), 404);
    }

    private function autorizador(CuentaEmpleado $cuenta, ValeSalida $v)
    {
        $l = $this->lugares($cuenta)->first(fn ($l) => $v->puedeAutorizar($l));
        if (! $l) {
            throw ValidationException::withMessages(['vale' => ['Solo el área que autoriza los vales de este proyecto puede hacerlo.']]);
        }

        return $l;
    }
}
