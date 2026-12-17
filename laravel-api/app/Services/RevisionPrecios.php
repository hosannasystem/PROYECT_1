<?php

namespace App\Services;

use App\Models\Cotizacion;
use App\Models\CotizacionItem;
use App\Models\CotizacionPrecio;
use App\Models\CotizacionPrecioEnvio;
use App\Models\CotizacionProveedor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * «Precios de proveedor»: lo que ven el gerente, el administrador
 * corporativo y Logística de los precios que mandaron los proveedores.
 * Quien aprueba es quien configuró el gerente (ver AprobacionPrecios):
 * - «gerente» decide los envíos en modo gerente, y en modo ambos cuando el
 *   administrador corporativo ya aprobó;
 * - «administrador» decide los envíos en modo administrador o ambos que
 *   aún no tienen su decisión.
 * Las listas anuladas ya no se deciden (sus pendientes no cuentan).
 */
class RevisionPrecios
{
    private const T = 'cotizacion_precio_envios';

    /** Envíos de la empresa que hoy le toca decidir a $quien («gerente» | «administrador»). */
    public static function pendientes(int $empresaId, string $quien): Builder
    {
        $t = self::T;

        return CotizacionPrecioEnvio::query()
            ->where("$t.estado", CotizacionPrecioEnvio::ENVIADO)
            ->where(fn ($q) => $quien === CotizacionPrecioEnvio::MODO_GERENTE
                ? $q->where("$t.modo_aprobacion", CotizacionPrecioEnvio::MODO_GERENTE)
                    ->orWhere(fn ($w) => $w->where("$t.modo_aprobacion", CotizacionPrecioEnvio::MODO_AMBOS)->whereNotNull("$t.admin_estado"))
                : $q->whereIn("$t.modo_aprobacion", [CotizacionPrecioEnvio::MODO_ADMINISTRADOR, CotizacionPrecioEnvio::MODO_AMBOS])
                    ->whereNull("$t.admin_estado"))
            ->whereHas('cotizacionPrecio.cotizacionProveedor.cotizacion', fn ($c) => $c->where('empresa_id', $empresaId)
                ->where('estado', Cotizacion::ENVIADA));
    }

    /** Pendientes de $quien agrupados por cotizacion_proveedor_id. */
    public static function pendientesPorEnvio(int $empresaId, ?string $quien): array
    {
        if ($quien === null) {
            return [];
        }

        return self::pendientes($empresaId, $quien)
            ->join('cotizacion_precios as cpr', 'cpr.id', '=', self::T.'.cotizacion_precio_id')
            ->groupBy('cpr.cotizacion_proveedor_id')
            ->selectRaw('cpr.cotizacion_proveedor_id as cp, count(*) as n')
            ->pluck('n', 'cp')->map(fn ($n) => (int) $n)->all();
    }

    /**
     * Guarda las decisiones (cada una: envio_id, aprueba). Todas o ninguna.
     * Errores con claves `decisiones.{envio_id}`.
     */
    public static function decidir(int $empresaId, string $quien, string $nombre, ?int $empleadoId, ?int $userId, array $decisiones): array
    {
        return DB::transaction(function () use ($empresaId, $quien, $nombre, $empleadoId, $userId, $decisiones) {
            $ids = array_map(fn ($d) => (int) $d['envio_id'], $decisiones);
            $envios = CotizacionPrecioEnvio::whereIn('id', $ids)
                ->whereHas('cotizacionPrecio.cotizacionProveedor.cotizacion', fn ($c) => $c->where('empresa_id', $empresaId))
                ->with('cotizacionPrecio.cotizacionProveedor.cotizacion:id,estado')
                ->lockForUpdate()->get()->keyBy('id');
            $errores = [];
            $cuenta = ['aprobados' => 0, 'no_aceptados' => 0, 'pasan_al_gerente' => 0];
            foreach ($decisiones as $d) {
                $id = (int) $d['envio_id'];
                $envio = $envios->get($id);
                if (! $envio) {
                    $errores["decisiones.$id"] = ['Ese precio no existe.'];

                    continue;
                }
                if ($envio->cotizacionPrecio->cotizacionProveedor->cotizacion->estado !== Cotizacion::ENVIADA) {
                    $errores["decisiones.$id"] = ['La lista fue anulada: ya no se decide.'];

                    continue;
                }
                if ($envio->pendienteDe() !== $quien) {
                    $errores["decisiones.$id"] = [$envio->estado === CotizacionPrecioEnvio::ENVIADO
                        ? 'Este precio no te toca decidirlo ahora.'
                        : 'Este precio ya fue decidido. Actualiza la pantalla.'];

                    continue;
                }
                $aprueba = (bool) $d['aprueba'];
                $envio->decidir($quien, $aprueba, $nombre, $empleadoId, $userId);
                $envio->save();
                if ($envio->estado === CotizacionPrecioEnvio::ENVIADO) {
                    $cuenta['pasan_al_gerente']++;
                } else {
                    $cuenta[$aprueba ? 'aprobados' : 'no_aceptados']++;
                }
            }
            if ($errores) {
                throw ValidationException::withMessages($errores);
            }

            return $cuenta;
        });
    }

