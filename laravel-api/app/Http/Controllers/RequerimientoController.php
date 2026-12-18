<?php

namespace App\Http\Controllers;

use App\Models\Area;
use App\Models\CuentaEmpleado;
use App\Models\Proyecto;
use App\Models\Empleado;
use App\Models\Requerimiento;
use App\Models\RequerimientoComentario;
use App\Models\TipoRequerimiento;
use App\Models\User;
use App\Services\AprobacionPrecios;
use App\Services\RequerimientoPdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Todos los requerimientos de la empresa (corporativos y de proyecto):
 * - el gerente (permiso requerimientos.ver) y Administración: ven y descargan;
 * - el gerente y el administrador corporativo además comentan («Ver estado
 *   de requerimientos», Bloque E1): el logístico ve los comentarios;
 * - Logística: además los envía a proveedores (EnvioRequerimientoController);
 *   el seguimiento lo calcula el sistema (SeguimientoRequerimiento).
 */
class RequerimientoController extends Controller
{
    public function opciones(Request $request)
    {
        $empresaId = $this->actor($request)->empresa_id;

        return response()->json([
            'estados' => collect(Requerimiento::ESTADOS)->map(fn ($t, $v) => ['valor' => $v, 'texto' => $t])->values(),
            'tipos' => TipoRequerimiento::where('empresa_id', $empresaId)->orderBy('codigo')->get(['id', 'nombre']),
            'proyectos' => $this->proyectos($empresaId, $request),
            'areas' => Area::where('empresa_id', $empresaId)->where('del_sistema', false)->orderBy('codigo')->get(['id', 'nombre', 'codigo', 'tipo']),
            'puede_gestionar' => $this->puedeGestionar($request),
            'puede_comentar' => $this->autorComentario($request) !== null,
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

        $base = $this->filtrar($this->alcance(Requerimiento::where('empresa_id', $actor->empresa_id), $request), $request);

        // Cuántos hay en cada estado con los demás filtros (para las pestañas).
        $conteo = (clone $base)->select('estado', DB::raw('count(*) as total'))->groupBy('estado')->pluck('total', 'estado');

        $pagina = $base
            ->when($request->query('estado'), fn ($q, $e) => $q->where('estado', $e))
            ->with(['tipoRequerimiento:id,nombre', 'proyecto:id,codigo,nombre'])
            ->withCount(['items', 'comentarios'])
            ->conAvance()->conAlmacen()
            // Lo que observaron los proveedores (productos vigentes observados).
            ->addSelect(['comentario_proveedor' => DB::table('requerimiento_item_asignaciones as a')
                ->join('requerimiento_items as i', 'i.id', '=', 'a.requerimiento_item_id')
                ->whereColumn('i.requerimiento_id', 'requerimientos.id')->where('a.estado', 'observado')
                ->selectRaw("string_agg(DISTINCT a.comentario, ' / ')"),
                // El último comentario del gerente o del administrador corporativo.
                'ultimo_comentario' => RequerimientoComentario::whereColumn('requerimiento_id', 'requerimientos.id')
                    ->orderByDesc('id')->limit(1)->selectRaw("cargo || ': ' || texto"),
            ])
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate((int) $request->query('por_pagina', 20));

        return response()->json($pagina->toArray() + ['conteo' => $conteo]);
    }

    public function show(Request $request, Requerimiento $requerimiento)
    {
        $this->verificarEmpresa($request, $requerimiento);

        return response()->json(['data' => $requerimiento->paraFormato() + [
            'puede_gestionar' => $this->puedeGestionar($request),
            'puede_comentar' => $this->autorComentario($request) !== null,
            'comentarios' => $this->comentarios($requerimiento),
            'seguimiento_proveedores' => $requerimiento->seguimientoProveedores(),
        ]]);
    }

    /** Comentario del gerente o del administrador corporativo (pueden ser varios). */
    public function comentar(Request $request, Requerimiento $requerimiento)
    {
        $this->verificarEmpresa($request, $requerimiento);
        $autor = $this->autorComentario($request);
        abort_if($autor === null, 403, $this->sinPermisoComentar());
        abort_if($requerimiento->estado === Requerimiento::ANULADO, 409, 'El requerimiento está anulado: ya no se comenta.');
        $request->merge(['texto' => mb_strtoupper(trim(preg_replace('/\s+/u', ' ', (string) $request->input('texto'))))]);
        $data = $request->validate(['texto' => ['required', 'string', 'max:500']], [
            'texto.required' => 'Escribe el comentario.',
            'texto.max' => 'El comentario puede tener hasta 500 letras.',
        ]);

        $c = new RequerimientoComentario;
        $c->forceFill($autor + ['requerimiento_id' => $requerimiento->id, 'texto' => $data['texto']])->save();

        return response()->json([
            'message' => 'Comentario guardado. Logística lo verá en el requerimiento.',
            'comentarios' => $this->comentarios($requerimiento),
        ], 201);
    }

    private function comentarios(Requerimiento $req): array
    {
        return RequerimientoComentario::where('requerimiento_id', $req->id)->orderBy('id')
            ->get(['id', 'nombre', 'cargo', 'texto', 'created_at'])->toArray();
    }

    /**
     * Quién comenta: el gerente (usuario staff) o un empleado de un área
     * corporativa con el módulo Administración (administrador corporativo;
     * el administrador de obra no). Null si no puede.
     */
    protected function autorComentario(Request $request): ?array
    {
        $actor = $request->user();
        if ($actor instanceof User) {
            return $actor->esGerente() && $actor->empresa_id
                ? ['user_id' => $actor->id, 'nombre' => mb_strtoupper($actor->name), 'cargo' => 'GERENTE GENERAL']
                : null;
        }
        if ($actor instanceof CuentaEmpleado) {
            // La misma regla que la aprobación de precios.
            $emp = AprobacionPrecios::administradoresCorporativos($actor->empresa_id)
                ->where('cuenta_empleado_id', $actor->id)->with('area:id,nombre')->orderBy('id')->first();

            return $emp instanceof Empleado
                ? ['empleado_id' => $emp->id, 'nombre' => mb_strtoupper($emp->nombre_completo), 'cargo' => mb_strtoupper($emp->area->nombre)]
                : null;
        }

        return null;
    }

    public function pdf(Request $request, Requerimiento $requerimiento, RequerimientoPdf $pdf)
    {
        $this->verificarEmpresa($request, $requerimiento);

        return $pdf->generar($requerimiento);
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
    protected function puedeGestionar(Request $request): bool
    {
        $actor = $request->user();

        return $actor instanceof CuentaEmpleado && $actor->usaModulo('logistica');
    }

    /** De mi empresa y dentro de lo que me toca ver; si no, 404. */
    protected function verificarEmpresa(Request $request, Requerimiento $req): void
    {
        abort_unless($req->empresa_id === $this->actor($request)->empresa_id, 404);
        abort_unless($this->alcance(Requerimiento::whereKey($req->id), $request)->exists(), 404);
    }

    /** Proyectos para el filtro: aquí, todos los de la empresa. */
    protected function proyectos(int $empresaId, Request $request)
    {
        return Proyecto::where('empresa_id', $empresaId)->orderBy('codigo')->get(['id', 'codigo', 'nombre']);
    }

    /** Qué requerimientos de la empresa ve el actor: aquí, todos. */
    protected function alcance(Builder $q, Request $request): Builder
    {
        return $q;
    }

    protected function sinPermisoComentar(): string
    {
        return 'Solo el gerente y el administrador corporativo comentan los requerimientos.';
    }

    protected function actor(Request $request): CuentaEmpleado|User
    {
        $actor = $request->user();
        abort_unless(($actor instanceof CuentaEmpleado || $actor instanceof User) && $actor->empresa_id !== null, 403);

        return $actor;
    }
}
