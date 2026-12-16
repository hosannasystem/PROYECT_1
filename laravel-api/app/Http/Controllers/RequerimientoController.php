<?php

namespace App\Http\Controllers;

use App\Models\Area;
use App\Models\CuentaEmpleado;
use App\Models\Proyecto;
use App\Models\Requerimiento;
use App\Models\TipoRequerimiento;
use App\Models\User;
use App\Services\RequerimientoPdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Todos los requerimientos de la empresa (corporativos y de proyecto):
 * - el gerente (permiso requerimientos.ver) y Administración: ven y descargan;
 * - Logística: además los gestiona: Aprobado → En proceso → Atendido.
 */
class RequerimientoController extends Controller
{
    public function opciones(Request $request)
    {
        $empresaId = $this->actor($request)->empresa_id;

        return response()->json([
            'estados' => collect(Requerimiento::ESTADOS)->map(fn ($t, $v) => ['valor' => $v, 'texto' => $t])->values(),
            'tipos' => TipoRequerimiento::where('empresa_id', $empresaId)->orderBy('codigo')->get(['id', 'nombre']),
            'proyectos' => Proyecto::where('empresa_id', $empresaId)->orderBy('codigo')->get(['id', 'codigo', 'nombre']),
            'areas' => Area::where('empresa_id', $empresaId)->where('del_sistema', false)->orderBy('codigo')->get(['id', 'nombre', 'codigo', 'tipo']),
            'puede_gestionar' => $this->puedeGestionar($request),
        ]);
    }

    public function index(Request $request)
    {
        $actor = $this->actor($request);
        $request->validate([
            'estado' => ['nullable', Rule::in(array_keys(Requerimiento::ESTADOS))],
            'ambito' => ['nullable', 'in:corporativo,proyecto'],
            'proyecto_id' => ['nullable', 'integer'],
            'area_id' => ['nullable', 'integer'],
            'tipo_requerimiento_id' => ['nullable', 'integer'],
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d'],
            'buscar' => ['nullable', 'string', 'max:100'],
            'por_pagina' => ['nullable', 'integer', 'min:5', 'max:100'],
        ]);

        $base = $this->filtrar(Requerimiento::where('empresa_id', $actor->empresa_id), $request);

        // Cuántos hay en cada estado con los demás filtros (para las pestañas).
        $conteo = (clone $base)->select('estado', DB::raw('count(*) as total'))->groupBy('estado')->pluck('total', 'estado');

        $pagina = $base
            ->when($request->query('estado'), fn ($q, $e) => $q->where('estado', $e))
            ->with(['tipoRequerimiento:id,nombre', 'proyecto:id,codigo,nombre'])
            ->withCount('items')
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate((int) $request->query('por_pagina', 20));

        return response()->json($pagina->toArray() + ['conteo' => $conteo]);
    }

    public function show(Request $request, Requerimiento $requerimiento)
    {
        $this->verificarEmpresa($request, $requerimiento);

        return response()->json(['data' => $requerimiento->paraFormato() + ['puede_gestionar' => $this->puedeGestionar($request)]]);
    }

    public function pdf(Request $request, Requerimiento $requerimiento, RequerimientoPdf $pdf)
    {
        $this->verificarEmpresa($request, $requerimiento);

        return $pdf->generar($requerimiento);
    }

    /** Logística empieza a atenderlo (cotizar, comprar...). Solo desde Aprobado. */
    public function enProceso(Request $request, Requerimiento $requerimiento)
    {
        return $this->cambiar($request, $requerimiento, [Requerimiento::APROBADO], Requerimiento::EN_PROCESO, 'en_proceso_en', 'en_proceso_por');
    }

    /** Logística lo da por atendido. Desde Aprobado o En proceso. */
    public function atendido(Request $request, Requerimiento $requerimiento)
    {
        return $this->cambiar($request, $requerimiento, [Requerimiento::APROBADO, Requerimiento::EN_PROCESO], Requerimiento::ATENDIDO, 'atendido_en', 'atendido_por');
    }

    private function cambiar(Request $request, Requerimiento $req, array $desde, string $hacia, string $columnaFecha, string $columnaQuien)
    {
        $this->verificarEmpresa($request, $req);
        abort_unless($this->puedeGestionar($request), 403, 'Solo Logística cambia el estado de los requerimientos.');
        $empleado = $this->empleadoLogistica($request->user());

        $cambiados = Requerimiento::whereKey($req->id)->whereIn('estado', $desde)->update([
            'estado' => $hacia,
            $columnaFecha => now(),
            $columnaQuien => $empleado->id,
            'updated_at' => now(),
        ]);
        abort_if($cambiados === 0, 409, 'No se puede pasar a «'.Requerimiento::ESTADOS[$hacia].'» un requerimiento '
            .mb_strtolower(Requerimiento::ESTADOS[$req->fresh()->estado]).'.');

        return response()->json(['data' => $req->fresh()->paraFormato() + ['puede_gestionar' => true]]);
    }

    private function filtrar(Builder $q, Request $request): Builder
    {
        return $q
            ->when($request->query('ambito') === 'corporativo', fn ($q) => $q->whereNull('proyecto_id'))
            ->when($request->query('ambito') === 'proyecto', fn ($q) => $q->whereNotNull('proyecto_id'))
            ->when($request->query('proyecto_id'), fn ($q, $id) => $q->where('proyecto_id', $id))
            ->when($request->query('area_id'), fn ($q, $id) => $q->where('area_id', $id))
            ->when($request->query('tipo_requerimiento_id'), fn ($q, $id) => $q->where('tipo_requerimiento_id', $id))
            ->when($request->query('desde'), fn ($q, $f) => $q->whereDate('fecha', '>=', $f))
            ->when($request->query('hasta'), fn ($q, $f) => $q->whereDate('fecha', '<=', $f))
            ->when(trim((string) $request->query('buscar')), function ($q, $texto) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], mb_strtoupper($texto)).'%';
                $q->where(fn ($w) => $w
                    ->whereRaw("LPAD(correlativo::text, 4, '0') || '-' || LPAD(codigo_area::text, 4, '0') || '-' || anio LIKE ?", [$like])
                    ->orWhere('solicitante_nombre', 'like', $like)
                    ->orWhereHas('items', fn ($i) => $i->where('descripcion', 'like', $like)));
            });
    }

    /** Solo empleados cuya área tiene el módulo Logística. */
    private function puedeGestionar(Request $request): bool
    {
        $actor = $request->user();

        return $actor instanceof CuentaEmpleado && $actor->usaModulo('logistica');
    }

    /** El registro (lugar) de Logística con el que actúa. */
    private function empleadoLogistica(CuentaEmpleado $cuenta)
    {
        return $cuenta->empleadosActivos()->whereHas('area', fn ($q) => $q->whereJsonContains('modulos', 'logistica'))
            ->orderBy('id')->firstOrFail();
    }

    private function verificarEmpresa(Request $request, Requerimiento $req): void
    {
        abort_unless($req->empresa_id === $this->actor($request)->empresa_id, 404);
    }

    private function actor(Request $request): CuentaEmpleado|User
    {
        $actor = $request->user();
        abort_unless(($actor instanceof CuentaEmpleado || $actor instanceof User) && $actor->empresa_id !== null, 403);

        return $actor;
    }
}
