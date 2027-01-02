<?php

namespace App\Http\Controllers;

use App\Models\CuentaEmpleado;
use App\Models\PresupuestoCorporativo;
use App\Models\Requerimiento;
use App\Models\UnidadMedida;
use App\Models\User;
use App\Services\ControlCorporativo;
use App\Services\PedidoCorporativo;
use App\Services\PresupuestoCorporativoExcel;
use App\Services\PresupuestosCorporativos;
use App\Services\ReporteListadoPdf;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

/** «Presupuestos corporativos» del gerente (/staff) y del administrador corporativo (/empleado). Reglas: App\Services\PresupuestosCorporativos. */
class PresupuestoCorporativoController extends Controller
{
    public function index(Request $request)
    {
        $actor = $this->actor($request);

        $todos = PresupuestoCorporativo::where('empresa_id', $actor->empresa_id)->orderByRaw("estado = 'por_aprobar' DESC")->orderByDesc('id')->get();
        $control = ControlCorporativo::resumen($todos);

        return response()->json([
            'data' => $todos->map(fn ($p) => $p->only(['id', 'codigo', 'nombre', 'estado', 'estado_texto', 'total', 'creado_nombre', 'creado_cargo', 'aprobado_nombre', 'aprobado_en', 'observacion', 'created_at'])
                    + ['puedo_editar' => PresupuestosCorporativos::puedeEditar($p, $actor), 'control' => $control[$p->id]]),
            'crea' => PresupuestosCorporativos::crea($actor),
            'unidades' => UnidadMedida::where('empresa_id', $actor->empresa_id)->where('activo', true)->orderBy('nombre')->get(['id', 'nombre', 'abreviatura']),
        ]);
    }

    /** Cuántos esperan su aprobación (para el número del menú). */
    public function resumen(Request $request)
    {
        return response()->json(['total' => PresupuestosCorporativos::pendientes($this->actor($request))]);
    }

    public function show(Request $request, int $id)
    {
        $actor = $this->actor($request);

        return $this->respuesta($this->buscar($actor, $id), $actor);
    }

    /** Lo presupuestado, lo gastado, lo que está en trámite y el saldo, con sus compras. */
    public function control(Request $request, int $id)
    {
        return response()->json(ControlCorporativo::de($this->buscar($this->actor($request), $id)));
    }

    public function store(Request $request)
    {
        $actor = $this->actor($request);

        return $this->respuesta(PresupuestosCorporativos::guardar($actor, null, $this->datos($request), $request->boolean('cerrar')), $actor, 201);
    }

    public function update(Request $request, int $id)
    {
        $actor = $this->actor($request);

        return $this->respuesta(PresupuestosCorporativos::guardar($actor, $this->buscar($actor, $id), $this->datos($request, true), $request->boolean('cerrar')), $actor);
    }

    public function aprobar(Request $request, int $id)
    {
        $actor = $this->actor($request);

        return $this->respuesta(PresupuestosCorporativos::decidir($this->buscar($actor, $id), $actor, $this->version($request), true), $actor);
    }

    public function devolver(Request $request, int $id)
    {
        $actor = $this->actor($request);

        return $this->respuesta(PresupuestosCorporativos::decidir($this->buscar($actor, $id), $actor, $this->version($request), false, $request->input('motivo')), $actor);
    }

    public function reabrir(Request $request, int $id)
    {
        $actor = $this->actor($request);

        return $this->respuesta(PresupuestosCorporativos::reabrir($this->buscar($actor, $id), $actor, $this->version($request), $request->input('motivo')), $actor);
    }

    public function destroy(Request $request, int $id)
    {
        $actor = $this->actor($request);
        PresupuestosCorporativos::eliminar($this->buscar($actor, $id), $actor);

        return response()->json(['message' => 'Presupuesto eliminado.']);
    }

    public function excel(Request $request, int $id)
    {
        return PresupuestoCorporativoExcel::descargar($this->buscar($this->actor($request), $id)->load('grupos.partidas.unidad'));
    }

    public function pdf(Request $request, int $id)
    {
        $p = $this->buscar($this->actor($request), $id)->load(['empresa', 'grupos.partidas.unidad']);

        return Pdf::loadView('documentos.presupuesto_corporativo', [
            'p' => $p, 'empresa' => $p->empresa, 'logo' => ReporteListadoPdf::logoEnLinea($p->empresa),
            'creado' => $p->created_at->setTimezone(Requerimiento::ZONA), 'aprobado' => $p->aprobado_en?->setTimezone(Requerimiento::ZONA),
            'impreso' => now(Requerimiento::ZONA)->format('d/m/Y H:i'),
        ])->setPaper('a4')->setOption('isFontSubsettingEnabled', true)->stream("presupuesto-{$p->codigo}.pdf");
    }

    private function datos(Request $request, bool $version = false): array
    {
        return $request->validate([
            'codigo' => ['required', 'string', 'max:20', 'regex:/^\s*[A-Za-z0-9][A-Za-z0-9\- ]*$/'],
            'nombre' => ['required', 'string', 'max:200'],
            'version' => [$version ? 'required' : 'nullable', 'integer'],
            'grupos' => ['nullable', 'array', 'max:'.PresupuestosCorporativos::MAXIMO],
            'grupos.*' => ['array'],
            'cerrar' => ['nullable', 'boolean'],
        ], ['codigo.required' => 'Escribe el código (ejemplo: AD001).', 'codigo.max' => 'El código puede tener hasta 20 letras.', 'codigo.*' => 'El código solo lleva letras, números y guiones (ejemplo: AD001).',
            'nombre.required' => 'Escribe el nombre del gasto.', 'nombre.max' => 'El nombre puede tener hasta 200 letras.']);
    }

    private function version(Request $request): int
    {
        return (int) $request->validate(['version' => ['required', 'integer'], 'motivo' => ['nullable', 'string']])['version'];
    }

    private function buscar(CuentaEmpleado|User $actor, int $id): PresupuestoCorporativo
    {
        return PresupuestoCorporativo::where('empresa_id', $actor->empresa_id)->findOrFail($id);
    }

    private function respuesta(PresupuestoCorporativo $p, CuentaEmpleado|User $actor, int $codigo = 200)
    {
        $p->load('grupos.partidas.unidad:id,nombre,abreviatura');

        return response()->json(['data' => $p->toArray() + [
            // Las partidas que ya tienen requerimientos no se quitan.
            'usadas' => PedidoCorporativo::usadas($p->grupos->flatMap->partidas->pluck('id')),
            'puedo_editar' => PresupuestosCorporativos::puedeEditar($p, $actor),
            'puedo_eliminar' => PresupuestosCorporativos::puedeEliminar($p, $actor),
            'puedo_decidir' => $p->estado === PresupuestoCorporativo::POR_APROBAR && PresupuestosCorporativos::aprueba($actor),
            'puedo_reabrir' => $p->estado === PresupuestoCorporativo::APROBADO && $actor instanceof User && $actor->esGerente(),
        ]], $codigo);
    }

    private function actor(Request $request): CuentaEmpleado|User
    {
        $actor = $request->user();
        abort_unless(($actor instanceof CuentaEmpleado || $actor instanceof User) && $actor->empresa_id !== null && PresupuestosCorporativos::entra($actor),
            403, 'Los presupuestos corporativos son del gerente y del administrador corporativo.');

        return $actor;
    }
}
