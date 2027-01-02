<?php

namespace App\Http\Controllers;

use App\Mail\OrdenProveedorMail;
use App\Models\Comprobante;
use App\Models\CondicionPago;
use App\Models\CuentaEmpleado;
use App\Models\Empleado;
use App\Models\EnvioAlmacen;
use App\Models\Moneda;
use App\Models\Orden;
use App\Models\OrdenItem;
use App\Models\Proveedor;
use App\Models\Requerimiento;
use App\Models\RequerimientoEnvio;
use App\Models\RequerimientoItemAsignacion as Asignacion;
use App\Models\TerminoOrden;
use App\Models\TipoRequerimiento;
use App\Services\AprobacionOrdenes;
use App\Services\ControlCorporativo;
use App\Services\CorreoEmpresa;
use App\Services\FueraPresupuesto;
use App\Services\OrdenDesdeAlimentacion;
use App\Services\OrdenDesdeHospedaje;
use App\Services\OrdenDesdeRecepcion;
use App\Services\OrdenDesdeValorizacion;
use App\Services\OrdenFormato;
use App\Services\OrdenPdf;
use App\Services\PreciosSugeridos;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * «Elaborar orden» (Logística, Bloque E2), según la hoja del usuario:
 * 1) generar la orden con los productos que el proveedor ya atendió (OK),
 * 2) el número sale solo (correlativo por tipo de orden y año) y la fecha
 * es la de hoy, 3) ver la orden con el modelo. Luego el logístico la manda
 * a aprobar (gerente y/o administrador, según la configuración). Si se la
 * rechazan, la corrige y la manda otra vez. Se puede anular.
 *
 * Si el requerimiento genera la orden «después de recibir», sale una orden
 * por guía con lo que el almacén recibió conforme (OrdenDesdeRecepcion).
 * La valorización de equipos (o de alimentación) que el proveedor aprobó genera su orden de
 * servicio con los montos ya fijos (OrdenDesdeValorizacion).
 */
class OrdenController extends Controller
{
    /** Requerimientos en los que el proveedor pudo haber atendido productos. */
    private const CON_ATENDIDOS = [Requerimiento::ENVIADO, Requerimiento::OBSERVADO, Requerimiento::PARCIAL, Requerimiento::ATENDIDO];

    public function opciones(Request $request)
    {
        $empresaId = $this->cuenta($request)->empresa_id;

        return response()->json([
            'monedas' => Moneda::where('empresa_id', $empresaId)->where('activo', true)->orderBy('id')->get(['id', 'codigo', 'nombre', 'simbolo']),
            'condiciones_pago' => CondicionPago::where('empresa_id', $empresaId)->where('activo', true)->orderBy('id')->get(['id', 'nombre']),
            'estados' => collect(Orden::ESTADOS)->map(fn ($t, $v) => ['valor' => $v, 'texto' => $t])->values(),
            'modo_aprobacion' => AprobacionOrdenes::modo($empresaId),
        ]);
    }

    /**
     * Pendientes de orden: por requerimiento y proveedor, los productos que
     * el proveedor ya atendió y aún no están en una orden vigente; y por
     * guía, lo que el almacén recibió conforme sin orden.
     */
    public function porGenerar(Request $request)
    {
        $request->validate(['buscar' => ['nullable', 'string', 'max:100']]);
        $empresaId = $this->cuenta($request)->empresa_id;

        return response()->json(['data' => $this->pendientes($empresaId, trim((string) $request->query('buscar')))]);
    }

    public function index(Request $request)
    {
        $request->validate([
            'estado' => ['nullable', Rule::in(array_keys(Orden::ESTADOS))],
            'buscar' => ['nullable', 'string', 'max:100'],
            'por_pagina' => ['nullable', 'integer', 'min:5', 'max:100'],
        ]);
        $empresaId = $this->cuenta($request)->empresa_id;
        $base = Orden::where('empresa_id', $empresaId)->when(trim((string) $request->query('buscar')), fn ($q, $t) => $this->buscar($q, $t));

        $pagina = (clone $base)
            ->when($request->query('estado'), fn ($q, $e) => $q->where('estado', $e))
            ->with(['tipoOrden:id,nombre,abreviatura', 'proveedor:id,codigo,ruc,razon_social', 'moneda:id,codigo,simbolo',
                'proyecto:id,codigo', 'requerimiento:id,correlativo,codigo_area,anio,fecha', 'valorizacion:id,numero', 'valorizacionAlimentacion:id,numero', 'valorizacionHospedaje:id,numero', 'aprobaciones', 'envioAlmacen:id,guia_serie,guia_numero'])
            ->orderByDesc('id')
            ->paginate((int) ($request->query('por_pagina') ?: 20));

        return response()->json([
            'data' => collect($pagina->items())->map(fn (Orden $o) => $this->fila($o))->values(),
            'total' => $pagina->total(),
            'pagina' => $pagina->currentPage(),
            'por_pagina' => $pagina->perPage(),
            'conteo' => (clone $base)->selectRaw('estado, count(*) as n')->groupBy('estado')->pluck('n', 'estado'),
            'por_generar' => count($this->pendientes($empresaId, '')),
        ]);
    }

