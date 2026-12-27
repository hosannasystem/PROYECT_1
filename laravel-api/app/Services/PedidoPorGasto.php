<?php

namespace App\Services;

use App\Models\Area;
use App\Models\Empleado;
use App\Models\Presupuesto;
use App\Models\PresupuestoGasto;
use App\Models\Proyecto;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Cargar un pedido a un gasto general: el residente y el administrador de
 * obra, a los de su obra y sus adicionales; el administrador corporativo
 * (que pide alimentación y hospedaje), a los de todas las obras. Aquí no hay
 * precios: el control por monto está en ControlGasto.
 */
class PedidoPorGasto
{
    private const AREAS_OBRA = [AccesoTareo::AREA_RESIDENTE, 'Administrador de obra'];

    public static function usa(Empleado $lugar): bool
    {
        return self::consulta($lugar)?->exists() ?? false;
    }

    /**
     * ¿Debe cargar cada ítem a una partida o a un gasto? Sí, si en su obra hay
     * a qué. El administrador corporativo también pide para la oficina: para él
     * solo es obligatorio en alimentación y hospedaje (tipos restringidos).
     */
    public static function obliga(Empleado $lugar, bool $restringido): bool
    {
        return ($restringido || ! self::esAdministradorCorporativo($lugar)) && (PedidoPorPartida::usa($lugar) || self::usa($lugar));
    }

    /** @return Collection<int, array<string, mixed>> */
    public static function gastos(Empleado $lugar): Collection
    {
        $gastos = self::consulta($lugar)?->with('presupuesto.proyecto:id,codigo,nombre,proyecto_padre_id')->orderBy('presupuesto_id')->orderBy('orden')->get() ?? collect();
        $grupos = PresupuestoGasto::whereIn('presupuesto_id', $gastos->pluck('presupuesto_id')->unique())->where('nivel', 1)->get()
            ->keyBy(fn (PresupuestoGasto $g) => $g->presupuesto_id.'|'.$g->item);

        // Cada obra seguida de sus adicionales.
        return $gastos->sortBy(fn (PresupuestoGasto $g) => [$g->presupuesto->proyecto->proyecto_padre_id ?? $g->presupuesto->proyecto->id, $g->presupuesto->proyecto->proyecto_padre_id !== null, $g->presupuesto_id, $g->orden])->values()
            ->map(fn (PresupuestoGasto $g) => $g->only(['id', 'item', 'descripcion', 'unidad', 'centro_costo']) + [
                'reembolsable' => $g->presupuesto->esTym() && Presupuesto::esReembolsable($g->unidad),
                'grupo' => $g->nivel > 1 ? $grupos->get($g->presupuesto_id.'|'.strtok($g->item, '.'))?->descripcion : null,
                'proyecto' => $g->presupuesto->proyecto->codigo,
                'proyecto_nombre' => $g->presupuesto->proyecto->nombre,
            ]);
    }

    /**
     * De esos ids, los que sí puede usar.
     *
     * @return Collection<int, int>
     */
    public static function validos(Empleado $lugar, Collection $ids): Collection
    {
        return $ids->isEmpty() ? collect() : (self::consulta($lugar)?->whereIn('id', $ids)->pluck('id') ?? collect());
    }

    public static function esAdministradorCorporativo(Empleado $lugar): bool
    {
        return $lugar->proyecto_id === null && $lugar->area?->tipo === Area::TIPO_CORPORATIVO && in_array('administracion', $lugar->area->modulos ?? [], true);
    }

    /** Residente o administrador de obra de un proyecto. */
    public static function esDeObra(Empleado $lugar): bool
    {
        return $lugar->proyecto_id !== null && $lugar->area?->tipo === Area::TIPO_PROYECTO && in_array($lugar->area->nombre, self::AREAS_OBRA, true);
    }

    /** Los que se pueden elegir: no son título, se compran y no se quitaron (cantidad en 0). */
    private static function consulta(Empleado $lugar): ?Builder
    {
        $corporativo = self::esAdministradorCorporativo($lugar);
        if (! $corporativo && ! self::esDeObra($lugar)) {
            return null;
        }

        return PresupuestoGasto::where('es_titulo', false)->where('se_compra', true)->where(fn ($q) => $q->whereNull('precio')->orWhere('parcial', '>', 0))
            ->whereHas('presupuesto', fn ($q) => $q->where('empresa_id', $lugar->empresa_id)
                ->when(! $corporativo, fn ($q) => $q->where(fn ($w) => $w->where('proyecto_id', $lugar->proyecto_id)
                    ->orWhereIn('proyecto_id', Proyecto::where('proyecto_padre_id', $lugar->proyecto_id)->select('id')))));
    }
}
