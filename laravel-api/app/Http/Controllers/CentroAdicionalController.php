<?php

namespace App\Http\Controllers;

use App\Models\CuentaEmpleado;
use App\Models\Empleado;
use App\Models\Presupuesto;
use App\Models\PresupuestoCentro;
use App\Services\AprobacionPrecios;
use App\Services\CentrosAdicionales;
use Illuminate\Http\Request;

/** «Centros de costo adicionales»: el administrador corporativo escribe, por obra, los de lo que no está en el presupuesto. */
class CentroAdicionalController extends Controller
{
    /** Las obras con presupuesto. */
    public function obras(Request $request)
    {
        $obras = Presupuesto::where('empresa_id', $this->quien($request)->empresa_id)->with('proyecto:id,codigo,nombre')->get()->sortBy('proyecto.codigo')->values();

        return response()->json(['obras' => $obras->map(fn (Presupuesto $p) => ['id' => $p->id, 'codigo' => $p->proyecto->codigo, 'nombre' => $p->proyecto->nombre, 'conforme' => $p->esConforme()])]);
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
            'unidad' => ['nullable', 'string', 'max:20'],
            'centro_costo' => ['nullable', 'string', 'max:50'],
            'activo' => ['nullable', 'boolean'],
        ], ['item.required' => 'Escribe el ítem.', 'item.max' => 'El ítem puede tener como máximo 20 letras.', 'descripcion.required' => 'Escribe la descripción.', 'descripcion.max' => 'La descripción puede tener como máximo 300 letras.',
            'unidad.max' => 'La unidad puede tener como máximo 20 letras.', 'centro_costo.max' => 'El centro de costo puede tener como máximo 50 letras.']);
        CentrosAdicionales::guardar($quien, $presupuesto, $centro, $datos);

        return $this->index($request, $presupuesto);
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
