<?php

namespace App\Http\Controllers;

use App\Models\CuentaEmpleado;
use App\Models\FaseProyecto;
use App\Models\FichaTrabajador;
use App\Models\Proyecto;
use App\Models\Requerimiento;
use App\Models\RequerimientoPersonal;
use App\Models\RrhhCargo;
use App\Models\User;
use App\Services\ReporteListadoPdf;
use App\Services\RequerimientosPersonal;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

/**
 * «Requerimientos de personal», la misma pantalla para los empleados que
 * piden (/empleado) y el gerente (/staff). Quién puede qué:
 * App\Services\RequerimientosPersonal.
 */
class RequerimientoPersonalController extends Controller
{
    public function opciones(Request $request)
    {
        $actor = $this->actor($request);
        $lugares = RequerimientosPersonal::lugares($actor);

        return response()->json([
            'lugares' => $lugares,
            'proyectos' => $lugares->contains('elige', true)
                ? Proyecto::where('empresa_id', $actor->empresa_id)->where('estado', '<>', 'terminado')->orderBy('codigo')->get(['id', 'codigo', 'nombre'])->map->only(['id', 'codigo', 'nombre']) : [],
            'cargos' => RrhhCargo::where('empresa_id', $actor->empresa_id)->where('activo', true)->orderBy('orden')->pluck('nombre'),
            'regimenes' => collect(FichaTrabajador::REGIMENES)->map(fn ($t, $v) => ['valor' => $v, 'texto' => $t])->values(),
            'fases' => FaseProyecto::where('empresa_id', $actor->empresa_id)->where('activo', true)->orderBy('codigo')->get(['id', 'nombre', 'codigo']),
            'estados' => collect(RequerimientoPersonal::ESTADOS)->map(fn ($t, $v) => ['valor' => $v, 'texto' => $t])->values(),
            'hoy' => now(Requerimiento::ZONA)->toDateString(),
            'maximo_items' => RequerimientosPersonal::MAXIMO_ITEMS,
            'aprueba' => RequerimientosPersonal::aprueba($actor) !== null,
        ]);
    }

    /** Cuántos esperan su aprobación (para el número del menú). */
    public function resumen(Request $request)
    {
        return response()->json(['total' => RequerimientosPersonal::pendientes($this->actor($request))]);
    }

    public function index(Request $request)
    {
        $actor = $this->actor($request);
        $request->validate(['estado' => ['nullable', 'string', 'max:20'], 'por_pagina' => ['nullable', 'integer', 'min:5', 'max:100']]);

        return response()->json(RequerimientosPersonal::visibles($actor)
            ->when($request->query('estado'), fn ($q, $e) => $q->where('estado', $e))
            ->with(['proyecto:id,codigo,nombre', 'items'])
            ->orderByRaw("estado = 'pendiente' DESC")->orderByDesc('id')
            ->paginate((int) $request->query('por_pagina', 20)));
    }

    public function store(Request $request)
    {
        $actor = $this->actor($request);
        $d = $request->validate([
            'empleado_id' => ['required', 'integer'],
            'proyecto_id' => ['nullable', 'integer'],
            'items' => ['required', 'array', 'min:1', 'max:'.RequerimientosPersonal::MAXIMO_ITEMS],
            'items.*' => ['array'],
        ], ['items.*' => 'Agrega al menos un puesto (máximo '.RequerimientosPersonal::MAXIMO_ITEMS.').']);

        return response()->json(['data' => $this->formato(RequerimientosPersonal::crear($actor, $d), $actor)], 201);
    }

    public function show(Request $request, int $id)
    {
        $actor = $this->actor($request);

        return response()->json(['data' => $this->formato($this->buscar($actor, $id), $actor)]);
    }

    public function pdf(Request $request, int $id)
    {
        $r = $this->buscar($this->actor($request), $id)->load(['empresa', 'proyecto', 'items.fase']);
        $hora = fn ($t) => $t?->copy()->setTimezone(Requerimiento::ZONA);

        return Pdf::loadView('documentos.requerimiento_personal', [
            'r' => $r, 'empresa' => $r->empresa, 'logo' => ReporteListadoPdf::logoEnLinea($r->empresa),
            'solicitado' => $hora($r->created_at), 'decidido' => $hora($r->decidido_en), 'anulado' => $hora($r->anulado_en),
            'impreso' => now(Requerimiento::ZONA)->format('d/m/Y H:i'),
        ])->setPaper('a4', 'landscape')->setOption('isFontSubsettingEnabled', true)->stream("requerimiento-personal-{$r->numero}.pdf");
    }

    public function aprobar(Request $request, int $id)
    {
        $actor = $this->actor($request);

        return response()->json(['data' => $this->formato(RequerimientosPersonal::decidir($this->buscar($actor, $id), $actor, true), $actor)]);
    }

    public function rechazar(Request $request, int $id)
    {
        $actor = $this->actor($request);
        $request->validate(['motivo' => ['nullable', 'string']]);

        return response()->json(['data' => $this->formato(RequerimientosPersonal::decidir($this->buscar($actor, $id), $actor, false, $request->input('motivo')), $actor)]);
    }

    public function anular(Request $request, int $id)
    {
        $actor = $this->actor($request);
        $request->validate(['motivo' => ['nullable', 'string']]);

        return response()->json(['data' => $this->formato(RequerimientosPersonal::anular($this->buscar($actor, $id), $actor, $request->input('motivo')), $actor)]);
    }

    private function buscar(CuentaEmpleado|User $actor, int $id): RequerimientoPersonal
    {
        return RequerimientosPersonal::visibles($actor)->findOrFail($id);
    }

    private function formato(RequerimientoPersonal $r, CuentaEmpleado|User $actor): array
    {
        return $r->load(['proyecto:id,codigo,nombre', 'items.fase:id,codigo,nombre', 'empresa:id,razon_social,ruc,direccion,correo,telefono'])->toArray() + [
            'puedo_decidir' => $r->estado === RequerimientoPersonal::PENDIENTE && RequerimientosPersonal::aprueba($actor) !== null,
            'puedo_anular' => RequerimientosPersonal::puedeAnular($r, $actor),
        ];
    }

    private function actor(Request $request): CuentaEmpleado|User
    {
        $actor = $request->user();
        abort_unless(($actor instanceof CuentaEmpleado || $actor instanceof User) && $actor->empresa_id !== null && RequerimientosPersonal::entra($actor),
            403, 'Los requerimientos de personal son del residente, los administradores y el gerente.');

        return $actor;
    }
}
