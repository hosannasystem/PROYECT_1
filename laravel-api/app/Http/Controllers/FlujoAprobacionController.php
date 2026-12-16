<?php

namespace App\Http\Controllers;

use App\Models\Area;
use App\Models\FlujoAprobacion;
use App\Models\Proyecto;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Flujo de aprobación de requerimientos (solo el gerente, permiso
 * aprobaciones.administrar). Uno para los corporativos, uno general para
 * los proyectos y, si hace falta, uno distinto para un proyecto. Cada
 * flujo tiene de 1 a 3 niveles; cada nivel es un área («Gerente general»
 * = el gerente). Los requerimientos ya creados guardan su copia: cambiar
 * un flujo solo afecta a los nuevos.
 */
class FlujoAprobacionController extends Controller
{
    public function index(Request $request)
    {
        return response()->json($this->respuesta($this->empresaDelUsuario($request)));
    }

    /**
     * Guarda los niveles de un flujo (lo crea si no existe). `niveles` es
     * la lista de áreas en orden: [nivel 1, nivel 2, nivel 3].
     */
    public function guardar(Request $request)
    {
        $empresaId = $this->empresaDelUsuario($request);
        $data = $request->validate([
            'ambito' => ['required', Rule::in([FlujoAprobacion::AMBITO_CORPORATIVO, FlujoAprobacion::AMBITO_PROYECTO])],
            'proyecto_id' => ['nullable', 'integer'],
            'niveles' => ['required', 'array', 'min:1', 'max:'.FlujoAprobacion::MAXIMO_NIVELES],
            'niveles.*' => ['required', 'integer', 'distinct'],
        ], [
            'niveles.required' => 'Elige al menos un aprobador.',
            'niveles.min' => 'Elige al menos un aprobador.',
            'niveles.max' => 'Puede haber como máximo '.FlujoAprobacion::MAXIMO_NIVELES.' niveles.',
            'niveles.*.required' => 'Elige el área de este nivel.',
            'niveles.*.distinct' => 'La misma área no puede aprobar en dos niveles.',
        ]);

        $proyectoId = $data['proyecto_id'] ?? null;
        if ($data['ambito'] === FlujoAprobacion::AMBITO_CORPORATIVO && $proyectoId !== null) {
            throw ValidationException::withMessages(['proyecto_id' => ['Los requerimientos corporativos no son de un proyecto.']]);
        }
        if ($proyectoId !== null && ! Proyecto::where('empresa_id', $empresaId)->whereKey($proyectoId)->exists()) {
            throw ValidationException::withMessages(['proyecto_id' => ['Ese proyecto no existe en tu empresa.']]);
        }

        $flujo = FlujoAprobacion::where('empresa_id', $empresaId)->where('ambito', $data['ambito'])
            ->when($proyectoId, fn ($q) => $q->where('proyecto_id', $proyectoId), fn ($q) => $q->whereNull('proyecto_id'))
            ->first();
        $this->verificarAreas($empresaId, $data['ambito'], $data['niveles'], $flujo);

        DB::transaction(function () use (&$flujo, $empresaId, $data, $proyectoId) {
            if (! $flujo) {
                $flujo = new FlujoAprobacion;
                $flujo->empresa_id = $empresaId;
                $flujo->ambito = $data['ambito'];
                $flujo->proyecto_id = $proyectoId;
                $flujo->save();
            }
            $flujo->niveles()->delete();
            foreach (array_values($data['niveles']) as $i => $areaId) {
                $flujo->niveles()->create(['nivel' => $i + 1, 'area_id' => $areaId]);
            }
            $flujo->touch();
        });

        return response()->json($this->respuesta($empresaId));
    }

    /** Quita el flujo propio de un proyecto (vuelve a usar el general). Los generales no se quitan. */
    public function eliminar(Request $request, FlujoAprobacion $flujo)
    {
        $empresaId = $this->empresaDelUsuario($request);
        abort_unless($flujo->empresa_id === $empresaId, 404);
        abort_if($flujo->proyecto_id === null, 409, 'Este flujo es el general: puedes cambiar sus niveles, pero no quitarlo.');

        $flujo->delete();

        return response()->json($this->respuesta($empresaId));
    }

    private function respuesta(int $empresaId): array
    {
        return [
            'data' => FlujoAprobacion::where('empresa_id', $empresaId)
                ->with(['niveles.area:id,nombre,tipo,codigo,activo,del_sistema', 'proyecto:id,nombre,codigo,proyecto_padre_id'])
                ->orderBy('ambito')->orderByRaw('proyecto_id IS NOT NULL')->orderBy('id')->get(),
            'areas' => Area::where('empresa_id', $empresaId)->orderBy('codigo')
                ->get(['id', 'nombre', 'tipo', 'codigo', 'activo', 'del_sistema']),
            'proyectos' => Proyecto::where('empresa_id', $empresaId)->orderBy('codigo')
                ->get(['id', 'nombre', 'codigo', 'proyecto_padre_id', 'estado']),
        ];
    }

    /**
     * Las áreas deben ser de la empresa y estar activas (salvo que ya
     * estuvieran en el flujo). En los corporativos solo aprueban áreas
     * corporativas (incluido el gerente).
     */
    private function verificarAreas(int $empresaId, string $ambito, array $niveles, ?FlujoAprobacion $flujo): void
    {
        $areas = Area::where('empresa_id', $empresaId)->whereIn('id', $niveles)->get()->keyBy('id');
        $yaEstaban = $flujo ? $flujo->niveles()->pluck('area_id')->all() : [];
        $errores = [];
        foreach (array_values($niveles) as $i => $areaId) {
            $area = $areas->get($areaId);
            if (! $area) {
                $errores["niveles.$i"] = ['Esa área no existe en tu empresa.'];
            } elseif (! $area->activo && ! in_array($area->id, $yaEstaban, true)) {
                $errores["niveles.$i"] = ["El área «{$area->nombre}» está inactiva."];
            } elseif ($ambito === FlujoAprobacion::AMBITO_CORPORATIVO && $area->tipo !== Area::TIPO_CORPORATIVO) {
                $errores["niveles.$i"] = ["«{$area->nombre}» es un área de proyecto: en los corporativos aprueba un área corporativa."];
            }
        }
        if ($errores) {
            throw ValidationException::withMessages($errores);
        }
    }

    private function empresaDelUsuario(Request $request): int
    {
        $empresaId = $request->user()->empresa_id;
        abort_if($empresaId === null, 403, 'Solo los usuarios de una empresa pueden configurar aprobaciones.');

        return $empresaId;
    }
}
