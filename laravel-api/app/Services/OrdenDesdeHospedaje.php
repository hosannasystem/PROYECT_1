<?php

namespace App\Services;

use App\Models\CondicionPago;
use App\Models\Empleado;
use App\Models\Orden;
use App\Models\OrdenItem;
use App\Models\Requerimiento;
use App\Models\TerminoOrden;
use App\Models\TipoOrden;
use App\Models\ValorizacionHospedaje;
use Illuminate\Support\Facades\DB;

/**
 * Orden de servicio de una valorización de hospedaje: el logístico la genera
 * cuando el hotel la aprueba en su portal. Noches, precios y montos son los de
 * la valorización (no se digitan); solo elige la condición de pago. Una
 * vigente por valorización: si se anula, se puede generar otra.
 */
class OrdenDesdeHospedaje
{
    private const TIPO = 'SERVICIO';

    /** Las que esperan su orden, con la forma de la lista «Por generar». */
    public static function pendientes(int $empresaId, string $buscar): array
    {
        $tipo = self::tipo($empresaId);
        $texto = mb_strtoupper($buscar);

        return ValorizacionHospedaje::where('empresa_id', $empresaId)->where('estado', 'aprobada')->whereNotNull('proveedor_aprobo_en')
            ->whereDoesntHave('ordenes', fn ($q) => $q->where('estado', '<>', Orden::ANULADA))->with(['proyecto:id,codigo,nombre', 'proveedor'])->orderBy('proveedor_aprobo_en')->get()
            ->map(fn (ValorizacionHospedaje $v) => [
                'envio_id' => null, 'recepcion' => null, 'requerimiento_id' => null, 'requerimiento_numero' => $v->nombreCorto(), 'requerimiento_fecha' => $v->enviada_en->copy()->setTimezone(Requerimiento::ZONA)->toDateString(), 'requerimiento_estado' => null,
                'valorizacion' => ['id' => $v->id, 'numero' => $v->numero, 'de' => 'hospedaje', 'desde' => $v->desde->toDateString(), 'hasta' => $v->hasta->toDateString(), 'simbolo' => $v->hoja['simbolo'], 'pagar' => (float) $v->total],
                'ambito' => 'proyecto', 'proyecto' => $v->proyecto->codigo, 'area' => null,
                'proveedor' => ['id' => $v->proveedor->id, 'ruc' => $v->proveedor->ruc, 'razon_social' => $v->proveedor->razon_social, 'codigo' => $v->proveedor->codigo_texto],
                'tipo_orden' => $tipo?->nombre ?? self::TIPO, 'tipo_orden_abreviatura' => $tipo?->abreviatura,
                'productos' => count(self::pagados($v)), 'atendido_en' => $v->proveedor_aprobo_en->toIso8601String(),
            ])->filter(fn ($f) => $texto === '' || collect([$f['requerimiento_numero'], $f['proyecto'], $f['proveedor']['razon_social'], $f['proveedor']['ruc']])->contains(fn ($x) => str_contains(mb_strtoupper($x), $texto)))->values()->all();
    }

    /** La orden como quedaría, sin guardar. */
    public static function preparar(int $empresaId, int $id, Empleado $logistico): array
    {
        return OrdenFormato::detalle(self::armar(self::buscar($empresaId, $id), $logistico, null));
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

    private static function buscar(int $empresaId, int $id, bool $bloquear = false): ValorizacionHospedaje
    {
        $v = ValorizacionHospedaje::where('empresa_id', $empresaId)->when($bloquear, fn ($q) => $q->lockForUpdate())->find($id) ?? abort(404, 'Esa valorización no existe.');
        abort_unless($v->estado === 'aprobada' && $v->proveedor_aprobo_en !== null, 409, 'La orden se genera cuando el hotel aprueba la valorización en su portal.');
        $orden = $v->ordenVigente();
        abort_if($orden !== null, 409, 'Esta valorización ya tiene la orden '.$orden?->numeroConTipo().'.');

        return $v;
    }

    private static function tipo(int $empresaId): ?TipoOrden
    {
        return TipoOrden::where('empresa_id', $empresaId)->where('nombre', self::TIPO)->where('activo', true)->first();
    }

    /** Los tipos de habitación que se pagan en este periodo. */
    private static function pagados(ValorizacionHospedaje $v): array
    {
        return array_values(array_filter($v->hoja['resumen'], fn ($r) => $r['actual']['cantidad'] > 0));
    }

    private static function armar(ValorizacionHospedaje $v, Empleado $logistico, ?CondicionPago $cond): Orden
    {
        $h = $v->hoja;
        $pie = $h['pie']['actual'];
        $filas = self::pagados($v);
        $tipo = self::tipo($v->empresa_id) ?? abort(409, 'Falta el tipo de orden «'.self::TIPO.'» activo. Créalo en «Tipos de orden».');
        $hoy = now()->setTimezone(Requerimiento::ZONA);
        // La orden dice el precio acordado. Si unos incluyen IGV y otros no, o si por el
        // redondeo no suman justo lo aprobado, todos van sin IGV.
        $conIgv = array_map(fn ($r) => bcadd(bcmul((string) $r['actual']['cantidad'], (string) $r['fuente']['precio'], 6), '0.005', 2), $filas);
        $incluye = collect($filas)->every(fn ($r) => $r['fuente']['incluye_igv']) && bccomp(array_reduce($conIgv, fn ($s, $x) => bcadd($s, $x, 2), '0'), (string) $pie['pagar'], 2) === 0;
        $o = (new Orden)->forceFill([
            'empresa_id' => $v->empresa_id, 'tipo_orden_id' => $tipo->id, 'anio' => (int) $hoy->format('Y'), 'fecha' => $hoy->format('Y-m-d'),
            'valorizacion_hospedaje_id' => $v->id, 'proveedor_id' => $v->proveedor_id, 'proyecto_id' => $v->proyecto_id, 'moneda_id' => $v->moneda_id,
            'condicion_pago_id' => $cond?->id, 'condicion_pago' => $cond?->nombre, 'incluye_igv' => $incluye, 'igv_pct' => $h['igv_pct'], 'ajustes' => [],
            'subtotal' => $pie['facturar'], 'igv' => $pie['igv'], 'total' => $pie['pagar'], 'terminos' => TerminoOrden::textosDe($tipo->id),
            'empleado_id' => $logistico->id, 'elaborado_nombre' => $logistico->nombre_completo, 'elaborado_cargo' => mb_strtoupper($logistico->area?->nombre ?? 'LOGÍSTICO'),
        ]);
        $items = array_map(fn ($r, $k) => (new OrdenItem)->forceFill(['item' => $k + 1, 'descripcion' => "HOSPEDAJE, {$r['concepto']}", 'unidad' => 'NOCHE', 'cantidad' => $r['actual']['cantidad'],
            'precio' => $incluye ? $r['fuente']['precio'] : bcadd($r['precio'], '0.00005', 4), 'total' => $incluye ? $conIgv[$k] : $r['actual']['monto']]), $filas, array_keys($filas));

        return $o->setRelation('aprobaciones', $o->newCollection())->setRelation('items', $o->newCollection($items));
    }
}
