<?php

namespace App\Http\Controllers;

use App\Models\CuentaEmpleado;
use App\Models\Empleado;
use App\Models\Proyecto;
use App\Models\Requerimiento;
use App\Services\AlmacenesACargo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * «Requerimientos del proyecto» del almacenero (módulo Almacén, paso 1.2).
 *
 * Es la misma pantalla que «Ver estado de requerimientos» del gerente, pero:
 * - solo ve lo que le toca (AlmacenesACargo::alcanceRequerimientos): los de
 *   las áreas del proyecto de su almacén de obra, los corporativos si tiene
 *   el de sede central, y cualquiera que el logístico ya envió a uno de sus
 *   almacenes;
 * - solo ve, descarga el PDF y comenta (no gestiona nada); su comentario
 *   sale con el nombre de su área, ej. «ALMACENERO DE OBRA».
 */
class RequerimientoAlmacenController extends RequerimientoController
{
    /** Lo calculado en ESTE pedido (el controlador puede reutilizarse entre pedidos). */
    private array $cache = [];

    private ?Request $cacheDe = null;

    public function opciones(Request $request)
    {
        $respuesta = parent::opciones($request);

        return response()->json($respuesta->getData(true) + [
            'almacenes' => $this->misAlmacenes($request)->map(fn ($a) => [
                'id' => $a->id,
                'codigo' => $a->codigo,
                'nombre' => $a->nombre,
                'tipo' => $a->tipo,
                'proyecto' => $a->proyecto?->only(['id', 'codigo', 'nombre']),
            ])->values(),
        ]);
    }

    protected function alcance(Builder $q, Request $request): Builder
    {
        return AlmacenesACargo::alcanceRequerimientos($q, $this->misAlmacenes($request));
    }

    /** Solo los proyectos de los requerimientos que ve. */
    protected function proyectos(int $empresaId, Request $request)
    {
        return Proyecto::where('empresa_id', $empresaId)
            ->whereIn('id', $this->alcance(Requerimiento::where('empresa_id', $empresaId), $request)
                ->whereNotNull('proyecto_id')->select('proyecto_id'))
            ->orderBy('codigo')->get(['id', 'codigo', 'nombre']);
    }

    /** El almacenero comenta con su registro de responsable de almacén. */
    protected function autorComentario(Request $request): ?array
    {
        $responsables = $this->misAlmacenes($request)->pluck('responsable_id')->unique();
        $emp = $this->misEmpleados($request)->first(fn (Empleado $e) => $responsables->contains($e->id));

        return $emp instanceof Empleado
            ? ['empleado_id' => $emp->id, 'nombre' => mb_strtoupper($emp->nombre_completo), 'cargo' => mb_strtoupper($emp->area->nombre)]
            : null;
    }

    protected function sinPermisoComentar(): string
    {
        return 'Solo el responsable de un almacén comenta desde aquí.';
    }

    /** Desde esta pantalla nunca se gestiona (enviar a proveedores es de Logística). */
    protected function puedeGestionar(Request $request): bool
    {
        return false;
    }

    private function misEmpleados(Request $request): Collection
    {
        $cuenta = $request->user();
        abort_unless($cuenta instanceof CuentaEmpleado, 403);

        if ($this->cacheDe !== $request) {
            [$this->cacheDe, $this->cache] = [$request, []];
        }

        return $this->cache['empleados'] ??= AlmacenesACargo::empleados($cuenta);
    }

    private function misAlmacenes(Request $request): Collection
    {
        $empleados = $this->misEmpleados($request);

        return $this->cache['almacenes'] ??= AlmacenesACargo::almacenes($request->user(), $empleados);
    }
}
