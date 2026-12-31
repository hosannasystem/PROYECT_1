<?php

namespace App\Services;

use App\Models\CondicionPago;
use App\Models\ContratoAlquilerItem;
use App\Models\Empleado;
use App\Models\Orden;
use App\Models\OrdenItem;
use App\Models\Proveedor;
use App\Models\Requerimiento;
use App\Models\TerminoOrden;
use App\Models\TipoOrden;
use App\Models\ValorizacionProveedor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Orden de servicio de una valorización de equipos: el logístico la genera
 * cuando el proveedor la aprueba en su portal. Los montos son los de la
 * valorización (no se digitan); solo elige la condición de pago. Una vigente
 * por valorización: si se anula, se puede generar otra.
 */
class OrdenDesdeValorizacion
{
    private const TIPO = 'SERVICIO';

    /** Aprobadas por el proveedor, sin orden vigente. */
    private static function libres(int $empresaId): Builder
    {
        return ValorizacionProveedor::where('empresa_id', $empresaId)->where('estado', 'aprobada')->where('proveedor_respuesta', 'aprobada')
            ->whereDoesntHave('ordenes', fn ($q) => $q->where('estado', '<>', Orden::ANULADA));
    }

    /** Las que esperan su orden, con la forma de la lista «Por generar». */
    public static function pendientes(int $empresaId, string $buscar): array
    {
        $filas = self::libres($empresaId)->with(['proyecto:id,codigo,nombre'])->orderBy('proveedor_respondio_en')->get();
        $proveedores = Proveedor::where('empresa_id', $empresaId)->whereIn('ruc', $filas->map(fn ($v) => $v->hoja['contrato']['proveedor_ruc'])->unique())->get()->keyBy('ruc');
        $tipo = self::tipo($empresaId);
        $texto = mb_strtoupper($buscar);

        return $filas->filter(fn (ValorizacionProveedor $v) => $proveedores->has($v->hoja['contrato']['proveedor_ruc']))->map(function (ValorizacionProveedor $v) use ($proveedores, $tipo) {
            $h = $v->hoja;
            $p = $proveedores[$h['contrato']['proveedor_ruc']];

            return [
                'envio_id' => null, 'recepcion' => null, 'requerimiento_id' => null, 'requerimiento_numero' => $v->nombreCorto(), 'requerimiento_fecha' => $h['fecha'], 'requerimiento_estado' => null,
                'valorizacion' => ['id' => $v->id, 'numero' => $v->numero, 'contrato' => $h['contrato']['numero'], 'desde' => $h['desde'], 'hasta' => $h['hasta'], 'simbolo' => $h['contrato']['simbolo'], 'pagar' => $h['pie']['actual']['pagar']],
                'ambito' => 'proyecto', 'proyecto' => $v->proyecto->codigo, 'area' => null,
                'proveedor' => ['id' => $p->id, 'ruc' => $p->ruc, 'razon_social' => $p->razon_social, 'codigo' => $p->codigo_texto],
                'tipo_orden' => $tipo?->nombre ?? self::TIPO, 'tipo_orden_abreviatura' => $tipo?->abreviatura,
                'productos' => count(self::lineas($v)['items']), 'atendido_en' => $v->proveedor_respondio_en->toIso8601String(),
            ];
        })->filter(fn ($f) => $texto === '' || collect([$f['requerimiento_numero'], $f['valorizacion']['contrato'], $f['proveedor']['razon_social'], $f['proveedor']['ruc']])->contains(fn ($x) => str_contains(mb_strtoupper($x), $texto)))->values()->all();
    }

    /** La orden como quedaría, sin guardar. */
    public static function preparar(int $empresaId, int $id, Empleado $logistico): array
    {
        $o = self::armar(self::buscar($empresaId, $id), $logistico, null);

        return OrdenFormato::detalle($o);
    }

    public static function generar(int $empresaId, int $id, CondicionPago $cond, Empleado $logistico): Orden
    {
        return DB::transaction(function () use ($empresaId, $id, $cond, $logistico) {
            // La misma fila que bloquea el gerente al anularla.
            $o = self::armar(self::buscar($empresaId, $id, true), $logistico, $cond);
            $items = $o->items;
            $o->unsetRelations();
            $o->correlativo = Orden::siguienteCorrelativo($empresaId, $o->tipo_orden_id, $o->anio);
            $o->save();
            $items->each(fn (OrdenItem $i) => $i->forceFill(['orden_id' => $o->id])->save());

            return $o;
        });
    }