    /**
     * Cuadro comparativo de una lista: cada ítem con el último precio de
     * cada proveedor (unitario y total, sin y con IGV). El más barato sin
     * IGV entre los que no fueron rechazados queda marcado como «mejor».
     */
    public static function comparativo(Cotizacion $c): array
    {
        $c->load(['moneda:id,codigo,nombre,simbolo', 'items.unidadMedida:id,nombre,abreviatura']);
        $cps = CotizacionProveedor::where('cotizacion_id', $c->id)->whereNotNull('enviado_en')
            ->with('proveedor:id,codigo,ruc,razon_social')->orderBy('enviado_en')->orderBy('id')->get();
        $precios = CotizacionPrecio::whereIn('cotizacion_proveedor_id', $cps->pluck('id'))->with('ultimoEnvio')->get()
            ->groupBy('cotizacion_item_id');

        $totales = $cps->mapWithKeys(fn ($cp) => [$cp->id => ['sin_igv' => 0.0, 'con_igv' => 0.0, 'cotizados' => 0, 'mejores' => 0]])->all();
        $items = $c->items->map(function (CotizacionItem $i) use ($precios, &$totales) {
            $celdas = [];
            foreach ($precios->get($i->id, collect()) as $p) {
                $u = $p->ultimoEnvio;
                if (! $u) {
                    continue;
                }
                $x = Cotizacion::preciosIgv((float) $u->precio, $u->incluye_igv);
                $cant = (float) $i->cantidad;
                $celdas[$p->cotizacion_proveedor_id] = [
                    'precio' => $u->precio,
                    'incluye_igv' => $u->incluye_igv,
                    'unitario_sin_igv' => $x['sin_igv'],
                    'unitario_con_igv' => $x['con_igv'],
                    'total_sin_igv' => round($x['sin_igv'] * $cant, 2),
                    'total_con_igv' => round($x['con_igv'] * $cant, 2),
                    'estado' => $u->estado,
                    'modificado' => $u->esModificado(),
                    'sugerencia' => $u->sugerencia,
                    'mejor' => false,
                ];
                // Un precio NO ACEPTADO no suma al total del proveedor.
                if ($u->estado !== CotizacionPrecioEnvio::NO_ACEPTADO) {
                    $totales[$p->cotizacion_proveedor_id]['sin_igv'] += $x['sin_igv'] * $cant;
                    $totales[$p->cotizacion_proveedor_id]['con_igv'] += $x['con_igv'] * $cant;
                }
                $totales[$p->cotizacion_proveedor_id]['cotizados']++;
            }
            $validos = array_filter($celdas, fn ($x) => $x['estado'] !== CotizacionPrecioEnvio::NO_ACEPTADO);
            if ($validos) {
                $min = min(array_column($validos, 'unitario_sin_igv'));
                foreach ($validos as $cpId => $x) {
                    if (abs($x['unitario_sin_igv'] - $min) < 0.00005) {
                        $celdas[$cpId]['mejor'] = true;
                        $totales[$cpId]['mejores']++;
                    }
                }
            }

            return [
                'id' => $i->id,
                'item' => $i->item,
                'descripcion' => $i->descripcion,
                'unidad' => $i->unidadMedida?->nombre,
                'cantidad' => $i->cantidad,
                'comentario' => $i->comentario,
                'precios' => (object) $celdas,
            ];
        })->values();

        return [
            'id' => $c->id,
            'numero' => $c->numero,
            'fecha' => $c->fecha?->toDateString(),
            'estado' => $c->estado,
            'motivo_anulacion' => $c->motivo_anulacion,
            'moneda' => $c->moneda,
            'igv' => Cotizacion::IGV,
            'proveedores' => $cps->map(fn ($cp) => [
                'id' => $cp->id,
                'proveedor_id' => $cp->proveedor_id,
                'codigo' => $cp->proveedor?->codigo_texto,
                'ruc' => $cp->proveedor?->ruc,
                'razon_social' => $cp->proveedor?->razon_social,
                'enviado_en' => $cp->enviado_en,
                'totales' => [
                    'sin_igv' => round($totales[$cp->id]['sin_igv'], 2),
                    'con_igv' => round($totales[$cp->id]['con_igv'], 2),
                    'cotizados' => $totales[$cp->id]['cotizados'],
                    'mejores' => $totales[$cp->id]['mejores'],
                ],
            ])->values(),
            'items' => $items,
        ];
    }

