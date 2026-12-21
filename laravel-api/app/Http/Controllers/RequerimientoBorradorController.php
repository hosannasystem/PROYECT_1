<?php

namespace App\Http\Controllers;

use App\Models\CuentaEmpleado;
use App\Models\Material;
use App\Models\RequerimientoBorrador;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Requerimientos GUARDADOS por un digitador (/empleado/borradores-requerimiento):
 * - el digitador los guarda, corrige y borra mientras sigan por revisar
 *   (?vista=mios);
 * - el jefe (mismo área y lugar, no digitador) los ve (?vista=revisar), los
 *   corrige, los descarta con motivo, o los ENVÍA desde «Nuevo
 *   requerimiento» (POST /empleado/mis-requerimientos con borrador_id).
 */
class RequerimientoBorradorController extends Controller
{
    public function index(Request $request)
    {
        $cuenta = $this->cuenta($request);
        $request->validate([
            'vista' => ['required', Rule::in(['mios', 'revisar'])],
            'estado' => ['nullable', Rule::in(array_keys(RequerimientoBorrador::ESTADOS))],
        ]);
        $q = $request->query('vista') === 'mios'
            ? RequerimientoBorrador::where('empresa_id', $cuenta->empresa_id)->whereIn('empleado_id', $cuenta->empleados()->pluck('id'))
            : RequerimientoBorrador::paraRevisar($cuenta);
        $lista = $q->when($request->query('estado'), fn ($q, $e) => $q->where('estado', $e))
            ->with(['area:id,nombre', 'proyecto:id,codigo,nombre', 'tipoRequerimiento:id,nombre', 'requerimiento:id,correlativo,codigo_area,anio,estado'])
            ->orderByRaw("CASE estado WHEN 'borrador' THEN 0 ELSE 1 END")->orderByDesc('updated_at')->limit(300)->get();

        return response()->json([
            'data' => $lista->map(fn ($b) => $this->resumen($b))->values(),
            'por_revisar' => RequerimientoBorrador::paraRevisar($cuenta)->where('estado', RequerimientoBorrador::BORRADOR)->count(),
            'estados' => collect(RequerimientoBorrador::ESTADOS)->map(fn ($t, $v) => ['valor' => $v, 'texto' => $t])->values(),
        ]);
    }

    /** Un borrador con sus ítems (y lo que el catálogo dice de cada material), y qué puede hacer quien pide. */
    public function show(Request $request, RequerimientoBorrador $borrador)
    {
        $cuenta = $this->cuenta($request);
        [$esDuenio, $jefe] = $this->acceso($cuenta, $borrador);
        $materiales = Material::where('empresa_id', $borrador->empresa_id)->whereIn('id', collect($borrador->items)->pluck('material_id')->filter())
            ->with('unidadMedida:id,nombre')->get()->keyBy('id');
        $abierto = $borrador->estado === RequerimientoBorrador::BORRADOR;

        return response()->json(['data' => $this->resumen($borrador->load(['area:id,nombre', 'proyecto:id,codigo,nombre', 'tipoRequerimiento:id,nombre', 'requerimiento:id,correlativo,codigo_area,anio,estado'])) + [
            'tipo_requerimiento_id' => $borrador->tipo_requerimiento_id,
            'items' => collect($borrador->items)->map(function ($i) use ($materiales) {
                $m = $i['material_id'] ? $materiales->get($i['material_id']) : null;

                return $i + ['material' => $m ? [
                    'id' => $m->id, 'codigo' => $m->codigo, 'descripcion' => MisRequerimientosController::descripcionDe($m),
                    'unidad' => $m->unidadMedida?->nombre, 'unidad_medida_id' => $m->unidad_medida_id,
                ] : null];
            })->values(),
            // Con qué lugar lo enviaría el jefe.
            'jefe_empleado_id' => $jefe?->id,
            'puede' => [
                'editar' => $abierto && ($esDuenio || $jefe !== null),
                'borrar' => $abierto && $esDuenio,
                'enviar' => $abierto && $jefe !== null,
                'descartar' => $abierto && $jefe !== null,
            ],
        ]]);
    }

    /** El digitador guarda un requerimiento nuevo (sin enviarlo). */
    public function store(Request $request)
    {
        $cuenta = $this->cuenta($request);
        $data = $this->validar($request, true);
        $lugar = $cuenta->empleadosActivos()->find((int) $data['empleado_id']);
        if (! $lugar) {
            throw ValidationException::withMessages(['empleado_id' => 'Ese lugar de trabajo no es tuyo o ya no está activo.']);
        }
        if (! $lugar->digitador) {
            throw ValidationException::withMessages(['empleado_id' => 'En ese lugar no eres digitador: envía el requerimiento directamente.']);
        }
        $b = RequerimientoBorrador::guardar(null, $lugar, $data['tipo_requerimiento_id'] ?? null, $data['items'] ?? []);

        return $this->show($request, $b->fresh());
    }

