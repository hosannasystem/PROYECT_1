<?php

namespace App\Http\Controllers;

use App\Models\CuentaEmpleado;
use App\Models\ValeEntrada;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * «Autorizar vales» → pestaña «Vales de entrada»
 * (/empleado/autorizar-vales/entradas): el área elegida en «Flujo de vales»
 * (tipo entrada) autoriza o rechaza con motivo las devoluciones antes de
 * que vayan al almacén. El digitador no autoriza.
 */
class ValeEntradaAutorizacionController extends ValeEntradaController
{
    public function bandeja(Request $request)
    {
        $cuenta = $this->cuenta($request);
        $request->validate(['vista' => ['nullable', Rule::in(['pendientes', 'todos'])]]);
        $q = ValeEntrada::paraAutorizar($cuenta);
        $pendientes = (clone $q)->where('estado', ValeEntrada::POR_AUTORIZAR)->count();
        $vales = $request->query('vista') === 'todos'
            ? $q->where('estado', '<>', ValeEntrada::BORRADOR)
            : $q->where('estado', ValeEntrada::POR_AUTORIZAR);
        $vales = $vales->with(['area:id,nombre', 'proyecto:id,codigo', 'almacen:id,codigo', 'salida:id,correlativo,anio'])->withCount('items')
            ->orderByRaw("CASE estado WHEN 'por_autorizar' THEN 0 ELSE 1 END")->orderBy('solicitado_en', 'desc')->limit(500)->get();

        return response()->json(['data' => $vales->map(fn ($v) => self::resumen($v))->values(), 'pendientes' => $pendientes]);
    }

    public function ver(Request $request, ValeEntrada $vale)
    {
        $cuenta = $this->cuenta($request);
        $this->verificar($cuenta, $vale);

        return response()->json(['data' => $this->conAutorizacion($cuenta, $vale)]);
    }

    public function autorizar(Request $request, ValeEntrada $vale)
    {
        $cuenta = $this->cuenta($request);
        $this->verificar($cuenta, $vale);
        $vale->autorizar($this->autorizador($cuenta, $vale));

        return response()->json(['message' => "Vale de entrada {$vale->numero} autorizado: ya lo ve el almacén.", 'data' => $this->conAutorizacion($cuenta, $vale->fresh())]);
    }

    public function rechazar(Request $request, ValeEntrada $vale)
    {
        $cuenta = $this->cuenta($request);
        $this->verificar($cuenta, $vale);
        $vale->rechazar($this->autorizador($cuenta, $vale), $request->input('motivo'));

        return response()->json(['message' => "Vale de entrada {$vale->numero} rechazado.", 'data' => $this->conAutorizacion($cuenta, $vale->fresh())]);
    }

    private function conAutorizacion(CuentaEmpleado $cuenta, ValeEntrada $v): array
    {
        return self::datos($v) + ['puede' => ['autorizar' => $v->estado === ValeEntrada::POR_AUTORIZAR && $this->lugares($cuenta)->contains(fn ($l) => $v->puedeAutorizar($l))]];
    }

    private function verificar(CuentaEmpleado $cuenta, ValeEntrada $v): void
    {
        abort_unless($v->estado !== ValeEntrada::BORRADOR && ValeEntrada::paraAutorizar($cuenta)->whereKey($v->id)->exists(), 404);
    }

    private function autorizador(CuentaEmpleado $cuenta, ValeEntrada $v)
    {
        $l = $this->lugares($cuenta)->first(fn ($l) => $v->puedeAutorizar($l));
        if (! $l) {
            throw ValidationException::withMessages(['vale' => ['Solo el área que autoriza los vales de entrada de este proyecto puede hacerlo.']]);
        }

        return $l;
    }
}
