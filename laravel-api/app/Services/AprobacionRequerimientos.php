<?php

namespace App\Services;

use App\Models\Area;
use App\Models\CuentaEmpleado;
use App\Models\FlujoAprobacionNivel;
use App\Models\ReemplazoAprobacion;
use App\Models\Requerimiento;
use App\Models\RequerimientoAprobacion;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Quién aprueba cada nivel de un requerimiento y qué pasa al decidir.
 *
 * El nivel pendiente (nivel_actual) pide un área:
 * - «Gerente general»: el gerente de la empresa (usuario staff);
 * - área de proyecto: un empleado activo de esa área EN EL MISMO proyecto;
 * - área corporativa: un empleado activo de esa área.
 * Además, quien tenga un reemplazo vigente hoy (hora de Perú) para esa
 * área (y ese proyecto, si es de proyecto). El titular también puede;
 * vale el primero que decide.
 *
 * El actor es una CuentaEmpleado (empleado) o un User (gerente).
 */
class AprobacionRequerimientos
{
    /**
     * Lo que el actor puede aprobar: lista de [area_id, proyecto_id|null
     * (null = cualquier proyecto), empleado que actúa, en_reemplazo].
     */
    public function permisos(CuentaEmpleado|User $actor): Collection
    {
        if ($actor instanceof User) {
            if (! $actor->esGerente() || $actor->empresa_id === null) {
                return collect();
            }
            $gerencia = Area::where('empresa_id', $actor->empresa_id)->where('del_sistema', true)
                ->where('nombre', Area::GERENTE_GENERAL)->value('id');

            return $gerencia ? collect([[$gerencia, null, null, false]]) : collect();
        }

        $empleados = $actor->empleadosActivos()->with('area:id,tipo,nombre,del_sistema')->get();
        $permisos = collect();
        foreach ($empleados as $e) {
            if ($e->area && ! $e->area->esGerencia()) {
                $permisos->push([$e->area_id, $e->area->tipo === Area::TIPO_PROYECTO ? $e->proyecto_id : null, $e, false]);
            }
        }
        $reemplazos = ReemplazoAprobacion::where('empresa_id', $actor->empresa_id)
            ->whereIn('empleado_id', $empleados->pluck('id'))->vigentes()->get();
        foreach ($reemplazos as $r) {
            $permisos->push([$r->area_id, $r->proyecto_id, $empleados->firstWhere('id', $r->empleado_id), true]);
        }

        return $permisos;
    }

    /** Requerimientos pendientes cuyo nivel actual puede decidir el actor. */
    public function pendientesPara(CuentaEmpleado|User $actor): Builder
    {
        $permisos = $this->permisos($actor);
        $empresaId = $actor->empresa_id;

        return Requerimiento::where('empresa_id', $empresaId)
            ->where('estado', Requerimiento::PENDIENTE)
            ->when($permisos->isEmpty(), fn ($q) => $q->whereRaw('1 = 0'))
            ->whereHas('aprobaciones', function ($q) use ($permisos) {
                $q->whereColumn('requerimiento_aprobaciones.nivel', 'requerimientos.nivel_actual')
                    ->where('requerimiento_aprobaciones.estado', RequerimientoAprobacion::PENDIENTE)
                    ->where(function ($w) use ($permisos) {
                        foreach ($permisos as [$areaId, $proyectoId]) {
                            $w->orWhere(function ($x) use ($areaId, $proyectoId) {
                                $x->where('requerimiento_aprobaciones.area_id', $areaId);
                                if ($proyectoId !== null) {
                                    $x->where('requerimientos.proyecto_id', $proyectoId);
                                }
                            });
                        }
                    });
            });
    }

    /**
     * ¿Puede el actor decidir HOY el nivel actual de este requerimiento?
     * Devuelve [empleado que actúa|null (gerente), en_reemplazo] o null.
     * Si es titular y también reemplazante, cuenta como titular.
     */
    public function comoDecide(Requerimiento $req, CuentaEmpleado|User $actor): ?array
    {
        if ($req->estado !== Requerimiento::PENDIENTE || $req->empresa_id !== $actor->empresa_id) {
            return null;
        }
        $nivel = $req->aprobaciones()->where('nivel', $req->nivel_actual)->first();
        if (! $nivel || $nivel->estado !== RequerimientoAprobacion::PENDIENTE) {
            return null;
        }
        $validos = $this->permisos($actor)->filter(fn ($p) => $p[0] === $nivel->area_id
            && ($p[1] === null || $p[1] === $req->proyecto_id));

        $elegido = $validos->firstWhere(3, false) ?? $validos->first();

        return $elegido ? [$elegido[2], $elegido[3]] : null;
    }