    /** Historial de precios modificados (actualizaciones, envío 2 en adelante) de la empresa. */
    public static function historial(int $empresaId, array $filtros): Builder
    {
        $t = self::T;

        return CotizacionPrecioEnvio::query()
            ->where("$t.envio", '>', 1)
            ->whereHas('cotizacionPrecio.cotizacionProveedor', fn ($q) => $q
                ->when($filtros['proveedor_id'] ?? null, fn ($w, $id) => $w->where('proveedor_id', $id))
                ->whereHas('cotizacion', fn ($c) => $c->where('empresa_id', $empresaId)
                    ->when($filtros['cotizacion_id'] ?? null, fn ($w, $id) => $w->whereKey($id))))
            ->when($filtros['estado'] ?? null, fn ($q, $e) => $q->where("$t.estado", $e))
            ->when($filtros['buscar'] ?? null, fn ($q, $b) => $q->whereHas('cotizacionPrecio.item',
                fn ($i) => $i->where('descripcion', 'ilike', '%'.addcslashes(mb_strtoupper($b), '%_\\').'%')))
            ->with(['cotizacionPrecio.item.unidadMedida:id,nombre', 'cotizacionPrecio.cotizacionProveedor.proveedor:id,codigo,ruc,razon_social',
                'cotizacionPrecio.cotizacionProveedor.cotizacion:id,correlativo,anio,moneda_id,estado', 'cotizacionPrecio.cotizacionProveedor.cotizacion.moneda:id,codigo,simbolo'])
            ->orderByDesc("$t.enviado_en")->orderByDesc("$t.id");
    }

    /** Una fila del historial, con el precio anterior para comparar. */
    public static function filaHistorial(CotizacionPrecioEnvio $e, ?CotizacionPrecioEnvio $anterior): array
    {
        $p = $e->cotizacionPrecio;
        $cp = $p->cotizacionProveedor;
        $nuevo = Cotizacion::preciosIgv((float) $e->precio, $e->incluye_igv)['sin_igv'];
        $antes = $anterior ? Cotizacion::preciosIgv((float) $anterior->precio, $anterior->incluye_igv)['sin_igv'] : null;

        return [
            'id' => $e->id,
            'envio' => $e->envio,
            'fecha' => $e->editado_en ?? $e->enviado_en,
            'cotizacion_id' => $cp->cotizacion_id,
            'numero' => $cp->cotizacion?->numero,
            'moneda' => $cp->cotizacion?->moneda,
            'proveedor' => [
                'id' => $cp->proveedor_id,
                'codigo' => $cp->proveedor?->codigo_texto,
                'ruc' => $cp->proveedor?->ruc,
                'razon_social' => $cp->proveedor?->razon_social,
            ],
            'item' => $p->item?->item,
            'descripcion' => $p->item?->descripcion,
            'unidad' => $p->item?->unidadMedida?->nombre,
            'anterior' => $anterior ? [
                'precio' => $anterior->precio,
                'incluye_igv' => $anterior->incluye_igv,
                'sin_igv' => $antes,
                'estado' => $anterior->estado,
            ] : null,
            'precio' => $e->precio,
            'incluye_igv' => $e->incluye_igv,
            'sin_igv' => $nuevo,
            'variacion' => $antes ? round(($nuevo - $antes) / $antes * 100, 2) : null,
            'motivo' => $e->motivo,
            'estado' => $e->estado,
            'decidido_por' => array_values(array_filter([$e->admin_nombre, $e->gerente_nombre])),
            'decidido_en' => $e->decidido_en,
        ];
    }
}
