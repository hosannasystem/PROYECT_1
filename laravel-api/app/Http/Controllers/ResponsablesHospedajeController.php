<?php

namespace App\Http\Controllers;

use App\Models\Empleado;
use App\Models\HospedajeFlujo;
use App\Models\Proyecto;
use App\Models\ResponsableHospedaje;
use App\Models\ValorizacionProveedorFlujo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** «Responsables de hospedaje»: el gerente designa, en cada obra, a quien pide las habitaciones de su personal y elige quién elabora y aprueba la valorización. */
class ResponsablesHospedajeController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        return response()->json($this->lista($this->empresa($request)));
    }

    /** empleado_id null: la obra queda sin responsable. */
    public function guardar(Request $request, int $proyecto): JsonResponse
    {
        $empresa = $this->empresa($request);
        $d = $request->validate(['empleado_id' => ['present', 'nullable', 'integer']], ['empleado_id.*' => 'Elige a la persona.']);
        $p = Proyecto::where('empresa_id', $empresa)->findOrFail($proyecto);
        if ($d['empleado_id'] === null) {
            ResponsableHospedaje::where('proyecto_id', $p->id)->delete();

            return response()->json($this->lista($empresa));
        }
        $e = $this->elegibles($empresa)->whereIn('proyecto_id', array_filter([$p->id, $p->proyecto_padre_id]))->find($d['empleado_id']);
        if ($e === null) {
            throw ValidationException::withMessages(['empleado_id' => ['Elige a un empleado activo de esa obra, con acceso al sistema.']]);
        }
        (ResponsableHospedaje::where('proyecto_id', $p->id)->first() ?? new ResponsableHospedaje)
            ->forceFill(['empresa_id' => $empresa, 'proyecto_id' => $p->id, 'empleado_id' => $e->id, 'actualizado_nombre' => $request->user()->name])->save();

        return response()->json($this->lista($empresa));
    }

    /** Quién elabora y quién aprueba la valorización (A o B). opcion null, solo en un adicional: usa la de su proyecto principal. */
    public function guardarFlujo(Request $request, int $proyecto): JsonResponse
    {
        $empresa = $this->empresa($request);
        $p = Proyecto::where('empresa_id', $empresa)->findOrFail($proyecto);
        $opcion = $request->validate(['opcion' => ['present', $p->esAdicional() ? 'nullable' : 'required', 'in:'.implode(',', array_keys(HospedajeFlujo::VALORIZACION))]], ['opcion.*' => 'Elige una opción de la lista.'])['opcion'];
        if ($opcion === null) {
            HospedajeFlujo::where('proyecto_id', $p->id)->delete();
        } else {
            (HospedajeFlujo::where('proyecto_id', $p->id)->first() ?? new HospedajeFlujo)->forceFill(['empresa_id' => $empresa, 'proyecto_id' => $p->id, 'valorizacion' => $opcion, 'actualizado_nombre' => $request->user()->name])->save();
        }

        return response()->json($this->lista($empresa));
    }

    private function lista(int $empresa): array
    {
        $flujos = HospedajeFlujo::where('empresa_id', $empresa)->pluck('valorizacion', 'proyecto_id');
        $nombres = ValorizacionProveedorFlujo::NOMBRES;
        $hay = ResponsableHospedaje::where('empresa_id', $empresa)->with(['empleado.area:id,nombre'])->get()->keyBy('proyecto_id');
        $empleados = $this->elegibles($empresa)->with('area:id,nombre')->orderBy('nombre_completo')->get()->groupBy('proyecto_id');

        return ['opciones_valorizacion' => collect(HospedajeFlujo::VALORIZACION)->map(fn ($o, $valor) => ['valor' => $valor, 'texto' => "{$nombres[$o['elabora']]} → {$nombres[$o['aprueba']]}"])->values(), 'proyectos' => Proyecto::where('empresa_id', $empresa)->with('padre:id,codigo')->get()
            ->sortBy(fn (Proyecto $p) => [$p->padre?->codigo ?? $p->codigo, $p->esAdicional() ? 1 : 0, $p->codigo])->map(function (Proyecto $p) use ($hay, $empleados, $flujos, $nombres) {
                $r = $hay[$p->id] ?? null;
                // En un adicional también puede pedir alguien de su proyecto principal.
                $de = ($empleados[$p->id] ?? collect())->concat($p->proyecto_padre_id ? $empleados[$p->proyecto_padre_id] ?? [] : []);

                return ['id' => $p->id, 'codigo' => $p->codigo, 'nombre' => $p->nombre, 'estado' => $p->estado, 'es_adicional' => $p->esAdicional(), 'padre_codigo' => $p->padre?->codigo,
                    'valorizacion' => $flujos[$p->id] ?? null, 'valorizacion_personas' => ($va = HospedajeFlujo::valorizacionDe($p)) === null ? null : array_map(fn ($papel) => ['papel' => $nombres[$papel], 'personas' => ValorizacionProveedorFlujo::personas($papel, $p)], HospedajeFlujo::VALORIZACION[$va]),
                    'empleado_id' => $r?->empleado_id, 'responsable' => $r ? "{$r->empleado->nombre_completo} · {$r->empleado->area?->nombre}" : null, 'puede' => $r !== null && $r->empleado->activo && $r->empleado->cuenta_empleado_id !== null,
                    'actualizado_nombre' => $r?->actualizado_nombre, 'actualizado_en' => $r?->updated_at?->toIso8601String(),
                    'empleados' => $de->map(fn (Empleado $e) => ['id' => $e->id, 'texto' => "{$e->nombre_completo} · {$e->area?->nombre}"])->values()];
            })->values()];
    }

    /** Empleados de obra activos y con acceso al sistema. */
    private function elegibles(int $empresa): Builder
    {
        return Empleado::where('empresa_id', $empresa)->where('activo', true)->whereNotNull('cuenta_empleado_id')->whereNotNull('proyecto_id');
    }

    private function empresa(Request $request): int
    {
        return $request->user()->empresa_id ?? abort(403);
    }
}