    /** Aprueba el nivel actual; si era el último, el requerimiento queda Aprobado. */
    public function aprobar(Requerimiento $req, CuentaEmpleado|User $actor): Requerimiento
    {
        return $this->decidir($req, $actor, RequerimientoAprobacion::APROBADO, null);
    }

    /** Rechaza el nivel actual: el requerimiento queda Rechazado (con motivo). */
    public function rechazar(Requerimiento $req, CuentaEmpleado|User $actor, string $motivo): Requerimiento
    {
        return $this->decidir($req, $actor, RequerimientoAprobacion::RECHAZADO, $motivo);
    }

    private function decidir(Requerimiento $req, CuentaEmpleado|User $actor, string $decision, ?string $motivo): Requerimiento
    {
        return DB::transaction(function () use ($req, $actor, $decision, $motivo) {
            // Bloquea el requerimiento: si titular y reemplazante deciden a la vez, vale el primero.
            $req = Requerimiento::whereKey($req->id)->lockForUpdate()->firstOrFail();
            if ($req->estado !== Requerimiento::PENDIENTE) {
                throw new HttpException(409, 'Este requerimiento ya no está pendiente de aprobación (ahora: '
                    .mb_strtolower(Requerimiento::ESTADOS[$req->estado] ?? $req->estado).').');
            }
            $como = $this->comoDecide($req, $actor);
            if (! $como) {
                throw new HttpException(403, 'Este nivel de aprobación no te corresponde (o ya lo decidió otra persona).');
            }
            [$empleado, $enReemplazo] = $como;

            $nivel = $req->aprobaciones()->where('nivel', $req->nivel_actual)->firstOrFail();
            $nivel->forceFill([
                'estado' => $decision,
                'empleado_id' => $empleado?->id,
                'user_id' => $actor instanceof User ? $actor->id : null,
                'nombre' => mb_strtoupper($empleado?->nombre_completo ?? $actor->name),
                'cargo' => $empleado ? $empleado->area?->nombre : Area::GERENTE_GENERAL,
                'en_reemplazo' => $enReemplazo,
                'motivo' => $motivo,
                'decidido_en' => now(),
            ])->save();

            $siguiente = $req->aprobaciones()->where('nivel', '>', $req->nivel_actual)->min('nivel');
            if ($decision === RequerimientoAprobacion::RECHAZADO) {
                $req->forceFill(['estado' => Requerimiento::RECHAZADO, 'nivel_actual' => null]);
            } elseif ($siguiente) {
                $req->forceFill(['nivel_actual' => (int) $siguiente]);
            } else {
                $req->forceFill(['estado' => Requerimiento::APROBADO, 'nivel_actual' => null, 'aprobado_en' => now()]);
            }
            $req->save();

            return $req;
        });
    }

    /** Requerimientos en los que el actor ya decidió algún nivel. */
    public function decididosPor(CuentaEmpleado|User $actor): Builder
    {
        return Requerimiento::where('empresa_id', $actor->empresa_id)
            ->whereHas('aprobaciones', function ($q) use ($actor) {
                $q->where('estado', '!=', RequerimientoAprobacion::PENDIENTE);
                $actor instanceof User
                    ? $q->where('user_id', $actor->id)
                    : $q->whereIn('empleado_id', $actor->empleados()->pluck('id'));
            });
    }

    /**
     * ¿Le toca (o le puede tocar) aprobar alguna vez? Para mostrarle o no
     * la bandeja: su área está en algún flujo, o tiene un reemplazo que no
     * terminó.
     */
    public function esAprobador(CuentaEmpleado|User $actor): bool
    {
        if ($actor instanceof User) {
            return $actor->esGerente();
        }
        $empleados = $actor->empleadosActivos()->get(['id', 'area_id']);
        $hoy = now(Requerimiento::ZONA)->toDateString();

        return FlujoAprobacionNivel::whereIn('area_id', $empleados->pluck('area_id'))->exists()
            || ReemplazoAprobacion::whereIn('empleado_id', $empleados->pluck('id'))->whereDate('hasta', '>=', $hoy)->exists();
    }
}
