<?php

namespace App\Services;

use App\Models\Area;
use App\Models\Empleado;
use App\Models\PresupuestoCorporativo;
use App\Models\PresupuestoCorporativoPartida;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cargar un pedido a una partida de un presupuesto corporativo aprobado: las
 * áreas de la oficina central y el gerente, cuando piden para la oficina (no
 * para una obra). Aquí no hay precios: solo cantidades. Es opcional, salvo
 * para el gerente, que para la oficina solo pide con presupuesto.
 */
class PedidoCorporativo
{
    public static function usa(Empleado $lugar): bool
    {
        return self::consulta($lugar)?->exists() ?? false;
    }

    /** Las que puede elegir, con lo presupuestado y lo ya pedido. @return Collection<int, array<string, mixed>> */
    public static function partidas(Empleado $lugar): Collection
    {
        $partidas = self::consulta($lugar)?->with(['grupo:id,nombre,orden', 'presupuesto', 'unidad:id,abreviatura'])->get() ?? collect();
        $pedidos = self::pedidos($partidas->pluck('id'));

        return $partidas->sortBy(fn ($p) => [-$p->presupuesto_corporativo_id, $p->grupo->orden, $p->orden])->values()->map(fn (PresupuestoCorporativoPartida $p) => [
            'id' => $p->id, 'item' => $p->item, 'descripcion' => $p->descripcion, 'grupo' => $p->grupo->nombre,
            'codigo' => $p->presupuesto->codigo, 'presupuesto' => $p->presupuesto->nombre,
            'cantidad' => $p->cantidad, 'unidad' => $p->unidad?->abreviatura, 'unidad_medida_id' => $p->unidad_medida_id,
            'pedido' => (float) ($pedidos[$p->id.'|'.$p->unidad_medida_id] ?? 0),
        ]);
    }

    /** De esos ids, los que sí puede elegir. @return Collection<int, int> */
    public static function validos(Empleado $lugar, Collection $ids): Collection
    {
        return $ids->isEmpty() ? collect() : (self::consulta($lugar)?->whereIn('id', $ids)->pluck('id') ?? collect());
    }

    /**
     * Al guardar (dentro de la transacción): los presupuestos siguen aprobados,
     * y en cuánto pasa cada ítem la cantidad presupuestada, si está en la misma unidad.
     */
    public static function anotar(array $items): array
    {
        $ids = collect($items)->pluck('corporativo_partida_id')->filter()->unique()->sort()->values();
        if ($ids->isEmpty()) {
            return $items;
        }
        $abiertos = PresupuestoCorporativo::whereIn('id', PresupuestoCorporativoPartida::whereIn('id', $ids)->select('presupuesto_corporativo_id'))->orderBy('id')->lockForUpdate()->get()
            ->where('estado', PresupuestoCorporativo::APROBADO)->pluck('id');
        $partidas = PresupuestoCorporativoPartida::whereIn('id', $ids)->get()->keyBy('id');
        $van = self::pedidos($ids)->all();
        foreach ($items as $i => &$x) {
            if (! ($id = $x['corporativo_partida_id'] ?? null)) {
                continue;
            }
            $p = $partidas->get($id);
            if (! $p || ! $abiertos->contains($p->presupuesto_corporativo_id)) {
                throw ValidationException::withMessages(["items.$i.cargo" => ['Ese presupuesto se está corrigiendo: todavía no se puede pedir con él.']]);
            }
            if ($p->unidad_medida_id !== $x['unidad_medida_id']) {
                continue;
            }
            $clave = $id.'|'.$p->unidad_medida_id;
            $van[$clave] = round(($van[$clave] ?? 0) + $x['cantidad'], 3);
            $pasa = round($van[$clave] - $p->cantidad, 3);
            if ($pasa > 0) {
                $x['corporativo_excede'] = min($pasa, $x['cantidad']);
            }
        }
        unset($x);

        return $items;
    }

    /** Las de esa lista que ya tienen requerimientos, también anulados: no se pueden quitar del presupuesto. @return Collection<int, int> */
    public static function usadas(iterable $ids): Collection
    {
        return DB::table('requerimiento_items')->whereIn('corporativo_partida_id', $ids)->distinct()->pluck('corporativo_partida_id');
    }

    /** Lo pedido que cuenta, por «partida|unidad». */
    private static function pedidos(Collection $ids): Collection
    {
        return DB::table('requerimiento_items as i')->join('requerimientos as r', 'r.id', '=', 'i.requerimiento_id')
            ->whereIn('i.corporativo_partida_id', $ids)->whereNotIn('r.estado', PedidoPorPartida::NO_CUENTAN)
            ->groupBy('i.corporativo_partida_id', 'i.unidad_medida_id')
            ->selectRaw("i.corporativo_partida_id || '|' || i.unidad_medida_id AS clave, SUM(i.cantidad) AS cantidad")->pluck('cantidad', 'clave');
    }

    private static function consulta(Empleado $lugar): ?Builder
    {
        if ($lugar->obraDelPedido() !== null || (! $lugar->gerente && $lugar->area?->tipo !== Area::TIPO_CORPORATIVO)) {
            return null;
        }

        return PresupuestoCorporativoPartida::whereNotNull('grupo_id')
            ->whereHas('presupuesto', fn ($q) => $q->where('empresa_id', $lugar->empresa_id)->where('estado', PresupuestoCorporativo::APROBADO));
    }
}
