<?php

namespace App\Services;

use App\Http\Controllers\EnvioRequerimientoController;
use App\Models\Orden;
use App\Models\Requerimiento;
use App\Support\NumeroLetras;

/**
 * Datos de una orden como los muestra el modelo del usuario: empresa,
 * proveedor, proyecto, requerimiento, condición de pago, productos,
 * totales, monto en letras, firmas y términos. Se usa en la pantalla, en la
 * aprobación y luego en el PDF.
 */
class OrdenFormato
{
    public static function detalle(Orden $o): array
    {
        $o->loadMissing([
            'tipoOrden:id,nombre,abreviatura',
            'empresa:id,razon_social,ruc,direccion,correo,telefono,logo_path',
            'proveedor:id,codigo,ruc,razon_social,direccion,distrito,provincia,departamento,celular,correo',
            'proyecto:id,codigo,nombre,numero_contrato',
            'moneda:id,codigo,nombre,simbolo',
            'requerimiento:id,correlativo,codigo_area,anio,fecha,area_nombre,solicitante_nombre,proyecto_id',
            'items.unidadMedida:id,nombre,abreviatura',
            'aprobaciones',
            'envioAlmacen',
            'valorizacion',
            'valorizacionAlimentacion',
            'valorizacionHospedaje',
            'items.envioAlmacenItem',
        ]);
        $e = $o->envioAlmacen;
        $v = $o->valorizacion;
        $a = $o->valorizacionAlimentacion ?? $o->valorizacionHospedaje;
        $zona = Requerimiento::ZONA;
        $creado = $o->created_at?->copy()->setTimezone($zona);

        return [
            'id' => $o->id,
            'numero' => $o->numero,
            'correlativo' => $o->correlativo,
            'anio' => $o->anio,
            'fecha' => $o->fecha?->format('Y-m-d'),
            'estado' => $o->estado,
            'estado_texto' => Orden::ESTADOS[$o->estado] ?? $o->estado,
            'editable' => $o->editable(),
            'tipo_orden' => $o->tipoOrden ? ['id' => $o->tipoOrden->id, 'nombre' => $o->tipoOrden->nombre, 'abreviatura' => $o->tipoOrden->abreviatura] : null,
            'titulo' => 'ORDEN DE '.($o->tipoOrden?->nombre ?? ''),
            'empresa' => $o->empresa ? [
                'razon_social' => $o->empresa->razon_social, 'ruc' => $o->empresa->ruc, 'direccion' => $o->empresa->direccion,
                'correo' => $o->empresa->correo, 'telefono' => $o->empresa->telefono, 'logo_url' => $o->empresa->logo_url,
            ] : null,
            'proveedor' => $o->proveedor ? [
                'id' => $o->proveedor->id, 'razon_social' => $o->proveedor->razon_social, 'ruc' => $o->proveedor->ruc,
                'direccion' => trim($o->proveedor->direccion.' '.collect([$o->proveedor->distrito, $o->proveedor->provincia, $o->proveedor->departamento])->filter()->implode(' - ')),
                'celular' => $o->proveedor->celular, 'correo' => $o->proveedor->correo, 'codigo' => $o->proveedor->codigo_texto,
            ] : null,
            'ambito' => $o->proyecto_id ? 'proyecto' : 'corporativo',
            'proyecto' => $o->proyecto ? [
                'id' => $o->proyecto->id, 'codigo' => $o->proyecto->codigo, 'nombre' => $o->proyecto->nombre,
                'numero_contrato' => $o->proyecto->numero_contrato,
            ] : null,
            'requerimiento' => $o->requerimiento ? [
                'id' => $o->requerimiento->id, 'numero' => $o->requerimiento->numero,
                'fecha' => $o->requerimiento->fecha?->format('Y-m-d'), 'area' => $o->requerimiento->area_nombre,
                'solicitante' => $o->requerimiento->solicitante_nombre,
            ] : null,
            'requerimiento_envio_id' => $o->requerimiento_envio_id,
            // La valorización de la que salió; en la de equipos, con lo que suma o descuenta aparte de las horas.
            'valorizacion' => $a ? ['de' => $o->valorizacion_hospedaje_id ? 'hospedaje' : 'alimentacion', 'id' => $a->id, 'numero' => $a->numero, 'nombre' => $a->nombreCorto(), 'mes' => $o->valorizacion_hospedaje_id ? null : $a->mes_texto, 'desde' => $a->desde->toDateString(), 'hasta' => $a->hasta->toDateString()] : ($v ? ['de' => 'equipos', 'id' => $v->id, 'numero' => $v->numero, 'nombre' => $v->nombreCorto(), 'contrato' => $v->hoja['contrato']['numero'], 'desde' => $v->hoja['desde'], 'hasta' => $v->hoja['hasta']] : null),
            'ajustes' => $o->ajustes ?? [],
            'igv_pct' => $o->igv_pct ?? Orden::IGV * 100,
            // La guía recibida con la que se hizo, si la orden es «después de recibir».
            'recepcion' => $e ? OrdenDesdeRecepcion::guia($e) : null,
            'moneda' => $o->moneda ? ['id' => $o->moneda->id, 'codigo' => $o->moneda->codigo, 'nombre' => $o->moneda->nombre, 'simbolo' => $o->moneda->simbolo] : null,
            'condicion_pago_id' => $o->condicion_pago_id,
            'condicion_pago' => $o->condicion_pago,
            'incluye_igv' => $o->incluye_igv,
            'items' => $o->items->map(fn ($i) => [
                'id' => $i->id,
                'item' => $i->item,
                'requerimiento_item_id' => $i->requerimiento_item_id,
                'requerimiento_item_asignacion_id' => $i->requerimiento_item_asignacion_id,
                'descripcion' => $i->descripcion,
                'unidad' => $i->unidadMedida?->nombre ?? $i->unidad,
                'unidad_abreviatura' => $i->unidadMedida?->abreviatura ?? $i->unidad,
                'cantidad' => (float) $i->cantidad,
                'precio' => (float) $i->precio,
                'total' => (float) $i->total,
                'cotizacion_precio_envio_id' => $i->cotizacion_precio_envio_id,
                'acordado' => $e && $i->envioAlmacenItem ? OrdenDesdeRecepcion::acordado($i->envioAlmacenItem, $e) : null,
                'vigente' => $i->vigente,
            ])->values()->all(),
            'subtotal' => (float) $o->subtotal,
            'igv' => (float) $o->igv,
            'total' => (float) $o->total,
            'total_letras' => NumeroLetras::monto((float) $o->total, $o->moneda?->codigo ?? 'PEN', $o->moneda?->nombre),
            'terminos' => $o->terminos ?? [],
            'elaborado' => [
                'nombre' => $o->elaborado_nombre, 'cargo' => $o->elaborado_cargo,
                'fecha' => $creado?->format('d/m/Y'), 'hora' => $creado?->format('h:i a'),
            ],
            'modo_aprobacion' => $o->modo_aprobacion,
            // Firmas que lleva: las del modo con que se mandó a aprobar o, si aún no se manda, la configuración de hoy.
            'modo_firmas' => $o->modo_aprobacion ?? AprobacionOrdenes::modo($o->empresa_id),
            'pendiente_de' => $o->pendienteDe(),
            'firmas' => $o->firmas(),
            'ronda' => $o->ronda,
            'motivo_rechazo' => $o->motivo_rechazo,
            'rechazada_en' => $o->rechazada_en?->toIso8601String(),
            'aprobada_en' => $o->aprobada_en?->toIso8601String(),
            'enviada_aprobacion_en' => $o->enviada_aprobacion_en?->toIso8601String(),
            'enviada_proveedor_en' => $o->enviada_proveedor_en?->toIso8601String(),
            // Envío al proveedor: correo con el PDF, WhatsApp y cuándo la vio en su portal.
            'correo_enviado_en' => $o->correo_enviado_en?->toIso8601String(),
            'correo_error' => $o->correo_error,
            'whatsapp_en' => $o->whatsapp_en?->toIso8601String(),
            'whatsapp_valido' => EnvioRequerimientoController::numeroWhatsapp($o->proveedor?->celular) !== null,
            'vista_proveedor_en' => $o->vista_proveedor_en?->toIso8601String(),
            'motivo_anulacion' => $o->motivo_anulacion,
            'anulada_en' => $o->anulada_en?->toIso8601String(),
            'historial' => $o->aprobaciones->map(fn ($a) => [
                'ronda' => $a->ronda, 'quien' => $a->quien, 'decision' => $a->decision, 'motivo' => $a->motivo,
                'nombre' => $a->nombre, 'cargo' => $a->cargo, 'decidido_en' => $a->decidido_en?->toIso8601String(),
            ])->values()->all(),
        ];
    }

    /**
     * Estado de la aprobación de cada uno en la ronda vigente, para la lista:
     * null (no le toca), «pendiente», «aprobado» o «rechazado».
     *
     * @return array{administrador: ?string, gerente: ?string, fecha: ?string}
     */
    public static function estadoAprobacion(Orden $o): array
    {
        $r = ['administrador' => null, 'gerente' => null, 'fecha' => $o->aprobada_en?->toIso8601String()];
        if ($o->ronda < 1 || $o->modo_aprobacion === null) {
            return $r;
        }
        $decisiones = $o->aprobaciones->where('ronda', $o->ronda)->keyBy('quien');
        foreach (['administrador', 'gerente'] as $quien) {
            $usa = $quien === 'administrador' ? AprobacionOrdenes::usaAdministrador($o->modo_aprobacion) : AprobacionOrdenes::usaGerente($o->modo_aprobacion);
            if (! $usa) {
                continue;
            }
            $r[$quien] = $decisiones->get($quien)?->decision ?? ($o->estado === Orden::POR_APROBAR ? 'pendiente' : null);
        }

        return $r;
    }
}