    private static function buscar(int $empresaId, int $id, bool $bloquear = false): ValorizacionProveedor
    {
        $v = ValorizacionProveedor::where('empresa_id', $empresaId)->when($bloquear, fn ($q) => $q->lockForUpdate())->find($id) ?? abort(404, 'Esa valorización no existe.');
        abort_unless($v->estado === 'aprobada' && $v->proveedor_respuesta === 'aprobada', 409, 'La orden se genera cuando el proveedor aprueba la valorización en su portal.');
        $orden = $v->ordenes()->where('estado', '<>', Orden::ANULADA)->with('tipoOrden')->first();
        abort_if($orden !== null, 409, 'Esta valorización ya tiene la orden '.$orden?->numeroConTipo().'.');

        return $v;
    }

    private static function tipo(int $empresaId): ?TipoOrden
    {
        return TipoOrden::where('empresa_id', $empresaId)->where('nombre', self::TIPO)->where('activo', true)->first();
    }

    private static function armar(ValorizacionProveedor $v, Empleado $logistico, ?CondicionPago $cond): Orden
    {
        $h = $v->hoja;
        $proveedor = Proveedor::where('empresa_id', $v->empresa_id)->where('ruc', $h['contrato']['proveedor_ruc'])->first() ?? abort(409, 'El proveedor de esta valorización ya no está registrado en Logística.');
        $tipo = self::tipo($v->empresa_id) ?? abort(409, 'Falta el tipo de orden «'.self::TIPO.'» activo. Créalo en «Tipos de orden».');
        $pie = $h['pie']['actual'];
        ['items' => $lineas, 'ajustes' => $ajustes] = self::lineas($v);
        $hoy = now()->setTimezone(Requerimiento::ZONA);
        $o = new Orden;
        $o->forceFill([
            'empresa_id' => $v->empresa_id, 'tipo_orden_id' => $tipo->id, 'anio' => (int) $hoy->format('Y'), 'fecha' => $hoy->format('Y-m-d'),
            'valorizacion_proveedor_id' => $v->id, 'proveedor_id' => $proveedor->id, 'proyecto_id' => $v->proyecto_id, 'moneda_id' => $v->contrato->moneda_id,
            'condicion_pago_id' => $cond?->id, 'condicion_pago' => $cond?->nombre, 'incluye_igv' => false, 'igv_pct' => $h['contrato']['igv'], 'ajustes' => $ajustes,
            'subtotal' => $pie['facturar'], 'igv' => $pie['igv'], 'total' => $pie['pagar'], 'terminos' => TerminoOrden::textosDe($tipo->id),
            'empleado_id' => $logistico->id, 'elaborado_nombre' => $logistico->nombre_completo, 'elaborado_cargo' => mb_strtoupper($logistico->area?->nombre ?? 'LOGÍSTICO'),
        ]);

        return $o->setRelation('aprobaciones', $o->newCollection())->setRelation('items', $o->newCollection(array_map(fn ($l, $k) => (new OrdenItem)->forceFill(['item' => $k + 1] + $l), $lineas, array_keys($lineas))));
    }

    /**
     * Una línea por equipo con horas (horas × tarifa) y, aparte, lo que suma o
     * descuenta la valorización. Si ninguno tiene horas (solo un adelanto o un
     * monto agregado), una sola línea por el total sin IGV.
     */
    private static function lineas(ValorizacionProveedor $v): array
    {
        $h = $v->hoja;
        $pie = $h['pie']['actual'];
        $items = [];
        foreach ($h['equipos'] as $e) {
            if ($e['horas'] > 0 && $e['monto'] > 0) {
                $concepto = collect($h['resumen'])->firstWhere('item_id', $e['item_id'])['concepto'] ?? $e['equipo'];
                $items[] = ['descripcion' => mb_substr("{$e['codigo']} — {$concepto}", 0, 300), 'unidad' => ContratoAlquilerItem::UNIDAD, 'cantidad' => $e['horas'], 'precio' => $e['precio'], 'total' => $e['monto']];
            }
        }
        if ($items === []) {
            return ['items' => [['descripcion' => 'ALQUILER DE EQUIPOS, '.$v->nombreCorto(), 'unidad' => 'GLB', 'cantidad' => 1, 'precio' => $pie['facturar'], 'total' => $pie['facturar']]], 'ajustes' => []];
        }
        $ajustes = array_filter([
            'PENALIDAD POR DISPONIBILIDAD' => -$pie['penalidad'], 'OTRAS CONSIDERACIONES' => $pie['ajustes'] ?? 0, 'ADELANTO' => $pie['adelanto'], 'AMORTIZACIÓN DEL ADELANTO' => -$pie['amortizacion'],
        ], fn ($x) => abs($x) >= 0.005);

        return ['items' => $items, 'ajustes' => array_map(fn ($c, $m) => ['concepto' => $c, 'monto' => round($m, 2)], array_keys($ajustes), $ajustes)];
    }
}