    /** Datos para generar una orden de un requerimiento y proveedor. */
    public function preparar(Request $request, RequerimientoEnvio $envio)
    {
        $empresaId = $this->cuenta($request)->empresa_id;
        $req = $envio->requerimiento()->with(['tipoRequerimiento.tipoOrden:id,nombre,abreviatura,activo', 'proyecto:id,codigo,nombre,numero_contrato'])->first();
        abort_unless($req && $req->empresa_id === $empresaId, 404);
        $this->verificarMomento($req);

        return $this->datosParaGenerar($req, $envio);
    }

    /** Lo mismo que `preparar`, con lo que el almacén recibió conforme en una guía. */
    public function prepararRecibido(Request $request, EnvioAlmacen $envioAlmacen)
    {
        abort_unless($envioAlmacen->empresa_id === $this->cuenta($request)->empresa_id, 404);
        OrdenDesdeRecepcion::verificar($envioAlmacen);
        $req = $envioAlmacen->requerimiento()->with(['tipoRequerimiento.tipoOrden:id,nombre,abreviatura,activo', 'proyecto:id,codigo,nombre,numero_contrato'])->first();

        return $this->datosParaGenerar($req, $envioAlmacen->requerimientoEnvio, $envioAlmacen);
    }

    /** La orden de una valorización de equipos, como quedaría. */
    public function prepararValorizacion(Request $request, int $valorizacion)
    {
        $cuenta = $this->cuenta($request);

        return response()->json(['data' => OrdenDesdeValorizacion::preparar($cuenta->empresa_id, $valorizacion, $this->empleadoLogistica($cuenta))]);
    }

    public function storeValorizacion(Request $request, int $valorizacion)
    {
        $cuenta = $this->cuenta($request);
        $orden = OrdenDesdeValorizacion::generar($cuenta->empresa_id, $valorizacion, $this->condicionPago($request, $cuenta->empresa_id), $this->empleadoLogistica($cuenta));

        return response()->json(['message' => 'Orden '.$orden->numero.' generada.', 'data' => OrdenFormato::detalle($orden->fresh())], 201);
    }

    /** La orden de una valorización de alimentación, como quedaría. */
    public function prepararAlimentacion(Request $request, int $valorizacion)
    {
        $cuenta = $this->cuenta($request);

        return response()->json(['data' => OrdenDesdeAlimentacion::preparar($cuenta->empresa_id, $valorizacion, $this->empleadoLogistica($cuenta))]);
    }

    public function storeAlimentacion(Request $request, int $valorizacion)
    {
        $cuenta = $this->cuenta($request);
        $orden = OrdenDesdeAlimentacion::generar($cuenta->empresa_id, $valorizacion, $this->condicionPago($request, $cuenta->empresa_id), $this->empleadoLogistica($cuenta));

        return response()->json(['message' => 'Orden '.$orden->numero.' generada.', 'data' => OrdenFormato::detalle($orden->fresh())], 201);
    }

    /** La orden de una valorización de hospedaje, como quedaría. */
    public function prepararHospedaje(Request $request, int $valorizacion)
    {
        $cuenta = $this->cuenta($request);

        return response()->json(['data' => OrdenDesdeHospedaje::preparar($cuenta->empresa_id, $valorizacion, $this->empleadoLogistica($cuenta))]);
    }

    public function storeHospedaje(Request $request, int $valorizacion)
    {
        $cuenta = $this->cuenta($request);
        $orden = OrdenDesdeHospedaje::generar($cuenta->empresa_id, $valorizacion, $this->condicionPago($request, $cuenta->empresa_id), $this->empleadoLogistica($cuenta));

        return response()->json(['message' => 'Orden '.$orden->numero.' generada.', 'data' => OrdenFormato::detalle($orden->fresh())], 201);
    }

    private function condicionPago(Request $request, int $empresaId): CondicionPago
    {
        $data = $request->validate(['condicion_pago_id' => ['required', 'integer', Rule::exists('condiciones_pago', 'id')->where('empresa_id', $empresaId)->where('activo', true)]], [
            'condicion_pago_id.required' => 'Elige la condición de pago.', 'condicion_pago_id.exists' => 'Esa condición de pago no existe o está inactiva.',
        ]);

        return CondicionPago::find($data['condicion_pago_id']);
    }

