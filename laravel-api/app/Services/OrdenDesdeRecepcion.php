<?php

namespace App\Services;

use App\Models\EnvioAlmacen;
use App\Models\EnvioAlmacenItem;
use App\Models\Orden;
use App\Models\Proveedor;
use App\Models\Requerimiento;
use App\Models\RequerimientoItemAsignacion as Asignacion;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Orden con lo que el almacén recibió conforme, una por guía (requerimientos
 * con la orden «después de recibir»). Lo observado o que sigue en camino no
 * entra: cuando quede conforme, vuelve a salir en «Por generar». Si
 * Logística cierra el faltante, entra la cantidad que aceptó.
 */
class OrdenDesdeRecepcion
{
    /** Productos conformes de una guía que no están en una orden vigente (o están en la orden $ordenId). */
    private static function libres($q, ?int $ordenId = null)
    {
        return $q->where(fn ($w) => $w->where('envio_almacen_items.estado', EnvioAlmacenItem::CONFORME)
            ->orWhere(fn ($c) => $c->where('envio_almacen_items.estado', EnvioAlmacenItem::CERRADO)->where('envio_almacen_items.cierre_cantidad', '>', 0)))
            ->whereNotExists(fn ($s) => $s->selectRaw('1')->from('orden_items')
                ->whereColumn('orden_items.envio_almacen_item_id', 'envio_almacen_items.id')->where('orden_items.vigente', true)
                ->when($ordenId, fn ($w) => $w->where('orden_items.orden_id', '<>', $ordenId)));
    }

    private static function consulta(int $empresaId): Builder
    {
        return EnvioAlmacen::where('empresa_id', $empresaId)->whereNull('orden_id')->where('estado', EnvioAlmacen::EN_RUTA)
            ->whereHas('items', fn ($q) => self::libres($q));
    }

    public static function verificar(EnvioAlmacen $e): void
    {
        abort_unless($e->sinOrden() && $e->estado === EnvioAlmacen::EN_RUTA, 409, 'Con esta guía no se genera una orden.');
    }

    /**
     * Las asignaciones de los productos libres de la guía, con lo que entra a
     * la orden: `cantidad_orden`, `envio_almacen_item_id` y el precio
     * acordado.
     *
     * @return Collection<int, Asignacion>
     */
    public static function asignaciones(EnvioAlmacen $e, ?int $ordenId = null): Collection
    {
        $items = self::libres($e->items()->getQuery(), $ordenId)->get()->keyBy('requerimiento_item_asignacion_id');

        return Asignacion::whereIn('id', $items->keys())->with('item.unidadMedida:id,nombre,abreviatura')->get()
            ->each(fn (Asignacion $a) => $a->forceFill([
                'cantidad_orden' => $items[$a->id]->cantidadParaOrden(),
                'envio_almacen_item_id' => $items[$a->id]->id,
                'acordado' => self::acordado($items[$a->id], $e),
            ]))
            ->sortBy(fn (Asignacion $a) => $a->item->item)->values();
    }

    /** El precio que se acordó con el proveedor antes de mandar la guía. */
    public static function acordado(EnvioAlmacenItem $i, EnvioAlmacen $e): array
    {
        return ['precio' => (float) $i->precio, 'cotizacion_precio_envio_id' => $i->cotizacion_precio_envio_id, 'moneda_id' => $e->moneda_id, 'incluye_igv' => $e->incluye_igv];
    }

    /** La guía de la que sale la orden y los productos que todavía no quedan conformes. */
    public static function guia(EnvioAlmacen $e): array
    {
        $e->loadMissing(['almacen:id,nombre', 'items']);

        return [
            'envio_almacen_id' => $e->id,
            'guia' => $e->guia,
            'guia_fecha' => $e->guia_fecha?->format('Y-m-d'),
            'almacen' => $e->almacen?->nombre,
            'por_regularizar' => $e->items->whereNotIn('estado', [EnvioAlmacenItem::CONFORME, EnvioAlmacenItem::CERRADO, EnvioAlmacenItem::ANULADO])
                ->map(fn ($i) => ['descripcion' => $i->descripcion, 'estado_texto' => EnvioAlmacenItem::ESTADOS[$i->estado]])->values()->all(),
        ];
    }

