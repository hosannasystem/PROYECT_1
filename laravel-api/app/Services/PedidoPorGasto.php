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
 * precios: el control por monto está en ControlGasto. El gerente puede cerrar
 * grupos o dejarlos para administración (QuienPide).
 */
class PedidoPorGasto
{
    public const AREAS_OBRA = [AccesoTareo::AREA_RESIDENTE, 'Administrador de obra'];

    public static function usa(Empleado $lugar): bool
    {
        return self::consulta($lugar)?->exists() ?? false;
    }

    /** ¿Le tocaría, aunque el gerente se lo haya cerrado? Entonces sigue obligado a decir a qué carga. */
    public static function leToca(Empleado $lugar): bool
    {
        return self::usa($lugar) || (self::consulta($lugar, true, false)?->exists() ?? false);
    }

    /**
     * ¿Debe cargar cada ítem a una partida o a un gasto? Sí, si en su obra hay
     * a qué: las demás áreas, desde que tienen centros de costo adicionales
     * que pueden usar. El administrador corporativo también pide para la oficina: para él
     * solo es obligatorio en lo que pide para una obra y en alimentación y
     * hospedaje (tipos restringidos).
     */
    public static function obliga(Empleado $lugar, bool $restringido): bool
    {
        return $lugar->gerente || ! self::pideParaOficina($lugar, $restringido) && (PedidoPorPartida::leToca($lugar) || self::leToca($lugar) || CentrosAdicionales::hay($lugar));
    }

    /**
     * Si debería cargar a un presupuesto, pero los suyos siguen en borrador: el
     * aviso con que se le impide enviar. Null si puede pedir. Basta un
     * presupuesto conforme (la obra o un adicional): elegirá de ese.
     */
    public static function sinConformidad(Empleado $lugar, bool $restringido): ?string
    {
        if (self::pideParaOficina($lugar, $restringido) || self::obliga($lugar, $restringido)) {
            return null;
        }
        $ids = PedidoPorPartida::enBorrador($lugar)->merge(self::consulta($lugar, false)?->distinct()->pluck('presupuesto_id') ?? collect())->unique();

        return $ids->isEmpty() ? null : Presupuesto::avisoBorrador(Proyecto::whereIn('id', Presupuesto::whereIn('id', $ids)->select('proyecto_id'))->orderBy('codigo')->pluck('codigo'));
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

    /** Los que le tocarían y el gerente cerró o dejó para otros. */
    public static function cerrados(Empleado $lugar): array
    {
        return QuienPide::cerradas(self::consulta($lugar, true, false), self::consulta($lugar)?->pluck('id') ?? collect(), QuienPide::GASTO);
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

    /** Elige para qué obra pide: el administrador corporativo y el gerente. */
    public static function eligeObra(Empleado $lugar): bool
    {
        return $lugar->gerente || self::esAdministradorCorporativo($lugar);
    }

    public static function esAdministradorCorporativo(Empleado $lugar): bool
    {
        return $lugar->proyecto_id === null && $lugar->area?->tipo === Area::TIPO_CORPORATIVO && in_array('administracion', $lugar->area->modulos ?? [], true);
    }

    private static function pideParaOficina(Empleado $lugar, bool $restringido): bool
    {
        return ! $restringido && $lugar->paraProyectoId === null && self::esAdministradorCorporativo($lugar);
    }

    /** Residente o administrador de obra de un proyecto. */
    public static function esDeObra(Empleado $lugar): bool
    {
        return $lugar->proyecto_id !== null && $lugar->area?->tipo === Area::TIPO_PROYECTO && in_array($lugar->area->nombre, self::AREAS_OBRA, true);
    }

    /** Los que se pueden elegir (de gastos generales conformes; con $conformes = false, de los que siguen en borrador): no son título, se compran y no se quitaron (cantidad en 0). Con $configurado = false, sin mirar lo que cerró el gerente. */
    private static function consulta(Empleado $lugar, bool $conformes = true, bool $configurado = true): ?Builder
    {
        $siempre = self::esAdministradorCorporativo($lugar) || self::esDeObra($lugar);
        if (! $siempre && ! ($configurado && QuienPide::suyas($lugar))) {
            return null;
        }

        return PresupuestoGasto::where('es_titulo', false)->where('se_compra', true)->where(fn ($q) => $q->whereNull('precio')->orWhere('parcial', '>', 0))
            ->whereHas('presupuesto', fn ($q) => $q->where('empresa_id', $lugar->empresa_id)->whereNull('gastos_fijados_en', 'and', $conformes)
                ->when($lugar->obraDelPedido(), fn ($q, $obra) => $q->where(fn ($w) => $w->where('proyecto_id', $obra)
                    ->orWhereIn('proyecto_id', Proyecto::where('proyecto_padre_id', $obra)->select('id')))))
            ->when($configurado, fn ($q) => QuienPide::filtrar($q, $lugar, QuienPide::GASTO, $siempre ? fn ($x) => $x : null));
    }
}