    private function datosParaGenerar(Requerimiento $req, RequerimientoEnvio $envio, ?EnvioAlmacen $recibido = null)
    {
        $empresaId = $req->empresa_id;
        $envio->load('proveedor:id,codigo,ruc,razon_social,direccion,celular,correo');

        $libres = $this->asignacionesLibres($envio, null, $recibido);
        $sugeridos = PreciosSugeridos::para($empresaId, $envio->proveedor_id, $libres->map(fn ($a) => $a->item));
        $tipoOrden = $req->tipoRequerimiento?->tipoOrden;
        $monedaSugerida = $recibido?->moneda_id ?? PreciosSugeridos::moneda($empresaId, collect($sugeridos)->flatten(1));

        $empresa = $req->empresa()->first(['id', 'razon_social', 'ruc', 'direccion', 'correo', 'telefono', 'logo_path']);

        return response()->json(['data' => [
            'requerimiento_envio_id' => $envio->id,
            'recepcion' => $recibido ? OrdenDesdeRecepcion::guia($recibido) : null,
            'incluye_igv' => $recibido?->incluye_igv ?? true,
            'empresa' => ['razon_social' => $empresa->razon_social, 'ruc' => $empresa->ruc, 'direccion' => $empresa->direccion,
                'correo' => $empresa->correo, 'telefono' => $empresa->telefono, 'logo_url' => $empresa->logo_url],
            'requerimiento' => [
                'id' => $req->id, 'numero' => $req->numero, 'fecha' => $req->fecha?->format('Y-m-d'),
                'ambito' => $req->proyecto_id ? 'proyecto' : 'corporativo', 'area' => $req->area_nombre,
                'proyecto' => $req->proyecto ? ['codigo' => $req->proyecto->codigo, 'nombre' => $req->proyecto->nombre, 'numero_contrato' => $req->proyecto->numero_contrato] : null,
                'estado' => $req->estado,
            ],
            'proveedor' => $envio->proveedor ? [
                'id' => $envio->proveedor->id, 'codigo' => $envio->proveedor->codigo_texto, 'ruc' => $envio->proveedor->ruc,
                'razon_social' => $envio->proveedor->razon_social,
            ] : null,
            'tipo_orden' => $tipoOrden ? ['id' => $tipoOrden->id, 'nombre' => $tipoOrden->nombre, 'abreviatura' => $tipoOrden->abreviatura] : null,
            'terminos' => $tipoOrden ? TerminoOrden::textosDe($tipoOrden->id) : [],
            'moneda_sugerida' => $monedaSugerida ? (int) $monedaSugerida : null,
            'items' => $libres->map(fn ($a) => [
                'asignacion_id' => $a->id,
                'requerimiento_item_id' => $a->item->id,
                'item' => $a->item->item,
                'descripcion' => $a->item->descripcion,
                'unidad' => $a->item->unidadMedida?->nombre,
                'unidad_abreviatura' => $a->item->unidadMedida?->abreviatura,
                'cantidad' => (float) ($a->cantidad_orden ?? $a->item->cantidad),
                'acordado' => $a->acordado,
                'atendido_en' => $a->atendido_en?->toIso8601String(),
                'sugeridos' => array_values($sugeridos[$a->item->id] ?? []),
            ])->values(),
        ]]);
    }

    /** «Generar orden»: crea la orden (borrador) con número y fecha automáticos. */
    public function store(Request $request)
    {
        $cuenta = $this->cuenta($request);
        $empresaId = $cuenta->empresa_id;
        $data = $this->validar($request, $empresaId, true);
        $recibido = isset($data['envio_almacen_id']) ? EnvioAlmacen::where('empresa_id', $empresaId)->find($data['envio_almacen_id']) : null;
        abort_if(isset($data['envio_almacen_id']) && ! $recibido, 404, 'Esa guía no existe.');
        if ($recibido) {
            OrdenDesdeRecepcion::verificar($recibido);
        }
        $envio = RequerimientoEnvio::with('requerimiento.tipoRequerimiento')->find($recibido?->requerimiento_envio_id ?? $data['requerimiento_envio_id']);
        abort_unless($envio && $envio->requerimiento?->empresa_id === $empresaId, 404, 'Ese envío no existe.');
        $req = $envio->requerimiento;
        $tipoOrdenId = $req->tipoRequerimiento?->tipo_orden_id;
        if (! $tipoOrdenId) {
            throw ValidationException::withMessages(['requerimiento_envio_id' => ['El tipo de requerimiento '.$req->tipoRequerimiento?->nombre.' no tiene tipo de orden. Configúralo en «Tipos de requerimiento».']]);
        }
        $logistico = $this->empleadoLogistica($cuenta);

        try {
            $orden = DB::transaction(function () use ($data, $envio, $recibido, $req, $tipoOrdenId, $empresaId, $logistico) {
                Requerimiento::whereKey($req->id)->lockForUpdate()->first();
                $actual = $req->fresh();
                abort_unless(in_array($actual->estado, self::CON_ATENDIDOS, true), 409, 'Este requerimiento ya no admite órdenes.');
                if (! $recibido) {
                    $this->verificarMomento($actual);
                }
                $asignaciones = $this->asignacionesElegidas($envio, $data['items'], null, $recibido);
                $hoy = now()->setTimezone(Requerimiento::ZONA);
                $cond = CondicionPago::find($data['condicion_pago_id']);

                $orden = new Orden;
                $orden->forceFill([
                    'empresa_id' => $empresaId,
                    'tipo_orden_id' => $tipoOrdenId,
                    'anio' => (int) $hoy->format('Y'),
                    'correlativo' => Orden::siguienteCorrelativo($empresaId, $tipoOrdenId, (int) $hoy->format('Y')),
                    'fecha' => $hoy->format('Y-m-d'),
                    'requerimiento_id' => $req->id,
                    'requerimiento_envio_id' => $envio->id,
                    'envio_almacen_id' => $recibido?->id,
                    'proveedor_id' => $envio->proveedor_id,
                    'proyecto_id' => $req->proyecto_id,
                    'moneda_id' => $data['moneda_id'],
                    'condicion_pago_id' => $cond->id,
                    'condicion_pago' => $cond->nombre,
                    'incluye_igv' => (bool) $data['incluye_igv'],
                    'terminos' => TerminoOrden::textosDe($tipoOrdenId),
                    'empleado_id' => $logistico->id,
                    'elaborado_nombre' => $logistico->nombre_completo,
                    'elaborado_cargo' => mb_strtoupper($logistico->area?->nombre ?? 'LOGÍSTICO'),
                ])->save();
                $this->guardarItems($orden, $asignaciones, $data['items']);
                $orden->recalcularTotales();

                return $orden;
            });
        } catch (UniqueConstraintViolationException $e) {
            throw ValidationException::withMessages(['items' => ['Algún producto ya está en otra orden. Vuelve a cargar la lista.']]);
        }

        return response()->json(['message' => 'Orden '.$orden->numero.' generada.', 'data' => OrdenFormato::detalle($orden->fresh())], 201);
    }

