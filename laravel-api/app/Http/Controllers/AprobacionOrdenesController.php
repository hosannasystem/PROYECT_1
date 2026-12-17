<?php

namespace App\Http\Controllers;

use App\Models\Empresa;
use App\Models\Orden;
use App\Models\Proyecto;
use App\Services\AprobacionOrdenes;
use App\Services\AprobacionPrecios;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Configuración «Aprobación de órdenes» (solo el gerente, permiso
 * aprobaciones.administrar): quién aprueba las órdenes de compra y
 * servicio. El cambio vale para las órdenes que se manden a aprobar
 * después; las que ya están por aprobar siguen con el modo con que se
 * mandaron.
 */
class AprobacionOrdenesController extends Controller
{
    public function index(Request $request)
    {
        return response()->json($this->respuesta($this->empresaDelUsuario($request)));
    }

    public function guardar(Request $request)
    {
        $empresaId = $this->empresaDelUsuario($request);
        $data = $request->validate([
            'modo' => ['required', Rule::in(array_keys(Orden::MODOS))],
        ], [
            'modo.required' => 'Elige quién aprueba las órdenes.',
            'modo.in' => 'Esa opción no existe.',
        ]);

        Empresa::whereKey($empresaId)->update(['aprobacion_ordenes' => $data['modo']]);

        return response()->json(['message' => 'Guardado.'] + $this->respuesta($empresaId));
    }

    private function respuesta(int $empresaId): array
    {
        $corporativos = AprobacionPrecios::administradoresCorporativos($empresaId)
            ->with('area:id,nombre')->orderBy('nombre_completo')->get(['id', 'nombre_completo', 'area_id']);
        $deObra = AprobacionOrdenes::administradoresDeObra($empresaId)
            ->with('area:id,nombre')->orderBy('nombre_completo')->get(['id', 'nombre_completo', 'area_id', 'proyecto_id'])
            ->groupBy('proyecto_id');
        $persona = fn ($e) => ['id' => $e->id, 'nombre_completo' => $e->nombre_completo, 'area' => $e->area?->nombre];

        return [
            'modo' => AprobacionOrdenes::modo($empresaId),
            'modos' => collect(Orden::MODOS)->map(fn ($texto, $valor) => ['valor' => $valor, 'texto' => $texto])->values(),
            // Quiénes decidirían hoy como administrador.
            'administradores_corporativos' => $corporativos->map($persona)->values(),
            'proyectos' => Proyecto::where('empresa_id', $empresaId)->orderBy('codigo')->get(['id', 'codigo', 'nombre'])
                ->map(fn ($p) => [
                    'id' => $p->id, 'codigo' => $p->codigo, 'nombre' => $p->nombre,
                    'administradores' => ($deObra->get($p->id) ?? collect())->map($persona)->values(),
                ])->values(),
            // Órdenes esperando decisión, por si el gerente cambia de opción.
            'por_aprobar' => Orden::where('empresa_id', $empresaId)->where('estado', Orden::POR_APROBAR)->count(),
        ];
    }

    private function empresaDelUsuario(Request $request): int
    {
        $empresaId = $request->user()->empresa_id;
        abort_if($empresaId === null, 403, 'Solo los usuarios de una empresa pueden configurar aprobaciones.');

        return $empresaId;
    }
}