    /** El digitador (suyo) o el jefe corrigen lo guardado. */
    public function update(Request $request, RequerimientoBorrador $borrador)
    {
        $cuenta = $this->cuenta($request);
        [$esDuenio, $jefe] = $this->acceso($cuenta, $borrador);
        $data = $this->validar($request, false);
        $lugar = $esDuenio ? $borrador->empleado : $jefe;
        RequerimientoBorrador::guardar($borrador, $lugar, $data['tipo_requerimiento_id'] ?? null, $data['items'] ?? [], $esDuenio ? null : $jefe);

        return $this->show($request, $borrador->fresh());
    }

    /** El digitador borra lo suyo mientras siga por revisar. */
    public function destroy(Request $request, RequerimientoBorrador $borrador)
    {
        $cuenta = $this->cuenta($request);
        [$esDuenio] = $this->acceso($cuenta, $borrador);
        abort_unless($esDuenio, 403, 'Solo quien lo guardó puede borrarlo.');
        $n = RequerimientoBorrador::whereKey($borrador->id)->where('estado', RequerimientoBorrador::BORRADOR)->delete();
        abort_if($n === 0, 409, 'Ya fue enviado o descartado: no se puede borrar.');

        return response()->json(['ok' => true]);
    }

    /** El jefe lo descarta con motivo (el digitador lo ve). */
    public function descartar(Request $request, RequerimientoBorrador $borrador)
    {
        $cuenta = $this->cuenta($request);
        [, $jefe] = $this->acceso($cuenta, $borrador);
        abort_unless($jefe, 403, 'Solo el jefe de su área puede descartarlo.');
        $request->validate(['motivo' => ['nullable', 'string', 'max:300']]);
        $borrador->descartar($jefe, $request->input('motivo'));

        return $this->show($request, $borrador->fresh());
    }

    // ───────────────────────── Ayudas ─────────────────────────

    private function validar(Request $request, bool $nuevo): array
    {
        return $request->validate([
            'empleado_id' => [$nuevo ? 'required' : 'nullable', 'integer'],
            'tipo_requerimiento_id' => ['nullable', 'integer'],
            'items' => ['present', 'array', 'max:'.MisRequerimientosController::MAXIMO_ITEMS],
            'items.*' => ['array'],
        ], [
            'empleado_id.required' => 'Elige desde qué lugar haces el requerimiento.',
            'items.max' => 'Puede haber como máximo '.MisRequerimientosController::MAXIMO_ITEMS.' ítems.',
        ]);
    }

    /** [¿es suyo (lo guardó él)?, su lugar como jefe o null]; si no es ninguno, 404. */
    private function acceso(CuentaEmpleado $cuenta, RequerimientoBorrador $b): array
    {
        abort_unless($b->empresa_id === $cuenta->empresa_id, 404);
        $esDuenio = $cuenta->empleados()->whereKey($b->empleado_id)->exists();
        $jefe = $b->jefe($cuenta);
        abort_unless($esDuenio || $jefe, 404);

        return [$esDuenio, $jefe];
    }

    private function resumen(RequerimientoBorrador $b): array
    {
        $r = $b->requerimiento;

        return [
            'id' => $b->id,
            'empleado_id' => $b->empleado_id,
            'estado' => $b->estado,
            'estado_texto' => RequerimientoBorrador::ESTADOS[$b->estado] ?? $b->estado,
            'empleado_nombre' => $b->empleado_nombre,
            'area' => $b->area?->nombre,
            'proyecto' => $b->proyecto ? ['id' => $b->proyecto->id, 'codigo' => $b->proyecto->codigo, 'nombre' => $b->proyecto->nombre] : null,
            'tipo' => $b->tipoRequerimiento?->nombre,
            'items_count' => count($b->items ?? []),
            'requerimiento' => $r ? ['id' => $r->id, 'numero' => $r->numero, 'estado' => $r->estado] : null,
            'revisado_nombre' => $b->revisado_nombre,
            'revisado_en' => $b->revisado_en?->toIso8601String(),
            'motivo_descarte' => $b->motivo_descarte,
            'creado_en' => $b->created_at?->toIso8601String(),
            'actualizado_en' => $b->updated_at?->toIso8601String(),
        ];
    }

    private function cuenta(Request $request): CuentaEmpleado
    {
        $cuenta = $request->user();
        abort_unless($cuenta instanceof CuentaEmpleado, 403);

        return $cuenta;
    }
}