    public function show(Request $request, Orden $orden)
    {
        $this->verificarEmpresa($request, $orden);
        $detalle = OrdenFormato::detalle($orden) + ['por_decidir' => FueraPresupuesto::detienen($orden),
            // Sin montos: el presupuesto lo ven el gerente y el administrador corporativo.
            'pasa_corporativo' => $orden->editable() || $orden->estado === Orden::POR_APROBAR ? array_map(fn ($x) => "{$x['codigo']} · {$x['item']} {$x['nombre']}", ControlCorporativo::excede($orden)) : []];
        // Para editar: los productos libres del mismo proveedor y requerimiento.
        if ($orden->editable() && ! $orden->deValorizacion()) {
            $envio = $orden->envio;
            $enOrden = $orden->items->pluck('requerimiento_item_asignacion_id')->all();
            $libres = $this->asignacionesLibres($envio, null, $orden->envioAlmacen)->reject(fn ($a) => in_array($a->id, $enOrden, true))->values();
            $itemsOrden = $orden->items()->with('requerimientoItem')->get()->map(fn ($i) => $i->requerimientoItem);
            $sugeridos = PreciosSugeridos::para($orden->empresa_id, $orden->proveedor_id, $libres->map(fn ($a) => $a->item)->concat($itemsOrden));
            foreach ($detalle['items'] as $k => $it) {
                $detalle['items'][$k]['sugeridos'] = array_values($sugeridos[$it['requerimiento_item_id']] ?? []);
            }
            $detalle['disponibles'] = $libres->map(fn ($a) => [
                'asignacion_id' => $a->id, 'requerimiento_item_id' => $a->item->id, 'item' => $a->item->item,
                'descripcion' => $a->item->descripcion, 'unidad' => $a->item->unidadMedida?->nombre,
                'unidad_abreviatura' => $a->item->unidadMedida?->abreviatura, 'cantidad' => (float) ($a->cantidad_orden ?? $a->item->cantidad),
                'acordado' => $a->acordado,
                'sugeridos' => array_values($sugeridos[$a->item->id] ?? []),
            ])->values()->all();
        }

        $detalle['correo_configurado'] = $orden->empresa->tieneCorreoEnvio();

        return response()->json(['data' => $detalle]);
    }

    /** Corregir una orden en borrador o rechazada: productos, precios, moneda, condición, IGV. */
    public function update(Request $request, Orden $orden)
    {
        $this->verificarEmpresa($request, $orden);
        if ($orden->deValorizacion()) {
            return $this->updateValorizacion($request, $orden);
        }
        $data = $this->validar($request, $orden->empresa_id, false);

        try {
            DB::transaction(function () use ($orden, $data) {
                $o = Orden::whereKey($orden->id)->lockForUpdate()->first();
                abort_unless($o->editable(), 409, 'Esta orden ya no se puede cambiar (está '.mb_strtolower(Orden::ESTADOS[$o->estado]).').');
                Requerimiento::whereKey($o->requerimiento_id)->lockForUpdate()->first();
                $asignaciones = $this->asignacionesElegidas($o->envio, $data['items'], $o->id, $o->envioAlmacen);
                $cond = CondicionPago::find($data['condicion_pago_id']);
                $o->forceFill([
                    'moneda_id' => $data['moneda_id'],
                    'condicion_pago_id' => $cond->id,
                    'condicion_pago' => $cond->nombre,
                    'incluye_igv' => (bool) $data['incluye_igv'],
                ])->save();
                $o->items()->delete();
                $this->guardarItems($o, $asignaciones, $data['items']);
                $o->recalcularTotales();
            });
        } catch (UniqueConstraintViolationException $e) {
            throw ValidationException::withMessages(['items' => ['Algún producto ya está en otra orden. Vuelve a cargar la orden.']]);
        }

        return response()->json(['message' => 'Orden guardada.', 'data' => OrdenFormato::detalle($orden->fresh())]);
    }

    /** En la de una valorización solo cambia la condición de pago: los montos los aprobó el proveedor. */
    private function updateValorizacion(Request $request, Orden $orden)
    {
        $cond = $this->condicionPago($request, $orden->empresa_id);
        DB::transaction(function () use ($orden, $cond) {
            $o = Orden::whereKey($orden->id)->lockForUpdate()->first();
            abort_unless($o->editable(), 409, 'Esta orden ya no se puede cambiar (está '.mb_strtolower(Orden::ESTADOS[$o->estado]).').');
            $o->forceFill(['condicion_pago_id' => $cond->id, 'condicion_pago' => $cond->nombre])->save();
        });

        return response()->json(['message' => 'Orden guardada.', 'data' => OrdenFormato::detalle($orden->fresh())]);
    }

