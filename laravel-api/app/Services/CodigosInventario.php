<?php

namespace App\Services;

use App\Models\CodificacionAlmacen;
use App\Models\InventarioAlmacenItem;

/**
 * Los códigos de inventario de un almacén: los del inventario inicial
 * (filas vigentes) y los de la codificación (vigentes). Un código no se
 * repite en el almacén entre los dos.
 */
class CodigosInventario
{
    /**
     * De estos códigos, los que ya se usan en el almacén.
     *
     * @param  array<int, ?string>  $codigos
     * @return array<int, string>
     */
    public static function usados(int $almacenId, array $codigos, ?int $salvoCodificacionId = null): array
    {
        $codigos = array_values(array_unique(array_filter(array_map(fn ($c) => $c === null ? null : mb_strtoupper(trim($c)), $codigos), fn ($c) => $c !== null && $c !== '')));
        if ($codigos === []) {
            return [];
        }
        $inventario = InventarioAlmacenItem::where('almacen_id', $almacenId)->where('vigente', true)->whereIn('codigo_inventario', $codigos)->pluck('codigo_inventario');
        $codificados = CodificacionAlmacen::where('almacen_id', $almacenId)->where('estado', CodificacionAlmacen::VIGENTE)->whereIn('codigo_inventario', $codigos)
            ->when($salvoCodificacionId, fn ($q) => $q->whereKeyNot($salvoCodificacionId))->pluck('codigo_inventario');

        return $inventario->merge($codificados)->unique()->sort()->values()->all();
    }
}
