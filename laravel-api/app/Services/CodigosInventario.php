<?php

namespace App\Services;

use App\Models\CodificacionAlmacen;
use App\Models\InventarioAlmacenItem;
use App\Models\MovimientoAlmacen;
use App\Models\SalidaRoboAlmacen;
use Illuminate\Support\Facades\DB;

/**
 * Los códigos de inventario de un almacén: los del inventario inicial
 * (filas vigentes), los de la codificación (vigentes) y los que llegaron
 * con su código por un movimiento entre almacenes y siguen ahí, y los de
 * material robado o extraviado (no se reusan). Un código
 * no se repite en el almacén.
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

        $traslados = DB::table('movimientos_almacen')->where('almacen_id', $almacenId)->whereIn('codigo_inventario', $codigos)
            ->groupBy('codigo_inventario')
            ->havingRaw("SUM(CASE WHEN tipo = 'entrada' THEN cantidad ELSE -cantidad END) > 0")
            ->havingRaw("BOOL_OR(tipo = 'entrada' AND origen IN (?, ?))", [MovimientoAlmacen::ORIGEN_TRASLADO, MovimientoAlmacen::ORIGEN_DEVOLUCION])
            ->pluck('codigo_inventario');

        // Lo robado o extraviado: su código no se vuelve a usar.
        $robados = SalidaRoboAlmacen::codigosRobados($almacenId, $codigos);

        return $inventario->merge($codificados)->merge($traslados)->merge($robados)->unique()->sort()->values()->all();
    }
}