    /** «Enviar orden a gerencia o administrador para la aprobación». */
    public function enviarAprobacion(Request $request, Orden $orden)
    {
        $this->verificarEmpresa($request, $orden);
        $modo = AprobacionOrdenes::modo($orden->empresa_id);
        DB::transaction(function () use ($orden, $modo) {
            $o = Orden::whereKey($orden->id)->lockForUpdate()->first();
            abort_unless($o->editable(), 409, 'Esta orden ya se mandó a aprobar.');
            abort_if($o->items()->count() === 0, 422, 'La orden no tiene productos.');
            $o->mandarAAprobar($modo);
            $o->save();
        });
        $orden->refresh();
        FueraPresupuesto::aplicarCentros($orden);
        $sinAdmin = AprobacionOrdenes::usaAdministrador($modo)
            && ! AprobacionOrdenes::administradoresPara($orden->empresa_id, $orden->proyecto_id)->exists();

        return response()->json([
            'message' => 'Orden '.$orden->numero.' enviada a aprobación.',
            'aviso' => $sinAdmin ? ($orden->proyecto_id
                ? 'Este proyecto no tiene un administrador de obra con acceso al sistema: la orden esperará hasta que el gerente le dé acceso a uno.'
                : 'No hay un administrador corporativo con acceso al sistema: la orden esperará hasta que el gerente le dé acceso a uno.') : null,
            'data' => OrdenFormato::detalle($orden),
        ]);
    }

    public function anular(Request $request, Orden $orden)
    {
        $this->verificarEmpresa($request, $orden);
        $data = $request->validate(['motivo' => ['required', 'string', 'max:300']], [
            'motivo.required' => 'Escribe por qué anulas la orden.',
        ]);
        $motivo = mb_strtoupper(preg_replace('/\s+/u', ' ', trim($data['motivo'])));
        if ($motivo === '') {
            throw ValidationException::withMessages(['motivo' => ['Escribe por qué anulas la orden.']]);
        }
        DB::transaction(function () use ($orden, $motivo) {
            $o = Orden::whereKey($orden->id)->lockForUpdate()->first();
            abort_if($o->estado === Orden::ANULADA, 409, 'La orden ya está anulada.');
            // Si ya se mandó material al almacén, primero se anulan esos envíos (Bloque F).
            abort_if($o->enviosAlmacen()->where('estado', '<>', EnvioAlmacen::ANULADO)->exists(), 409,
                'Esta orden tiene envíos a almacén: anúlalos o bórralos primero en «Envío a almacén».');
            // Lo ya recibido no la detiene, pero sí lo que el proveedor ya facturó con ella.
            abort_if(($o->envio_almacen_id || $o->deValorizacion()) && $o->comprobantes()->where('estado', '<>', Comprobante::ANULADO)->exists(), 409,
                'El proveedor ya registró un comprobante de esta orden: primero debe anularlo.');
            $o->anular($motivo);
        });

        return response()->json(['message' => 'Orden anulada.', 'data' => OrdenFormato::detalle($orden->fresh())]);
    }

    /** El PDF de la orden (con el modelo del usuario). */
    public function pdf(Request $request, Orden $orden, OrdenPdf $pdf)
    {
        $this->verificarEmpresa($request, $orden);

        return $pdf->generar($orden);
    }

    /**
     * «Enviar a proveedor»: la orden aprobada pasa a «enviada» y el proveedor
     * ya la ve en su portal. Además se le manda el correo con el PDF (si el
     * gerente configuró el «Correo de envío»); si el correo falla, la orden
     * igual queda enviada y se puede reintentar con «Reenviar correo».
     * WhatsApp se abre aparte (botón), porque lo abre el navegador.
     */
    public function enviarProveedor(Request $request, Orden $orden, CorreoEmpresa $correo)
    {
        $this->verificarEmpresa($request, $orden);
        DB::transaction(function () use ($orden) {
            $o = Orden::whereKey($orden->id)->lockForUpdate()->first();
            abort_if($o->estado === Orden::ENVIADA, 409, 'Esta orden ya se envió al proveedor. Puedes reenviar el correo o avisarle por WhatsApp.');
            abort_unless($o->estado === Orden::APROBADA, 409, 'Solo se envía al proveedor una orden aprobada (esta está '.mb_strtolower(Orden::ESTADOS[$o->estado]).').');
            $o->marcarEnviada();
            $o->save();
        });
        $orden->refresh();
        $resultado = ['configurado' => $orden->empresa->tieneCorreoEnvio(), 'enviado' => false, 'error' => null];
        if ($resultado['configurado']) {
            $resultado['error'] = $correo->enviarOrden($orden);
            $resultado['enviado'] = $resultado['error'] === null;
        }
        $orden->refresh();
        $texto = 'Orden '.$orden->numero.' enviada: '.$orden->proveedor->razon_social.' ya la ve en su portal'
            .($resultado['enviado'] ? ' y le llegó el correo con el PDF.' : '.');

        return response()->json(['message' => $texto, 'correo' => $resultado, 'data' => $this->detalleEnvio($orden)]);
    }

