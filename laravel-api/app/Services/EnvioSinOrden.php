<?php

namespace App\Services;

use App\Models\EnvioAlmacen;
use App\Models\EnvioAlmacenItem;
use App\Models\Requerimiento;
use App\Models\RequerimientoEnvio;
use App\Models\RequerimientoItemAsignacion as Asignacion;
use App\Models\TipoRequerimiento;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Envío a almacén de un requerimiento con la orden «después de recibir»: lo
 * que manda un proveedor de los productos que atendió, con el precio
 * acordado. La orden se hará luego con lo que el almacén reciba conforme.
 */
class EnvioSinOrden
{
    /** Requerimientos con productos ya atendidos por algún proveedor. */
    private const CON_ATENDIDOS = [Requerimiento::ENVIADO, Requerimiento::OBSERVADO, Requerimiento::PARCIAL, Requerimiento::ATENDIDO];

    /** Lo atendido por cada proveedor en los requerimientos con la orden «después». */
    public static function consulta(int $empresaId, string $buscar): Builder
    {
        return RequerimientoEnvio::query()
            ->whereHas('requerimiento', fn ($q) => $q->where('empresa_id', $empresaId)
                ->where('orden_momento', TipoRequerimiento::ORDEN_DESPUES)->whereIn('estado', self::CON_ATENDIDOS))
            ->whereHas('asignaciones', fn ($q) => $q->where('estado', Asignacion::ATENDIDO))
            ->when($buscar !== '', function ($q) use ($buscar) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], mb_strtoupper($buscar)).'%';
                $q->where(fn ($w) => $w->whereHas('proveedor', fn ($p) => $p->where('razon_social', 'like', $like)->orWhere('ruc', 'like', $like))
                    ->orWhereHas('requerimiento', fn ($r) => $r->whereRaw("(LPAD(correlativo::text, 4, '0') || '-' || LPAD(codigo_area::text, 4, '0') || '-' || anio LIKE ? OR area_nombre LIKE ?)", [$like, $like])));
            });
    }

    /** Con algo por mandar al almacén o un envío en borrador. */
    public static function soloPendientes(Builder $q): Builder
    {
        return $q->where(fn ($w) => $w->whereExists(fn ($s) => $s->selectRaw('1')->from('requerimiento_item_asignaciones as a')
            ->join('requerimiento_items as ri', 'ri.id', '=', 'a.requerimiento_item_id')
            ->whereColumn('a.requerimiento_envio_id', 'requerimiento_envios.id')->where('a.estado', Asignacion::ATENDIDO)
            ->whereRaw("ri.cantidad > COALESCE((SELECT SUM(ei.cantidad) FROM envio_almacen_items ei JOIN envios_almacen ea ON ea.id = ei.envio_almacen_id
                WHERE ei.requerimiento_item_id = ri.id AND ea.estado <> 'anulado'), 0)"))
            ->orWhereHas('enviosAlmacen', fn ($e) => $e->where('estado', EnvioAlmacen::BORRADOR)));
    }

    /** Bloquea el requerimiento y revisa que siga yendo sin orden. Llamar dentro de una transacción. */
    public static function bloquear(RequerimientoEnvio $re): Requerimiento
    {
        $req = Requerimiento::whereKey($re->requerimiento_id)->lockForUpdate()->first();
        self::verificar($req);

        return $req;
    }

    public static function verificar(Requerimiento $req): void
    {
        abort_unless($req->orden_momento === TipoRequerimiento::ORDEN_DESPUES, 409,
            'Este requerimiento genera la orden antes de recibir: primero haz la orden y envíala al proveedor.');
        abort_unless(in_array($req->estado, self::CON_ATENDIDOS, true), 409, 'Este requerimiento no tiene productos atendidos por el proveedor.');
    }

    /** Misma forma que la cabecera de una orden, sin número. */
    public static function cabecera(RequerimientoEnvio $re): array
    {
        $re->loadMissing(['proveedor:id,codigo,ruc,razon_social', 'requerimiento.proyecto:id,codigo,nombre', 'requerimiento.tipoRequerimiento.tipoOrden:id,nombre,abreviatura']);
        $r = $re->requerimiento;
        $tipo = $r->tipoRequerimiento?->tipoOrden;

        return [
            'id' => $re->id,
            'sin_orden' => true,
            'numero' => null,
            'estado' => null,
            'tipo_orden' => $tipo?->nombre,
            'tipo_orden_abreviatura' => $tipo?->abreviatura,
            'requerimiento_id' => $r->id,
            'requerimiento_numero' => $r->numero,
            'area' => $r->area_nombre,
            'ambito' => $r->proyecto_id ? 'proyecto' : 'corporativo',
            'proyecto_id' => $r->proyecto_id,
            'proyecto' => $r->proyecto?->codigo,
            'proyecto_nombre' => $r->proyecto?->nombre,
            'proveedor' => $re->proveedor ? ['id' => $re->proveedor->id, 'ruc' => $re->proveedor->ruc, 'razon_social' => $re->proveedor->razon_social,
                'codigo' => $re->proveedor->codigo_texto] : null,
            'enviada_proveedor_en' => null,
        ];
    }

    /** @return Collection<int, Asignacion> lo atendido por ese proveedor, por id */
    private static function atendidas(RequerimientoEnvio $re): Collection
    {
        return Asignacion::where('requerimiento_envio_id', $re->id)->where('estado', Asignacion::ATENDIDO)
            ->with('item.unidadMedida:id,abreviatura')->get()->sortBy(fn ($a) => $a->item->item)->keyBy('id');
    }

    /** Cantidad ya mandada de cada producto del requerimiento (envíos no anulados, sin contar uno). */
    private static function enviados(Collection $itemIds, ?int $exceptoEnvioId): Collection
    {
        return EnvioAlmacenItem::whereIn('requerimiento_item_id', $itemIds)
            ->whereHas('envio', fn ($q) => $q->where('estado', '<>', EnvioAlmacen::ANULADO)->when($exceptoEnvioId, fn ($w) => $w->whereKeyNot($exceptoEnvioId)))
            ->selectRaw('requerimiento_item_id, SUM(cantidad) as c')->groupBy('requerimiento_item_id')->pluck('c', 'requerimiento_item_id')->map(fn ($c) => (float) $c);
    }

    /** Productos atendidos con lo que falta mandar, los precios de lista y el último precio acordado. */
    public static function productos(RequerimientoEnvio $re, ?int $exceptoEnvioId = null): array
    {
        $atendidas = self::atendidas($re);
        $enviados = self::enviados($atendidas->pluck('requerimiento_item_id'), $exceptoEnvioId);
        $sugeridos = PreciosSugeridos::para($re->requerimiento->empresa_id, $re->proveedor_id, $atendidas->map(fn ($a) => $a->item));
        $anteriores = EnvioAlmacenItem::whereIn('requerimiento_item_asignacion_id', $atendidas->keys())->whereNotNull('precio')
            ->whereHas('envio', fn ($q) => $q->where('estado', '<>', EnvioAlmacen::ANULADO)->when($exceptoEnvioId, fn ($w) => $w->whereKeyNot($exceptoEnvioId)))
            ->with('envio:id,moneda_id,incluye_igv')->orderBy('id')->get()->keyBy('requerimiento_item_asignacion_id'); // el último

        return $atendidas->map(function (Asignacion $a) use ($enviados, $sugeridos, $anteriores) {
            $enviado = $enviados[$a->requerimiento_item_id] ?? 0.0;
            $ant = $anteriores[$a->id] ?? null;

            return [
                'asignacion_id' => $a->id,
                'item' => $a->item->item,
                'descripcion' => $a->item->descripcion,
                'unidad' => $a->item->unidadMedida?->abreviatura,
                'cantidad' => (float) $a->item->cantidad,
                'enviado' => $enviado,
                'pendiente' => max(0.0, round((float) $a->item->cantidad - $enviado, 3)),
                'sugeridos' => array_values($sugeridos[$a->requerimiento_item_id] ?? []),
                'anterior' => $ant ? ['precio' => (float) $ant->precio, 'moneda_id' => $ant->envio->moneda_id, 'incluye_igv' => $ant->envio->incluye_igv] : null,
            ];
        })->values()->all();
    }

    /** Cada producto lo atendió ese proveedor y no pasa lo que falta mandar; el precio de lista, si se usó, vale. */
    public static function revisar(RequerimientoEnvio $re, array $items, int $monedaId, ?int $exceptoEnvioId): Collection
    {
        $atendidas = self::atendidas($re);
        $enviados = self::enviados($atendidas->pluck('requerimiento_item_id'), $exceptoEnvioId);
        $errores = [];
        foreach (array_values($items) as $n => $it) {
            $a = $atendidas[(int) $it['asignacion_id']] ?? null;
            if (! $a) {
                $errores["items.$n.asignacion_id"] = ['Ese producto no lo atendió este proveedor en este requerimiento.'];

                continue;
            }
            $pendiente = max(0.0, round((float) $a->item->cantidad - ($enviados[$a->requerimiento_item_id] ?? 0.0), 3));
            if ((float) $it['cantidad'] > $pendiente + 0.0005) {
                $errores["items.$n.cantidad"] = [$pendiente > 0
                    ? "{$a->item->descripcion}: solo faltan mandar ".rtrim(rtrim(number_format($pendiente, 3, '.', ''), '0'), '.').'.'
                    : "{$a->item->descripcion}: ya se mandó todo al almacén."];
            }
            if (! empty($it['cotizacion_precio_envio_id'])
                && ! PreciosSugeridos::valido((int) $it['cotizacion_precio_envio_id'], $re->requerimiento->empresa_id, $re->proveedor_id, $monedaId)) {
                $errores["items.$n.precio"] = ['Ese precio de lista ya no está aprobado o es de otra moneda.'];
            }
        }
        if ($errores) {
            throw ValidationException::withMessages($errores);
        }

        return $atendidas;
    }

    public static function guardarItems(EnvioAlmacen $e, RequerimientoEnvio $re, array $items): void
    {
        $atendidas = self::revisar($re, $items, (int) $e->moneda_id, $e->id);
        $ordenados = collect($items)->sortBy(fn ($it) => $atendidas[(int) $it['asignacion_id']]->item->item)->values();
        foreach ($ordenados as $n => $it) {
            $a = $atendidas[(int) $it['asignacion_id']];
            (new EnvioAlmacenItem)->forceFill(['envio_almacen_id' => $e->id, 'item' => $n + 1, 'requerimiento_item_id' => $a->requerimiento_item_id,
                'requerimiento_item_asignacion_id' => $a->id, 'material_id' => $a->item->material_id, 'descripcion' => $a->item->descripcion,
                'unidad_medida_id' => $a->item->unidad_medida_id, 'cantidad' => round((float) $it['cantidad'], 3), 'precio' => round((float) $it['precio'], 4),
                'cotizacion_precio_envio_id' => $it['cotizacion_precio_envio_id'] ?? null])->save();
        }
    }
}
