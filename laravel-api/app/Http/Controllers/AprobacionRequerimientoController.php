<?php

namespace App\Http\Controllers;

use App\Models\CuentaEmpleado;
use App\Models\Requerimiento;
use App\Models\User;
use App\Services\AprobacionRequerimientos;
use App\Services\RequerimientoPdf;
use Illuminate\Http\Request;

/**
 * Bandeja «Por aprobar»: la usan el gerente (rutas /staff, permiso
 * requerimientos.aprobar) y los empleados (rutas /empleado). Cada uno ve
 * los requerimientos cuyo nivel actual le toca decidir (incluidos los
 * reemplazos vigentes) y los que ya decidió.
 */
class AprobacionRequerimientoController extends Controller
{
    public function __construct(private AprobacionRequerimientos $aprobaciones) {}

    /** Resumen para el menú: si le toca aprobar y cuántos pendientes tiene. */
    public function resumen(Request $request)
    {
        $actor = $this->actor($request);

        return response()->json([
            'es_aprobador' => $this->aprobaciones->esAprobador($actor) || $this->aprobaciones->pendientesPara($actor)->exists(),
            'pendientes' => $this->aprobaciones->pendientesPara($actor)->count(),
        ]);
    }

    /** ?vista=pendientes (por defecto) | decididos */
    public function index(Request $request)
    {
        $actor = $this->actor($request);
        $request->validate(['vista' => ['nullable', 'in:pendientes,decididos'], 'por_pagina' => ['nullable', 'integer', 'min:5', 'max:100']]);

        $consulta = $request->query('vista') === 'decididos'
            ? $this->aprobaciones->decididosPor($actor)->orderByDesc('updated_at')
            : $this->aprobaciones->pendientesPara($actor)->orderBy('created_at');

        $pagina = $consulta
            ->with(['tipoRequerimiento:id,nombre', 'proyecto:id,codigo,nombre', 'aprobaciones:id,requerimiento_id,nivel,estado,area_id', 'aprobaciones.area:id,nombre'])
            ->withCount('items')
            ->orderByDesc('id')
            ->paginate((int) $request->query('por_pagina', 20));

        return response()->json($pagina);
    }

    /** Lo abre quien puede decidirlo ahora o quien ya decidió algún nivel. */
    public function show(Request $request, Requerimiento $requerimiento)
    {
        $actor = $this->actor($request);
        $puede = $this->aprobaciones->comoDecide($requerimiento, $actor);
        $decidio = $this->aprobaciones->decididosPor($actor)->whereKey($requerimiento->id)->exists();
        abort_unless($puede || $decidio, 404);

        return response()->json(['data' => $requerimiento->paraFormato() + [
            'puedo_decidir' => (bool) $puede,
            'decido_en_reemplazo' => (bool) ($puede[1] ?? false),
        ]]);
    }

    public function pdf(Request $request, Requerimiento $requerimiento, RequerimientoPdf $pdf)
    {
        $actor = $this->actor($request);
        abort_unless($this->aprobaciones->comoDecide($requerimiento, $actor)
            || $this->aprobaciones->decididosPor($actor)->whereKey($requerimiento->id)->exists(), 404);

        return $pdf->generar($requerimiento);
    }

    public function aprobar(Request $request, Requerimiento $requerimiento)
    {
        $actor = $this->actor($request);
        abort_unless($requerimiento->empresa_id === $actor->empresa_id, 404);
        $req = $this->aprobaciones->aprobar($requerimiento, $actor);

        return response()->json(['data' => $req->paraFormato() + ['puedo_decidir' => false]]);
    }

    public function rechazar(Request $request, Requerimiento $requerimiento)
    {
        $actor = $this->actor($request);
        abort_unless($requerimiento->empresa_id === $actor->empresa_id, 404);
        $data = $request->validate(['motivo' => ['required', 'string', 'max:300']], [
            'motivo.required' => 'Escribe por qué lo rechazas.',
            'motivo.max' => 'El motivo puede tener como máximo 300 letras.',
        ]);
        $motivo = mb_strtoupper(preg_replace('/\s+/u', ' ', trim($data['motivo'])));
        abort_if($motivo === '', 422, 'Escribe por qué lo rechazas.');

        $req = $this->aprobaciones->rechazar($requerimiento, $actor, $motivo);

        return response()->json(['data' => $req->paraFormato() + ['puedo_decidir' => false]]);
    }

    private function actor(Request $request): CuentaEmpleado|User
    {
        $actor = $request->user();
        abort_unless(($actor instanceof CuentaEmpleado || $actor instanceof User) && $actor->empresa_id !== null, 403);

        return $actor;
    }
}