    /** «Reenviar correo»: otra vez el correo con el PDF a una orden ya enviada. */
    public function correo(Request $request, Orden $orden, CorreoEmpresa $correo)
    {
        $this->verificarEmpresa($request, $orden);
        abort_unless($orden->estado === Orden::ENVIADA, 409, 'Primero envía la orden al proveedor.');
        abort_unless($orden->empresa->tieneCorreoEnvio(), 409, 'El gerente aún no configuró el «Correo de envío» de la empresa: avisa al proveedor por WhatsApp.');
        $error = $correo->enviarOrden($orden);
        if ($error !== null) {
            throw ValidationException::withMessages(['correo' => [$error]]);
        }

        return response()->json(['message' => "Correo enviado a {$orden->proveedor->correo}.", 'data' => $this->detalleEnvio($orden->fresh())]);
    }

    /** Abre WhatsApp con el mensaje ya escrito al celular del proveedor (y lo registra). */
    public function whatsapp(Request $request, Orden $orden)
    {
        $this->verificarEmpresa($request, $orden);
        abort_unless($orden->estado === Orden::ENVIADA, 409, 'Primero envía la orden al proveedor.');
        $proveedor = $orden->proveedor;
        $numero = EnvioRequerimientoController::numeroWhatsapp($proveedor->celular);
        if ($numero === null) {
            throw ValidationException::withMessages(['celular' => ["El celular de {$proveedor->razon_social} no es válido ({$proveedor->celular}). Pídele que lo corrija en sus datos generales."]]);
        }
        $orden->forceFill(['whatsapp_en' => now()])->save();

        return response()->json([
            'url' => 'https://wa.me/'.$numero.'?text='.rawurlencode(self::mensajeWhatsapp($orden)),
            'data' => $this->detalleEnvio($orden->fresh()),
        ]);
    }

    /** «Hola PEPITO SAC, te hemos enviado la Orden de Compra N° 00001-2026, para tu atención. …» */
    public static function mensajeWhatsapp(Orden $orden): string
    {
        return "Hola {$orden->proveedor->razon_social}, te hemos enviado la ".OrdenProveedorMail::nombreOrden($orden)." N° {$orden->numero}, para tu atención."
            .' Ingresa a tu portal de proveedor para verla: '.rtrim(config('app.frontend_url'), '/').'/login?actor=proveedor';
    }

    private function detalleEnvio(Orden $orden): array
    {
        return OrdenFormato::detalle($orden) + ['correo_configurado' => $orden->empresa->tieneCorreoEnvio()];
    }

    // ------------------------------------------------------------------

    /** Si el requerimiento genera la orden «después de recibir», no se hace con lo pedido. */
    private function verificarMomento(Requerimiento $req): void
    {
        abort_if($req->orden_momento === TipoRequerimiento::ORDEN_DESPUES, 409,
            'Este requerimiento genera la orden después de recibir el material: mándalo al almacén en «Envío a almacén» y, cuando lo reciban conforme, saldrá aquí por cada guía.');
    }

    private function validar(Request $request, int $empresaId, bool $nueva): array
    {
        return $request->validate([
            'requerimiento_envio_id' => $nueva ? ['required_without:envio_almacen_id', 'prohibits:envio_almacen_id', 'integer'] : ['prohibited'],
            'envio_almacen_id' => $nueva ? ['integer'] : ['prohibited'],
            'moneda_id' => ['required', 'integer', Rule::exists('monedas', 'id')->where('empresa_id', $empresaId)->where('activo', true)],
            'condicion_pago_id' => ['required', 'integer', Rule::exists('condiciones_pago', 'id')->where('empresa_id', $empresaId)->where('activo', true)],
            'incluye_igv' => ['required', 'boolean'],
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.asignacion_id' => ['required', 'integer', 'distinct'],
            'items.*.precio' => ['required', 'numeric', 'gt:0', 'max:9999999999'],
            'items.*.cotizacion_precio_envio_id' => ['nullable', 'integer'],
        ], [
            'moneda_id.required' => 'Elige la moneda.',
            'moneda_id.exists' => 'Esa moneda no existe o está inactiva.',
            'condicion_pago_id.required' => 'Elige la condición de pago.',
            'condicion_pago_id.exists' => 'Esa condición de pago no existe o está inactiva.',
            'items.required' => 'Marca al menos un producto.',
            'items.min' => 'Marca al menos un producto.',
            'items.*.precio.required' => 'Escribe el precio.',
            'items.*.precio.numeric' => 'El precio debe ser un número.',
            'items.*.precio.gt' => 'El precio debe ser mayor que 0.',
            'items.*.asignacion_id.distinct' => 'Producto repetido.',
        ]);
    }

