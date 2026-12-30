<?php

namespace App\Http\Controllers;

use App\Models\Area;
use App\Models\CuentaEmpleado;
use App\Models\Empleado;
use App\Models\Presupuesto;
use App\Models\PresupuestoCentro;
use App\Services\AprobacionPrecios;
use App\Services\CentrosAdicionales;
use App\Services\FueraPresupuesto;
use App\Models\UnidadMedida;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** «Centros de costo adicionales»: el administrador corporativo escribe, por obra, los de lo que no está en el presupuesto. */
class CentroAdicionalController extends Controller
{
    /** Las obras con presupuesto. */
    public function obras(Request $request)
    {
        $empresa = $this->quien($request)->empresa_id;
        $obras = Presupuesto::where('empresa_id', $empresa)->with('proyecto:id,codigo,nombre')->get()->sortBy('proyecto.codigo')->values();

        return response()->json(['obras' => $obras->map(fn (Presupuesto $p) => ['id' => $p->id, 'codigo' => $p->proyecto->codigo, 'nombre' => $p->proyecto->nombre, 'moneda' => $p->moneda, 'conforme' => $p->esConforme()]),
            'areas' => Area::where('empresa_id', $empresa)->where('tipo', Area::TIPO_PROYECTO)->orderBy('nombre')->get(['id', 'nombre', 'activo']),
            'unidades' => UnidadMedida::where('empresa_id', $empresa)->where('activo', true)->orderBy('nombre')->get(['nombre', 'abreviatura'])]);
    }

    public function index(Request $request, Presupuesto $presupuesto)
    {
        $this->verificar($request, $presupuesto);

        return response()->json(['centros' => CentrosAdicionales::cuadro($presupuesto)]);
    }

    public function guardar(Request $request, Presupuesto $presupuesto, ?PresupuestoCentro $centro = null)
    {
        $quien = $this->verificar($request, $presupuesto, $centro);
        $datos = $request->validate([
            'item' => ['required', 'string', 'max:20'],
            'es_titulo' => ['nullable', 'boolean'],
            'descripcion' => ['required', 'string', 'max:300'],
            'cantidad' => ['nullable', 'numeric', 'gt:0', 'max:999999999', 'decimal:0,3'],
            'unidad' => ['nullable', 'string', Rule::exists('unidades_medida', 'abreviatura')->where('empresa_id', $quien->empresa_id)],
            'centro_costo' => ['nullable', 'string', 'max:50'],
            'activo' => ['nullable', 'boolean'],
            'areas' => ['sometimes', 'nullable', 'array'],
            'areas.*' => ['integer', 'distinct', Rule::exists('areas', 'id')->where('empresa_id', $quien->empresa_id)->where('tipo', Area::TIPO_PROYECTO)],
        ], ['item.required' => 'Escribe el ítem.', 'item.max' => 'El ítem puede tener como máximo 20 letras.', 'descripcion.required' => 'Escribe la descripción.', 'descripcion.max' => 'La descripción puede tener como máximo 300 letras.',
            'cantidad.*' => 'Escribe una cantidad mayor que cero, con 3 decimales como máximo.', 'unidad.*' => 'Elige la unidad de medida de la lista.', 'areas.*' => 'Elige las áreas de la lista.', 'centro_costo.max' => 'El centro de costo puede tener como máximo 50 letras.']);
        CentrosAdicionales::guardar($quien, $presupuesto, $centro, $datos);

        return $this->index($request, $presupuesto);
    }

    /** De dónde sale el dinero de lo que se pida a ese centro; sin destino, se decide en cada compra. */
    public function decidir(Request $request, Presupuesto $presupuesto, PresupuestoCentro $centro)
    {
        $quien = $this->verificar($request, $presupuesto, $centro);
        $d = $request->validate(['destino' => ['present', 'nullable', Rule::in(FueraPresupuesto::DESTINOS)], 'destino_id' => ['nullable', 'integer'], 'nota' => ['nullable', 'string', 'max:300']],
            ['destino.*' => 'Elige de dónde sale.', 'nota.max' => 'La nota puede tener como máximo 300 letras.']);
        $r = CentrosAdicionales::decidir($quien, $centro, $d['destino'], $d['destino_id'] ?? null, $d['nota'] ?? null);

        return response()->json(['centros' => CentrosAdicionales::cuadro($presupuesto)] + $r);
    }

    public function eliminar(Request $request, Presupuesto $presupuesto, PresupuestoCentro $centro)
    {
        $this->verificar($request, $presupuesto, $centro);
        CentrosAdicionales::eliminar($centro);

        return $this->index($request, $presupuesto);
    }

    private function verificar(Request $request, Presupuesto $p, ?PresupuestoCentro $centro = null): Empleado
    {
        $quien = $this->quien($request);
        abort_unless($p->empresa_id === $quien->empresa_id && (! $centro || $centro->presupuesto_id === $p->id), 404);

        return $quien;
    }

    private function quien(Request $request): Empleado
    {
        $actor = $request->user();
        $quien = $actor instanceof CuentaEmpleado ? AprobacionPrecios::administradoresCorporativos($actor->empresa_id)->where('cuenta_empleado_id', $actor->id)->orderBy('id')->first() : null;
        abort_unless($quien, 403, 'Los centros de costo adicionales los escribe el administrador corporativo.');

        return $quien;
    }
}
