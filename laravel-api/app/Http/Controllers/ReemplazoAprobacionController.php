<?php

namespace App\Http\Controllers;

use App\Models\Area;
use App\Models\Empleado;
use App\Models\Proyecto;
use App\Models\ReemplazoAprobacion;
use App\Models\Requerimiento;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Reemplazos por ausencia (solo el gerente, permiso
 * aprobaciones.administrar): un empleado aprueba por un área (y, si es de
 * proyecto, por ese proyecto) entre dos fechas. El titular también puede
 * aprobar esos días. No puede haber dos reemplazos del mismo área y
 * proyecto que se crucen en fechas.
 */
class ReemplazoAprobacionController extends Controller
{
    public function index(Request $request)
    {
        return response()->json($this->respuesta($this->empresaDelUsuario($request)));
    }

    public function store(Request $request)
    {
        $empresaId = $this->empresaDelUsuario($request);
        $datos = $this->validar($request, $empresaId);

        $reemplazo = new ReemplazoAprobacion($datos);
        $reemplazo->empresa_id = $empresaId;
        $reemplazo->save();

        return response()->json($this->respuesta($empresaId), 201);
    }

    public function update(Request $request, ReemplazoAprobacion $reemplazo)
    {
        $empresaId = $this->empresaDelUsuario($request);
        abort_unless($reemplazo->empresa_id === $empresaId, 404);
        $datos = $this->validar($request, $empresaId, $reemplazo);

        $reemplazo->update($datos);

        return response()->json($this->respuesta($empresaId));
    }

    public function destroy(Request $request, ReemplazoAprobacion $reemplazo)
    {
        $empresaId = $this->empresaDelUsuario($request);
        abort_unless($reemplazo->empresa_id === $empresaId, 404);

        $reemplazo->delete();

        return response()->json($this->respuesta($empresaId));
    }

    private function validar(Request $request, int $empresaId, ?ReemplazoAprobacion $actual = null): array
    {
        $data = $request->validate([
            'area_id' => ['required', 'integer'],
            'proyecto_id' => ['nullable', 'integer'],
            'empleado_id' => ['required', 'integer'],
            'desde' => ['required', 'date_format:Y-m-d'],
            'hasta' => ['required', 'date_format:Y-m-d', 'after_or_equal:desde'],
            'motivo' => ['nullable', 'string', 'max:200'],
        ], [
            'area_id.required' => 'Elige a quién reemplaza.',
            'empleado_id.required' => 'Elige quién aprobará.',
            'desde.required' => 'Elige desde qué día.',
            'hasta.required' => 'Elige hasta qué día.',
            'hasta.after_or_equal' => '«Hasta» no puede ser antes de «Desde».',
            'desde.date_format' => 'Fecha no válida.',
            'hasta.date_format' => 'Fecha no válida.',
        ]);

        $errores = [];
        $area = Area::where('empresa_id', $empresaId)->find($data['area_id']);
        $proyectoId = $data['proyecto_id'] ?? null;
        if (! $area) {
            $errores['area_id'] = ['Esa área no existe en tu empresa.'];
        } elseif ($area->tipo === Area::TIPO_PROYECTO && $proyectoId === null) {
            $errores['proyecto_id'] = ["Elige el proyecto: «{$area->nombre}» es un área de proyecto."];
        } elseif ($area->tipo === Area::TIPO_CORPORATIVO) {
            $proyectoId = null;
        }
        if ($proyectoId !== null && ! Proyecto::where('empresa_id', $empresaId)->whereKey($proyectoId)->exists()) {
            $errores['proyecto_id'] = ['Ese proyecto no existe en tu empresa.'];
        }

        $empleado = Empleado::where('empresa_id', $empresaId)->find($data['empleado_id']);
        $mismoDeAntes = $actual && $actual->empleado_id === $empleado?->id;
        if (! $empleado) {
            $errores['empleado_id'] = ['Ese empleado no existe en tu empresa.'];
        } elseif ((! $empleado->activo || $empleado->cuenta_empleado_id === null) && ! $mismoDeAntes) {
            $errores['empleado_id'] = ["{$empleado->nombre_completo} no puede aprobar: debe estar activo y tener acceso al sistema."];
        }

        if (! $errores) {
            $cruce = ReemplazoAprobacion::where('empresa_id', $empresaId)->where('area_id', $area->id)
                ->when($proyectoId, fn ($q) => $q->where('proyecto_id', $proyectoId), fn ($q) => $q->whereNull('proyecto_id'))
                ->when($actual, fn ($q) => $q->where('id', '!=', $actual->id))
                ->whereDate('desde', '<=', $data['hasta'])->whereDate('hasta', '>=', $data['desde'])
                ->with('empleado:id,nombre_completo')->first();
            if ($cruce) {
                $errores['desde'] = ["Ya hay un reemplazo de «{$area->nombre}» en esas fechas ({$cruce->empleado?->nombre_completo}, del "
                    .$cruce->desde->format('d/m/Y').' al '.$cruce->hasta->format('d/m/Y').').'];
            }
        }
        if ($errores) {
            throw ValidationException::withMessages($errores);
        }

        $motivo = isset($data['motivo']) ? mb_strtoupper(preg_replace('/\s+/u', ' ', trim($data['motivo']))) : null;

        return [
            'area_id' => $area->id,
            'proyecto_id' => $proyectoId,
            'empleado_id' => $empleado->id,
            'desde' => $data['desde'],
            'hasta' => $data['hasta'],
            'motivo' => $motivo !== '' ? $motivo : null,
        ];
    }

    private function respuesta(int $empresaId): array
    {
        return [
            'data' => ReemplazoAprobacion::where('empresa_id', $empresaId)
                ->with(['area:id,nombre,tipo,codigo', 'proyecto:id,nombre,codigo', 'empleado:id,nombre_completo,dni,area_id,proyecto_id', 'empleado.area:id,nombre', 'empleado.proyecto:id,codigo'])
                ->orderByDesc('hasta')->orderByDesc('id')->get(),
            'areas' => Area::where('empresa_id', $empresaId)->orderBy('codigo')
                ->get(['id', 'nombre', 'tipo', 'codigo', 'activo', 'del_sistema']),
            'proyectos' => Proyecto::where('empresa_id', $empresaId)->orderBy('codigo')
                ->get(['id', 'nombre', 'codigo', 'proyecto_padre_id']),
            // Quién puede reemplazar: activos y con acceso al sistema.
            'empleados' => Empleado::where('empresa_id', $empresaId)->where('activo', true)->whereNotNull('cuenta_empleado_id')
                ->with(['area:id,nombre', 'proyecto:id,codigo'])->orderBy('nombre_completo')
                ->get(['id', 'nombre_completo', 'dni', 'area_id', 'proyecto_id']),
            'hoy' => now(Requerimiento::ZONA)->toDateString(),
        ];
    }

    private function empresaDelUsuario(Request $request): int
    {
        $empresaId = $request->user()->empresa_id;
        abort_if($empresaId === null, 403, 'Solo los usuarios de una empresa pueden configurar aprobaciones.');

        return $empresaId;
    }
}