    /**
     * Verifica que los productos elegidos sean del envío, estén atendidos y
     * libres (o ya sean de esta orden), y que el precio de lista sirva.
     *
     * @return Collection<int, Asignacion> por asignacion_id
     */
    private function asignacionesElegidas(RequerimientoEnvio $envio, array $items, ?int $ordenId = null, ?EnvioAlmacen $recibido = null): Collection
    {
        $ids = collect($items)->pluck('asignacion_id')->map(fn ($v) => (int) $v)->all();
        $libres = $this->asignacionesLibres($envio, $ordenId, $recibido)->keyBy('id');
        $errores = [];
        foreach ($items as $k => $it) {
            if (! $libres->has((int) $it['asignacion_id'])) {
                $errores["items.$k.asignacion_id"] = [$recibido
                    ? 'Este producto de la guía no está conforme o ya está en otra orden.'
                    : 'Este producto no está atendido por el proveedor o ya está en otra orden.'];
            }
        }
        $req = $envio->requerimiento;
        foreach ($items as $k => $it) {
            if (! empty($it['cotizacion_precio_envio_id'])
                && ! PreciosSugeridos::valido((int) $it['cotizacion_precio_envio_id'], $req->empresa_id, $envio->proveedor_id, (int) request('moneda_id'))) {
                $errores["items.$k.cotizacion_precio_envio_id"] = ['Ese precio de lista no es de este proveedor y moneda, o ya no está aprobado.'];
            }
        }
        if ($errores) {
            throw ValidationException::withMessages($errores);
        }

        return $libres->only($ids);
    }

    private function guardarItems(Orden $orden, Collection $asignaciones, array $items): void
    {
        // En el orden de los productos del requerimiento.
        $porId = collect($items)->keyBy(fn ($it) => (int) $it['asignacion_id']);
        $n = 0;
        foreach ($asignaciones->sortBy(fn ($a) => $a->item->item) as $a) {
            $it = $porId[$a->id];
            $oi = new OrdenItem;
            $oi->forceFill([
                'orden_id' => $orden->id,
                'item' => ++$n,
                'requerimiento_item_id' => $a->item->id,
                'requerimiento_item_asignacion_id' => $a->id,
                'envio_almacen_item_id' => $a->envio_almacen_item_id,
                'material_id' => $a->item->material_id,
                'descripcion' => $a->item->descripcion,
                'unidad_medida_id' => $a->item->unidad_medida_id,
                'cantidad' => $a->cantidad_orden ?? $a->item->cantidad,
                'precio' => round((float) $it['precio'], 4),
                'total' => 0,
                'cotizacion_precio_envio_id' => $it['cotizacion_precio_envio_id'] ?? null,
            ])->save();
        }
    }

    /**
     * Productos atendidos de ese proveedor en ese requerimiento que no están
     * en una orden vigente (o están en la orden $ordenId). Con $recibido, los
     * que llegaron conformes en esa guía.
     */
    private function asignacionesLibres(RequerimientoEnvio $envio, ?int $ordenId = null, ?EnvioAlmacen $recibido = null): Collection
    {
        if ($recibido) {
            return OrdenDesdeRecepcion::asignaciones($recibido, $ordenId);
        }

        return Asignacion::where('requerimiento_envio_id', $envio->id)
            ->where('estado', Asignacion::ATENDIDO)
            ->whereNotExists(function ($q) use ($ordenId) {
                $q->selectRaw('1')->from('orden_items')
                    ->whereColumn('orden_items.requerimiento_item_id', 'requerimiento_item_asignaciones.requerimiento_item_id')
                    ->where('orden_items.vigente', true)
                    ->when($ordenId, fn ($w) => $w->where('orden_items.orden_id', '<>', $ordenId));
            })
            ->with('item.unidadMedida:id,nombre,abreviatura')
            ->get()
            ->sortBy(fn ($a) => $a->item->item)
            ->values();
    }