    /**
     * Lo recibido en la empresa que todavía no tiene orden, para contarlo en
     * el control del gasto.
     *
     * @return Collection<int, Collection<int, EnvioAlmacenItem>> por requerimiento_item_id
     */
    public static function sinOrden(int $empresaId): Collection
    {
        return self::libres(EnvioAlmacenItem::query())
            ->whereHas('envio', fn ($q) => $q->where('empresa_id', $empresaId)->whereNull('orden_id')->where('estado', EnvioAlmacen::EN_RUTA))
            ->with(['envio.moneda:id,codigo', 'envio.proveedor:id,razon_social', 'reingresos'])->orderBy('id')->get()->groupBy('requerimiento_item_id');
    }

    /** Desde cuándo espera su orden lo recibido de una guía, y cuántos días van (con las fechas de Perú). */
    private static function espera(Collection $libres): array
    {
        $desde = $libres->map(fn (EnvioAlmacenItem $i) => $i->listoDesde())->filter()->min()?->copy()->setTimezone(Requerimiento::ZONA);

        return ['desde' => $desde?->toDateString(), 'dias' => $desde ? (int) $desde->startOfDay()->diffInDays(now(Requerimiento::ZONA)->startOfDay()) : 0];
    }

    /** Guías con productos conformes sin orden, la que más espera primero, con la misma forma que «por generar» con lo atendido. */
    public static function pendientes(int $empresaId, string $buscar): array
    {
        return self::consulta($empresaId)
            ->when($buscar !== '', function ($q) use ($buscar) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], mb_strtoupper($buscar)).'%';
                $q->where(fn ($w) => $w->whereHas('proveedor', fn ($p) => $p->where('razon_social', 'like', $like)->orWhere('ruc', 'like', $like))
                    ->orWhereRaw("guia_serie || '-' || guia_numero LIKE ?", [$like])
                    ->orWhereHas('requerimiento', fn ($r) => $r->whereRaw("LPAD(correlativo::text, 4, '0') || '-' || LPAD(codigo_area::text, 4, '0') || '-' || anio LIKE ?", [$like])));
            })
            ->with(['requerimiento.proyecto:id,codigo', 'requerimiento.tipoRequerimiento.tipoOrden:id,nombre,abreviatura', 'proveedor:id,codigo,ruc,razon_social', 'almacen:id,nombre', 'items'])
            ->orderBy('id')->get()
            ->each(fn (EnvioAlmacen $e) => $e->setRelation('libres', self::libres($e->items()->getQuery())->with('reingresos')->get()))
            ->map(fn (EnvioAlmacen $e) => [
                'envio_id' => $e->requerimiento_envio_id,
                'recepcion' => self::guia($e) + self::espera($e->libres),
                'requerimiento_id' => $e->requerimiento_id,
                'requerimiento_numero' => $e->requerimiento->numero,
                'requerimiento_fecha' => $e->requerimiento->fecha?->format('Y-m-d'),
                'requerimiento_estado' => $e->requerimiento->estado,
                'ambito' => $e->requerimiento->proyecto_id ? 'proyecto' : 'corporativo',
                'proyecto' => $e->requerimiento->proyecto?->codigo,
                'area' => $e->requerimiento->area_nombre,
                'proveedor' => ['id' => $e->proveedor->id, 'ruc' => $e->proveedor->ruc, 'razon_social' => $e->proveedor->razon_social,
                    'codigo' => Proveedor::formatoCodigo((int) $e->proveedor->codigo)],
                'tipo_orden' => $e->requerimiento->tipoRequerimiento?->tipoOrden?->nombre,
                'tipo_orden_abreviatura' => $e->requerimiento->tipoRequerimiento?->tipoOrden?->abreviatura,
                'productos' => $e->libres->count(),
                'atendido_en' => null,
            ])->sortByDesc('recepcion.dias')->values()->all();
    }
}