    /** Lista «por generar»: primero las guías ya recibidas; luego, un registro por requerimiento y proveedor con productos libres. */
    private function pendientes(int $empresaId, string $buscar): array
    {
        $filas = DB::table('requerimiento_item_asignaciones as a')
            ->join('requerimiento_envios as e', 'e.id', '=', 'a.requerimiento_envio_id')
            ->join('requerimientos as r', 'r.id', '=', 'e.requerimiento_id')
            ->join('proveedores as p', 'p.id', '=', 'e.proveedor_id')
            ->join('tipos_requerimiento as tr', 'tr.id', '=', 'r.tipo_requerimiento_id')
            ->leftJoin('tipos_orden as tor', 'tor.id', '=', 'tr.tipo_orden_id')
            ->leftJoin('proyectos as pr', 'pr.id', '=', 'r.proyecto_id')
            ->where('r.empresa_id', $empresaId)
            ->whereIn('r.estado', self::CON_ATENDIDOS)
            ->where('r.orden_momento', TipoRequerimiento::ORDEN_ANTES)
            ->where('a.estado', Asignacion::ATENDIDO)
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('orden_items')
                ->whereColumn('orden_items.requerimiento_item_id', 'a.requerimiento_item_id')->where('orden_items.vigente', true))
            ->when($buscar !== '', function ($q) use ($buscar) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], mb_strtoupper($buscar)).'%';
                $q->where(fn ($w) => $w->where('p.razon_social', 'like', $like)->orWhere('p.ruc', 'like', $like)
                    ->orWhereRaw("LPAD(r.correlativo::text, 4, '0') || '-' || LPAD(r.codigo_area::text, 4, '0') || '-' || r.anio LIKE ?", [$like]));
            })
            ->groupBy('e.id', 'r.id', 'p.id', 'tor.id', 'pr.id')
            ->orderBy('r.fecha')->orderBy('r.id')->orderBy('p.razon_social')
            ->selectRaw('e.id as envio_id, r.id as requerimiento_id, r.correlativo, r.codigo_area, r.anio, r.fecha, r.estado as requerimiento_estado,
                r.area_nombre, pr.codigo as proyecto_codigo, p.id as proveedor_id, p.ruc, p.razon_social, p.codigo as proveedor_codigo,
                tor.nombre as tipo_orden, tor.abreviatura as tipo_orden_abreviatura, count(*) as productos, max(a.atendido_en) as atendido_en')
            ->get();

        return array_merge(OrdenDesdeRecepcion::pendientes($empresaId, $buscar), OrdenDesdeValorizacion::pendientes($empresaId, $buscar), OrdenDesdeAlimentacion::pendientes($empresaId, $buscar), OrdenDesdeHospedaje::pendientes($empresaId, $buscar), $filas->map(fn ($f) => [
            'envio_id' => $f->envio_id,
            'recepcion' => null,
            'requerimiento_id' => $f->requerimiento_id,
            'requerimiento_numero' => str_pad((string) $f->correlativo, 4, '0', STR_PAD_LEFT).'-'.str_pad((string) $f->codigo_area, 4, '0', STR_PAD_LEFT).'-'.$f->anio,
            'requerimiento_fecha' => $f->fecha,
            'requerimiento_estado' => $f->requerimiento_estado,
            'ambito' => $f->proyecto_codigo ? 'proyecto' : 'corporativo',
            'proyecto' => $f->proyecto_codigo,
            'area' => $f->area_nombre,
            'proveedor' => ['id' => $f->proveedor_id, 'ruc' => $f->ruc, 'razon_social' => $f->razon_social,
                'codigo' => Proveedor::formatoCodigo((int) $f->proveedor_codigo)],
            'tipo_orden' => $f->tipo_orden,
            'tipo_orden_abreviatura' => $f->tipo_orden_abreviatura,
            'productos' => (int) $f->productos,
            'atendido_en' => $f->atendido_en,
        ])->values()->all());
    }

    private function fila(Orden $o): array
    {
        return [
            'id' => $o->id,
            'numero' => $o->numero,
            'fecha' => $o->fecha?->format('Y-m-d'),
            'estado' => $o->estado,
            'estado_texto' => Orden::ESTADOS[$o->estado] ?? $o->estado,
            'tipo_orden' => $o->tipoOrden?->nombre,
            'tipo_orden_abreviatura' => $o->tipoOrden?->abreviatura,
            'requerimiento_id' => $o->requerimiento_id,
            'requerimiento_numero' => $o->origen(),
            'requerimiento_fecha' => $o->requerimiento?->fecha?->format('Y-m-d'),
            'ambito' => $o->proyecto_id ? 'proyecto' : 'corporativo',
            'proyecto' => $o->proyecto?->codigo,
            'proveedor' => $o->proveedor ? ['id' => $o->proveedor->id, 'ruc' => $o->proveedor->ruc, 'razon_social' => $o->proveedor->razon_social,
                'codigo' => $o->proveedor->codigo_texto] : null,
            'moneda' => $o->moneda ? ['codigo' => $o->moneda->codigo, 'simbolo' => $o->moneda->simbolo] : null,
            'total' => (float) $o->total,
            'aprobacion' => OrdenFormato::estadoAprobacion($o),
            'guia_recibida' => $o->envioAlmacen?->guia,
            'de_valorizacion' => $o->deValorizacion(),
            'motivo_rechazo' => $o->estado === Orden::RECHAZADA ? $o->motivo_rechazo : null,
            'enviada_proveedor_en' => $o->enviada_proveedor_en?->toIso8601String(),
            'vista_proveedor_en' => $o->vista_proveedor_en?->toIso8601String(),
        ];
    }

    private function buscar(Builder $q, string $texto): Builder
    {
        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], mb_strtoupper($texto)).'%';
        if (preg_match('/^0*(\d{1,5})(?:-(\d{4}))?$/', $texto, $m)) {
            return $q->where('correlativo', (int) $m[1])->when(isset($m[2]), fn ($w) => $w->where('anio', (int) $m[2]));
        }

        return $q->where(fn ($w) => $w->whereHas('proveedor', fn ($p) => $p->where('razon_social', 'like', $like)->orWhere('ruc', 'like', $like))
            ->orWhereHas('requerimiento', fn ($r) => $r->whereRaw("LPAD(correlativo::text, 4, '0') || '-' || LPAD(codigo_area::text, 4, '0') || '-' || anio LIKE ?", [$like])));
    }

    /** El empleado de Logística que actúa (si trabaja en varios lugares, el primero con Logística). */
    private function empleadoLogistica(CuentaEmpleado $cuenta): Empleado
    {
        return $cuenta->empleadosActivos()->whereHas('area', fn ($q) => $q->whereJsonContains('modulos', 'logistica'))
            ->with('area:id,nombre')->orderBy('id')->firstOrFail();
    }

    private function verificarEmpresa(Request $request, Orden $orden): void
    {
        abort_unless($orden->empresa_id === $this->cuenta($request)->empresa_id, 404);
    }

    private function cuenta(Request $request): CuentaEmpleado
    {
        $cuenta = $request->user();
        abort_unless($cuenta instanceof CuentaEmpleado, 403);

        return $cuenta;
    }
}
