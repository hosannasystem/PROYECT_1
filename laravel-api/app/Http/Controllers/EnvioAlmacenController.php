<?php

namespace App\Http\Controllers;

use App\Models\Almacen;
use App\Models\Comprobante;
use App\Models\CuentaEmpleado;
use App\Models\Empleado;
use App\Models\Empresa;
use App\Models\EnvioAlmacen;
use App\Models\EnvioAlmacenItem;
use App\Models\Moneda;
use App\Models\Orden;
use App\Models\OrdenItem;
use App\Models\RequerimientoEnvio;
use App\Services\CorreoEmpresa;
use App\Services\EnvioSinOrden;
use App\Services\PreciosSugeridos;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * «Envío a almacén» del logístico (Bloque F, hoja «Parte de módulo de
 * logístico»). De una orden ENVIADA al proveedor:
 *
 * - Paso 1 «Verificar el material»: marca los productos (y la cantidad)
 *   que manda el proveedor y elige el almacén (de proyecto, sede central
 *   o tránsito).
 * - Paso 2 «Registrar guía»: serie, número y fecha, a mano.
 * - Paso 3 «Enviar guía a almacén»: sube el PDF de la guía, que va por
 *   correo al «correo de guías» del almacén. El PDF NO se guarda.
 *
 * Si el requerimiento genera la orden «después de recibir», el envío nace
 * sin orden, de lo que atendió el proveedor, y en el paso 1 se registra el
 * precio acordado (App\Services\EnvioSinOrden). El almacén no ve precios.
 *
 * Mientras no se envía, es un borrador (se corrige o se borra). Enviado,
 * queda «en ruta» para el responsable del almacén; se anula solo si el
 * almacén todavía no recibió nada.
 */
class EnvioAlmacenController extends Controller
{
    private const MAX_KB = 10240; // 10 MB

    public function opciones(Request $request)
    {
        $empresaId = $this->cuenta($request)->empresa_id;
        $almacenes = Almacen::where('empresa_id', $empresaId)->where('estado', 'activo')
            ->with(['proyecto:id,codigo,nombre', 'responsable:id,nombre_completo'])
            ->orderByRaw("CASE tipo WHEN 'proyecto' THEN 1 WHEN 'sede_central' THEN 2 ELSE 3 END")->orderBy('nombre')
            ->get()->map(fn (Almacen $a) => self::almacen($a))->values();

        return response()->json([
            'almacenes' => $almacenes,
            'tipos' => collect(Almacen::TIPOS)->map(fn ($t, $v) => ['valor' => $v, 'texto' => $t])->values(),
            'estados' => collect(EnvioAlmacen::ESTADOS)->map(fn ($t, $v) => ['valor' => $v, 'texto' => $t])->values(),
            'estados_item' => collect(EnvioAlmacenItem::ESTADOS)->map(fn ($t, $v) => ['valor' => $v, 'texto' => $t])->values(),
            'correo_envio' => Empresa::find($empresaId)?->tieneCorreoEnvio() ?? false,
            'monedas' => Moneda::where('empresa_id', $empresaId)->where('activo', true)->orderBy('id')->get(['id', 'nombre', 'codigo', 'simbolo']),
        ]);
    }

    /**
     * Órdenes enviadas al proveedor, con lo que falta mandar al almacén y
     * sus envíos. `ver`: pendientes (con algo por mandar o un borrador) | todas.
     */
    public function ordenes(Request $request)
    {
        $request->validate([
            'ver' => ['nullable', Rule::in(['pendientes', 'todas'])],
            'buscar' => ['nullable', 'string', 'max:100'],
            'por_pagina' => ['nullable', 'integer', 'min:5', 'max:100'],
        ]);
        $empresaId = $this->cuenta($request)->empresa_id;
        $buscar = trim((string) $request->query('buscar'));
        // Las hechas con lo recibido, o con una valorización, no tienen nada por mandar.
        $base = Orden::where('empresa_id', $empresaId)->where('estado', Orden::ENVIADA)->whereNull('envio_almacen_id')->whereNull('valorizacion_proveedor_id')->whereNull('valorizacion_alimentacion_id')->whereNull('valorizacion_hospedaje_id')
            ->when($buscar !== '', function ($q) use ($buscar) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], mb_strtoupper($buscar)).'%';
                if (preg_match('/^0*(\d{1,5})(?:-(\d{4}))?$/', $buscar, $m)) {
                    $q->where(fn ($w) => $w->where('correlativo', (int) $m[1])
                        ->orWhereHas('requerimiento', fn ($r) => $r->where('correlativo', (int) $m[1])));
                } else {
                    $q->where(fn ($w) => $w->whereHas('proveedor', fn ($p) => $p->where('razon_social', 'like', $like)->orWhere('ruc', 'like', $like))
                        ->orWhereHas('requerimiento', fn ($r) => $r->whereRaw("LPAD(correlativo::text, 4, '0') || '-' || LPAD(codigo_area::text, 4, '0') || '-' || anio LIKE ?", [$like])
                            ->orWhere('area_nombre', 'like', $like)));
                }
            });
        // Pendiente: algún producto vigente con cantidad sin mandar, o un envío en borrador.
        $sinMandar = fn ($q) => $q->whereExists(fn ($s) => $s->selectRaw('1')->from('orden_items as oi')
            ->whereColumn('oi.orden_id', 'ordenes.id')->where('oi.vigente', true)
            ->whereRaw("oi.cantidad > COALESCE((SELECT SUM(ei.cantidad) FROM envio_almacen_items ei JOIN envios_almacen ea ON ea.id = ei.envio_almacen_id
                WHERE ei.orden_item_id = oi.id AND ea.estado <> 'anulado'), 0)"))
            ->orWhereHas('enviosAlmacen', fn ($e) => $e->where('estado', EnvioAlmacen::BORRADOR));

        $pagina = (clone $base)
            ->when($request->query('ver', 'pendientes') === 'pendientes', fn ($q) => $q->where($sinMandar))
            ->with(['tipoOrden:id,nombre,abreviatura', 'proveedor:id,codigo,ruc,razon_social', 'proyecto:id,codigo',
                'requerimiento:id,correlativo,codigo_area,anio,fecha,area_nombre',
                'items' => fn ($q) => $q->where('vigente', true),
                'enviosAlmacen.almacen:id,nombre,codigo,tipo', 'enviosAlmacen.items:id,envio_almacen_id,estado,comentario,estado_material'])
            ->orderByDesc('enviada_proveedor_en')->orderByDesc('id')
            ->paginate((int) ($request->query('por_pagina') ?: 20));

        $guias = Comprobante::whereIn('orden_id', collect($pagina->items())->pluck('id'))->where('estado', Comprobante::ENVIADO)
            ->whereNotNull('guia_serie')->orderBy('id')->get(['orden_id', 'guia_serie', 'guia_numero'])
            ->groupBy('orden_id')->map(fn ($c) => $c->map(fn ($x) => $x->guia_serie.'-'.$x->guia_numero)->unique()->values());

        return response()->json([
            'data' => collect($pagina->items())->map(fn (Orden $o) => $this->filaOrden($o, $guias[$o->id] ?? collect()))->values(),
            'total' => $pagina->total(),
            'pagina' => $pagina->currentPage(),
            'por_pagina' => $pagina->perPage(),
            'pendientes' => (clone $base)->where($sinMandar)->count(),
        ]);
    }

    /** Lo mismo que `ordenes`, pero de los requerimientos con la orden «después de recibir»: una fila por requerimiento y proveedor. */
    public function sinOrden(Request $request)
    {
        $request->validate([
            'ver' => ['nullable', Rule::in(['pendientes', 'todas'])],
            'buscar' => ['nullable', 'string', 'max:100'],
            'por_pagina' => ['nullable', 'integer', 'min:5', 'max:100'],
        ]);
        $base = EnvioSinOrden::consulta($this->cuenta($request)->empresa_id, trim((string) $request->query('buscar')));
        $pagina = (clone $base)->when($request->query('ver', 'pendientes') === 'pendientes', fn ($q) => EnvioSinOrden::soloPendientes($q))
            ->with(['enviosAlmacen.almacen:id,nombre,codigo,tipo', 'enviosAlmacen.items:id,envio_almacen_id,estado,comentario,estado_material', 'enviosAlmacen.ordenesGeneradas.tipoOrden:id,abreviatura'])
            ->orderByDesc('id')->paginate((int) ($request->query('por_pagina') ?: 20));

        return response()->json([
            'data' => collect($pagina->items())->map(function (RequerimientoEnvio $re) {
                $productos = EnvioSinOrden::productos($re);

                return EnvioSinOrden::cabecera($re) + [
                    'guias_proveedor' => [],
                    'productos' => count($productos),
                    'por_mandar' => count(array_filter($productos, fn ($p) => $p['pendiente'] > 0)),
                ] + $this->resumenEnvios($re->enviosAlmacen);
            })->values(),
            'total' => $pagina->total(),
            'pagina' => $pagina->currentPage(),
            'por_pagina' => $pagina->perPage(),
            'pendientes' => EnvioSinOrden::soloPendientes(clone $base)->count(),
        ]);
    }

    /** Datos para armar un envío nuevo sin orden. */
    public function prepararSinOrden(Request $request, RequerimientoEnvio $requerimientoEnvio)
    {
        $req = $requerimientoEnvio->requerimiento;
        abort_unless($req->empresa_id === $this->cuenta($request)->empresa_id, 404);
        EnvioSinOrden::verificar($req);
        $productos = EnvioSinOrden::productos($requerimientoEnvio);
        $anterior = collect($productos)->pluck('anterior')->filter()->first();

        return response()->json(['data' => [
            'orden' => EnvioSinOrden::cabecera($requerimientoEnvio),
            'productos' => $productos,
            'almacen_sugerido_id' => $this->almacenSugerido($req->empresa_id, $req->proyecto_id),
            'moneda_id' => $anterior['moneda_id'] ?? PreciosSugeridos::moneda($req->empresa_id, collect($productos)->pluck('sugeridos')->flatten(1)),
            'incluye_igv' => $anterior['incluye_igv'] ?? true,
        ]]);
    }

    /** Datos para armar un envío nuevo de una orden: productos con lo que falta mandar y almacén sugerido. */
    public function preparar(Request $request, Orden $orden)
    {
        $this->verificarOrden($request, $orden);

        return response()->json(['data' => [
            'orden' => $this->cabeceraOrden($orden),
            'productos' => $this->productos($orden),
            'almacen_sugerido_id' => $this->almacenSugerido($orden->empresa_id, $orden->proyecto_id),
        ]]);
    }

    public function show(Request $request, EnvioAlmacen $envio)
    {
        $this->verificarEnvio($request, $envio);

        return response()->json(['data' => $this->detalle($envio)]);
    }

    /** Crea el envío en borrador (paso 1; la guía del paso 2 puede venir ya). */
    public function store(Request $request)
    {
        $cuenta = $this->cuenta($request);
        $sinOrden = $request->filled('requerimiento_envio_id');
        $data = $this->validar($request, true, $sinOrden);
        if ($sinOrden) {
            return $this->storeSinOrden($cuenta, $data);
        }
        $orden = Orden::find($data['orden_id']);
        abort_unless($orden && $orden->empresa_id === $cuenta->empresa_id, 404, 'Esa orden no existe.');
        $logistico = $this->empleadoLogistica($cuenta);

        $envio = $this->guardando(fn () => DB::transaction(function () use ($data, $orden, $logistico) {
            $o = Orden::whereKey($orden->id)->lockForUpdate()->first();
            abort_unless($o->estado === Orden::ENVIADA, 409, 'Solo se manda al almacén el material de una orden enviada al proveedor.');
            $this->sinMaterial($o);
            abort_if($o->envio_almacen_id !== null, 409, 'Esta orden se hizo con material que el almacén ya recibió.');
            $almacen = $this->almacenValido($o->empresa_id, $data['almacen_id']);
            $e = new EnvioAlmacen($this->guia($data));
            $e->forceFill(['empresa_id' => $o->empresa_id, 'orden_id' => $o->id, 'requerimiento_id' => $o->requerimiento_id,
                'proveedor_id' => $o->proveedor_id, 'almacen_id' => $almacen->id, 'empleado_id' => $logistico->id])->save();
            $this->guardarItems($e, $o, $data['items']);

            return $e;
        }));

        return response()->json(['message' => 'Envío guardado. Falta enviar la guía al almacén.', 'data' => $this->detalle($envio->fresh())], 201);
    }

    private function storeSinOrden(CuentaEmpleado $cuenta, array $data)
    {
        $re = RequerimientoEnvio::with('requerimiento')->find($data['requerimiento_envio_id']);
        abort_unless($re && $re->requerimiento->empresa_id === $cuenta->empresa_id, 404, 'Ese requerimiento no existe.');
        $logistico = $this->empleadoLogistica($cuenta);

        $envio = $this->guardando(fn () => DB::transaction(function () use ($data, $re, $logistico) {
            $req = EnvioSinOrden::bloquear($re);
            $almacen = $this->almacenValido($req->empresa_id, $data['almacen_id']);
            $e = new EnvioAlmacen($this->guia($data));
            $e->forceFill(['empresa_id' => $req->empresa_id, 'requerimiento_envio_id' => $re->id, 'requerimiento_id' => $req->id,
                'proveedor_id' => $re->proveedor_id, 'almacen_id' => $almacen->id, 'empleado_id' => $logistico->id,
                'moneda_id' => $data['moneda_id'], 'incluye_igv' => (bool) $data['incluye_igv']])->save();
            EnvioSinOrden::guardarItems($e, $re, $data['items']);

            return $e;
        }));

        return response()->json(['message' => 'Envío guardado. Falta enviar la guía al almacén.', 'data' => $this->detalle($envio->fresh())], 201);
    }

    /** Corrige un borrador (productos, almacén y guía). */
    public function update(Request $request, EnvioAlmacen $envio)
    {
        $this->verificarEnvio($request, $envio);
        $data = $this->validar($request, false, $envio->sinOrden());
        if ($envio->sinOrden()) {
            return $this->updateSinOrden($envio, $data);
        }

        $this->guardando(fn () => DB::transaction(function () use ($data, $envio) {
            $o = Orden::whereKey($envio->orden_id)->lockForUpdate()->first();
            $e = EnvioAlmacen::whereKey($envio->id)->lockForUpdate()->first();
            abort_unless($e->editable(), 409, 'Este envío ya se mandó al almacén: ya no se puede cambiar.');
            abort_unless($o->estado === Orden::ENVIADA, 409, 'La orden ya no está enviada al proveedor.');
            $almacen = $this->almacenValido($o->empresa_id, $data['almacen_id']);
            $e->fill($this->guia($data));
            $e->almacen_id = $almacen->id;
            $e->save();
            $e->items()->delete();
            $this->guardarItems($e, $o, $data['items']);
        }));

        return response()->json(['message' => 'Envío corregido.', 'data' => $this->detalle($envio->fresh())]);
    }

    private function updateSinOrden(EnvioAlmacen $envio, array $data)
    {
        $this->guardando(fn () => DB::transaction(function () use ($data, $envio) {
            $re = $envio->requerimientoEnvio;
            EnvioSinOrden::bloquear($re);
            $e = EnvioAlmacen::whereKey($envio->id)->lockForUpdate()->first();
            abort_unless($e->editable(), 409, 'Este envío ya se mandó al almacén: ya no se puede cambiar.');
            $almacen = $this->almacenValido($e->empresa_id, $data['almacen_id']);
            $e->fill($this->guia($data));
            $e->forceFill(['almacen_id' => $almacen->id, 'moneda_id' => $data['moneda_id'], 'incluye_igv' => (bool) $data['incluye_igv']])->save();
            $e->items()->delete();
            EnvioSinOrden::guardarItems($e, $re, $data['items']);
        }));

        return response()->json(['message' => 'Envío corregido.', 'data' => $this->detalle($envio->fresh())]);
    }

    /** Borra un borrador. */
    public function destroy(Request $request, EnvioAlmacen $envio)
    {
        $this->verificarEnvio($request, $envio);
        DB::transaction(function () use ($envio) {
            $e = EnvioAlmacen::whereKey($envio->id)->lockForUpdate()->first();
            abort_unless($e->editable(), 409, 'Este envío ya se mandó al almacén: no se borra, se anula.');
            $e->delete();
        });

        return response()->json(['message' => 'Envío borrado.']);
    }

    /** Paso 3: sube el PDF de la guía y la manda al correo de guías del almacén; queda «en ruta». */
    public function enviar(Request $request, EnvioAlmacen $envio, CorreoEmpresa $correo)
    {
        $this->verificarEnvio($request, $envio);
        abort_unless($envio->editable(), 409, 'Este envío ya se mandó al almacén.');
        $request->validate(['guia_pdf' => ['required', 'file', 'extensions:pdf', 'mimes:pdf', 'max:'.self::MAX_KB]], [
            'guia_pdf.required' => 'Adjunta el PDF de la guía.',
            'guia_pdf.extensions' => 'La guía debe ser un archivo PDF.',
            'guia_pdf.mimes' => 'La guía no es un PDF válido.',
            'guia_pdf.max' => 'El PDF puede pesar hasta '.(self::MAX_KB / 1024).' MB.',
        ]);
        if ($envio->guia_serie === null) {
            throw ValidationException::withMessages(['guia_serie' => ['Registra la guía (serie, número y fecha) antes de enviarla.']]);
        }
        $almacen = $this->almacenValido($envio->empresa_id, $envio->almacen_id);
        // Las cantidades siguen valiendo (otro envío pudo mandar lo pendiente).
        if ($envio->sinOrden()) {
            EnvioSinOrden::verificar($envio->requerimiento);
            EnvioSinOrden::revisar($envio->requerimientoEnvio, $envio->items()->get()->map(fn ($i) => ['asignacion_id' => $i->requerimiento_item_asignacion_id,
                'cantidad' => (float) $i->cantidad])->all(), (int) $envio->moneda_id, $envio->id);
        } else {
            $orden = $envio->orden;
            abort_unless($orden->estado === Orden::ENVIADA, 409, 'La orden ya no está enviada al proveedor.');
            $this->revisarCantidades($envio->items()->get()->map(fn ($i) => ['orden_item_id' => $i->orden_item_id, 'cantidad' => (float) $i->cantidad])->all(), $orden, $envio->id);
        }

        /** @var UploadedFile $f */
        $f = $request->file('guia_pdf');
        $pdf = ['nombre' => 'GUIA-'.$envio->guia_serie.'-'.$envio->guia_numero.'.pdf', 'contenido' => $f->get()];
        if ($motivo = $correo->enviarGuiaAlmacen($envio, $pdf)) {
            throw ValidationException::withMessages(['correo' => ['No se pudo enviar la guía al almacén: '.$motivo]]);
        }
        DB::transaction(function () use ($envio, $pdf, $almacen) {
            $e = EnvioAlmacen::whereKey($envio->id)->lockForUpdate()->first();
            abort_unless($e->editable(), 409, 'Este envío ya se mandó al almacén.');
            $e->marcarEnRuta($pdf['nombre'], $almacen->correo_guias);
            $e->forceFill(['correo_enviado_en' => now(), 'correo_error' => null])->save();
        });

        return response()->json([
            'message' => "Guía {$envio->guia} enviada a {$almacen->correo_guias}. El material está en ruta al almacén {$almacen->nombre}.",
            'data' => $this->detalle($envio->fresh()),
        ]);
    }

    /** Anula un envío en ruta que el almacén todavía no recibió. */
    public function anular(Request $request, EnvioAlmacen $envio)
    {
        $this->verificarEnvio($request, $envio);
        $data = $request->validate(['motivo' => ['required', 'string', 'max:300']], ['motivo.required' => 'Escribe por qué anulas el envío.']);
        $motivo = mb_strtoupper(preg_replace('/\s+/u', ' ', trim($data['motivo'])));
        if ($motivo === '') {
            throw ValidationException::withMessages(['motivo' => ['Escribe por qué anulas el envío.']]);
        }
        DB::transaction(function () use ($envio, $motivo) {
            $e = EnvioAlmacen::whereKey($envio->id)->lockForUpdate()->first();
            abort_if($e->estado === EnvioAlmacen::ANULADO, 409, 'El envío ya está anulado.');
            abort_if($e->editable(), 409, 'Un envío que no se mandó no se anula: bórralo.');
            abort_unless($e->anulable(), 409, 'El almacén ya recibió material de este envío: ya no se puede anular.');
            $e->anular($motivo);
        });

        return response()->json(['message' => 'Envío anulado. Sus productos se pueden volver a mandar.', 'data' => $this->detalle($envio->fresh())]);
    }

    /**
     * «Cerrar faltante»: el proveedor no mandará lo que falta de un producto
     * observado de una guía sin orden. La orden saldrá por lo aceptado.
     */
    public function cerrarFaltante(Request $request, EnvioAlmacen $envio, EnvioAlmacenItem $item)
    {
        $this->verificarEnvio($request, $envio);
        abort_unless($item->envio_almacen_id === $envio->id, 404);
        $logistico = $this->empleadoLogistica($this->cuenta($request));
        $data = $request->validate([
            'cantidad' => ['required', 'numeric', 'min:0', 'decimal:0,3'],
            'motivo' => ['required', 'string', 'max:300'],
        ], [
            'cantidad.required' => 'Escribe la cantidad que se acepta.',
            'cantidad.min' => 'La cantidad no puede ser negativa.',
            'cantidad.decimal' => 'La cantidad puede tener hasta 3 decimales.',
            'motivo.required' => 'Escribe por qué cierras el faltante.',
        ]);
        $motivo = mb_strtoupper(preg_replace('/\s+/u', ' ', trim($data['motivo'])));
        if ($motivo === '') {
            throw ValidationException::withMessages(['motivo' => ['Escribe por qué cierras el faltante.']]);
        }
        $cantidad = round((float) $data['cantidad'], 3);
        DB::transaction(function () use ($envio, $item, $cantidad, $motivo, $logistico) {
            EnvioAlmacen::whereKey($envio->id)->lockForUpdate()->first();
            $i = EnvioAlmacenItem::whereKey($item->id)->lockForUpdate()->first();
            abort_unless($envio->sinOrden(), 409, 'Esta guía es de una orden ya hecha: el faltante se arregla con el reingreso del proveedor.');
            abort_if($i->estado === EnvioAlmacenItem::REINGRESO_EN_RUTA, 409, 'El proveedor ya mandó un reingreso: espera a que el almacén lo reciba.');
            abort_unless($i->estado === EnvioAlmacenItem::OBSERVADO, 409, 'Solo se cierra el faltante de un producto observado.');
            if ($cantidad > $i->maximoCierre() + 0.0005) {
                throw ValidationException::withMessages(['cantidad' => ['No puede ser más de lo que recibió el almacén ('.(float) $i->maximoCierre().').']]);
            }
            $i->cerrarFaltante($cantidad, $motivo, $logistico);
        });

        return response()->json([
            'message' => $cantidad > 0 ? 'Faltante cerrado. Ya puedes hacer su orden en «Órdenes → Por generar».' : 'Faltante cerrado sin nada por pagar.',
            'data' => $this->detalle($envio->fresh()),
        ]);
    }

    // ---------- Formatos ----------

    public static function almacen(Almacen $a): array
    {
        return [
            'id' => $a->id,
            'nombre' => $a->nombre,
            'codigo' => $a->codigo,
            'tipo' => $a->tipo,
            'tipo_texto' => Almacen::TIPOS[$a->tipo] ?? $a->tipo,
            'proyecto_id' => $a->proyecto_id,
            'proyecto' => $a->proyecto?->codigo,
            'correo_guias' => $a->correo_guias,
            'responsable' => $a->responsable?->nombre_completo,
        ];
    }

    private function cabeceraOrden(Orden $o): array
    {
        $o->loadMissing(['tipoOrden:id,nombre,abreviatura', 'proveedor:id,codigo,ruc,razon_social', 'proyecto:id,codigo,nombre',
            'requerimiento:id,correlativo,codigo_area,anio,fecha,area_nombre']);

        return [
            'id' => $o->id,
            'sin_orden' => false,
            'numero' => $o->numero,
            'estado' => $o->estado,
            'tipo_orden' => $o->tipoOrden?->nombre,
            'tipo_orden_abreviatura' => $o->tipoOrden?->abreviatura,
            'requerimiento_id' => $o->requerimiento_id,
            'requerimiento_numero' => $o->requerimiento?->numero,
            'area' => $o->requerimiento?->area_nombre,
            'ambito' => $o->proyecto_id ? 'proyecto' : 'corporativo',
            'proyecto_id' => $o->proyecto_id,
            'proyecto' => $o->proyecto?->codigo,
            'proyecto_nombre' => $o->proyecto?->nombre,
            'proveedor' => $o->proveedor ? ['id' => $o->proveedor->id, 'ruc' => $o->proveedor->ruc, 'razon_social' => $o->proveedor->razon_social,
                'codigo' => $o->proveedor->codigo_texto] : null,
            'enviada_proveedor_en' => $o->enviada_proveedor_en?->toIso8601String(),
        ];
    }

    private function filaOrden(Orden $o, $guiasProveedor): array
    {
        $enviados = EnvioAlmacenItem::whereIn('orden_item_id', $o->items->pluck('id'))
            ->whereHas('envio', fn ($q) => $q->where('estado', '<>', EnvioAlmacen::ANULADO))
            ->selectRaw('orden_item_id, SUM(cantidad) as c')->groupBy('orden_item_id')->pluck('c', 'orden_item_id');
        $porMandar = $o->items->filter(fn ($i) => (float) $i->cantidad > (float) ($enviados[$i->id] ?? 0))->count();

        return $this->cabeceraOrden($o) + [
            'guias_proveedor' => $guiasProveedor->all(),
            'productos' => $o->items->count(),
            'por_mandar' => $porMandar,
        ] + $this->resumenEnvios($o->enviosAlmacen);
    }

    /** Los envíos de una fila de la lista y en qué quedó lo mandado. */
    private function resumenEnvios($envios): array
    {
        return [
            'estado_almacen' => self::resumenEstados($envios->where('estado', '<>', EnvioAlmacen::ANULADO)->flatMap->items),
            'envios' => $envios->map(fn (EnvioAlmacen $e) => [
                'id' => $e->id,
                'guia' => $e->guia,
                'guia_fecha' => $e->guia_fecha?->format('Y-m-d'),
                'estado' => $e->estado,
                'estado_texto' => EnvioAlmacen::ESTADOS[$e->estado] ?? $e->estado,
                'almacen' => $e->almacen?->nombre,
                'enviado_en' => $e->enviado_en?->toIso8601String(),
                'productos' => $e->items->count(),
                'estado_almacen' => self::resumenEstados($e->items),
                'ordenes' => $e->sinOrden() ? self::ordenesGeneradas($e) : [],
                'comentarios' => $e->items->pluck('comentario')->filter()->unique()->values()->all(),
            ])->values()->all(),
        ];
    }

    private static function ordenesGeneradas(EnvioAlmacen $e): array
    {
        return $e->ordenesGeneradas->map(fn (Orden $o) => ['id' => $o->id, 'numero' => $o->numeroConTipo(), 'estado' => $o->estado])->all();
    }

    /** {estado: cantidad de productos} para mostrar «2 conformes, 1 observado». */
    public static function resumenEstados($items): array
    {
        return collect($items)->where('estado', '<>', EnvioAlmacenItem::ANULADO)->countBy('estado')->all();
    }

    private function detalle(EnvioAlmacen $e): array
    {
        $e->loadMissing(['almacen.proyecto:id,codigo,nombre', 'almacen.responsable:id,nombre_completo', 'logistico:id,nombre_completo',
            'items.unidadMedida:id,abreviatura', 'items.recibidoPor:id,nombre_completo', 'items.cerradoPor:id,nombre_completo', 'items.reingresos']);
        $orden = $e->orden;

        return [
            'id' => $e->id,
            'estado' => $e->estado,
            'estado_texto' => EnvioAlmacen::ESTADOS[$e->estado] ?? $e->estado,
            'editable' => $e->editable(),
            'anulable' => $e->anulable(),
            'orden' => $e->sinOrden() ? EnvioSinOrden::cabecera($e->requerimientoEnvio) : $this->cabeceraOrden($orden),
            'ordenes_generadas' => $e->sinOrden() ? self::ordenesGeneradas($e) : [],
            'moneda_id' => $e->moneda_id,
            'moneda' => $e->moneda?->only(['id', 'nombre', 'codigo', 'simbolo']),
            'incluye_igv' => $e->incluye_igv,
            'almacen' => $e->almacen ? self::almacen($e->almacen) : null,
            'guia_serie' => $e->guia_serie,
            'guia_numero' => $e->guia_numero,
            'guia_fecha' => $e->guia_fecha?->format('Y-m-d'),
            'guia' => $e->guia,
            'logistico' => $e->logistico?->nombre_completo,
            'creado_en' => $e->created_at?->toIso8601String(),
            'enviado_en' => $e->enviado_en?->toIso8601String(),
            'archivo' => $e->archivo,
            'correo_destino' => $e->correo_destino,
            'motivo_anulacion' => $e->motivo_anulacion,
            'anulado_en' => $e->anulado_en?->toIso8601String(),
            'items' => $e->items->map(fn (EnvioAlmacenItem $i) => [
                'id' => $i->id,
                'item' => $i->item,
                'orden_item_id' => $i->orden_item_id,
                'asignacion_id' => $i->requerimiento_item_asignacion_id,
                'precio' => $i->precio === null ? null : (float) $i->precio,
                'cotizacion_precio_envio_id' => $i->cotizacion_precio_envio_id,
                'descripcion' => $i->descripcion,
                'unidad' => $i->unidadMedida?->abreviatura,
                'cantidad' => (float) $i->cantidad,
                'estado' => $i->estado,
                'estado_texto' => EnvioAlmacenItem::ESTADOS[$i->estado] ?? $i->estado,
                'cantidad_recibida' => $i->cantidad_recibida === null ? null : (float) $i->cantidad_recibida,
                'total_recibido' => $i->recibido_en ? $i->cantidadTotalRecibida() : null,
                'fecha_ingreso' => $i->fecha_ingreso?->format('Y-m-d'),
                'estado_material' => $i->estado_material,
                'estado_material_texto' => EnvioAlmacenItem::ESTADOS_MATERIAL[$i->estado_material] ?? null,
                'ubicacion' => $i->ubicacion,
                'comentario' => $i->comentario,
                'resultado' => $i->resultado,
                'resultado_texto' => EnvioAlmacenItem::RESULTADOS[$i->resultado] ?? null,
                'recibido_por' => $i->recibidoPor?->nombre_completo,
                'recibido_en' => $i->recibido_en?->toIso8601String(),
                'reingresos' => $i->reingresos->count(),
                'puede_cerrar' => $e->sinOrden() && $i->estado === EnvioAlmacenItem::OBSERVADO,
                'cierre_cantidad' => $i->cierre_cantidad === null ? null : (float) $i->cierre_cantidad,
                'cierre_motivo' => $i->cierre_motivo,
                'cerrado_por' => $i->cerradoPor?->nombre_completo,
                'maximo_cierre' => $e->sinOrden() && $i->estado === EnvioAlmacenItem::OBSERVADO ? $i->maximoCierre() : null,
            ])->values()->all(),
            // Para corregir un borrador: productos de la orden con lo que falta mandar (sin contar este envío).
            'productos' => ! $e->editable() ? null : ($e->sinOrden() ? EnvioSinOrden::productos($e->requerimientoEnvio, $e->id) : $this->productos($orden, $e->id)),
        ];
    }

    /** Productos vigentes de la orden con lo ya mandado y lo pendiente (sin contar un envío). */
    private function productos(Orden $o, ?int $exceptoEnvioId = null): array
    {
        return $o->items()->where('vigente', true)->with('unidadMedida:id,abreviatura')->orderBy('item')->get()
            ->map(fn (OrdenItem $i) => [
                'orden_item_id' => $i->id,
                'item' => $i->item,
                'descripcion' => $i->descripcion,
                'unidad' => $i->unidadMedida?->abreviatura,
                'cantidad' => (float) $i->cantidad,
                'enviado' => EnvioAlmacen::cantidadEnviada($i->id, $exceptoEnvioId),
                'pendiente' => EnvioAlmacen::pendienteDe($i, $exceptoEnvioId),
            ])->values()->all();
    }

    /** Almacén de obra del proyecto (si hay uno solo activo); en corporativas, nada. */
    private function almacenSugerido(int $empresaId, ?int $proyectoId): ?int
    {
        if (! $proyectoId) {
            return null;
        }
        $ids = Almacen::where('empresa_id', $empresaId)->where('estado', 'activo')->where('tipo', 'proyecto')
            ->where('proyecto_id', $proyectoId)->pluck('id');

        return $ids->count() === 1 ? $ids->first() : null;
    }

    // ---------- Reglas ----------

    private function validar(Request $request, bool $nuevo, bool $sinOrden): array
    {
        $empresaId = $this->cuenta($request)->empresa_id;
        $data = $request->validate([
            'orden_id' => $nuevo && ! $sinOrden ? ['required', 'integer'] : ['prohibited'],
            'requerimiento_envio_id' => $nuevo && $sinOrden ? ['required', 'integer'] : ['prohibited'],
            'almacen_id' => ['required', 'integer'],
            'guia_serie' => ['nullable', 'string', 'max:10', 'regex:/^[A-Za-z0-9]+$/', 'required_with:guia_numero,guia_fecha'],
            'guia_numero' => ['nullable', 'string', 'max:20', 'regex:/^\d+$/', 'required_with:guia_serie,guia_fecha'],
            'guia_fecha' => ['nullable', 'date_format:Y-m-d', 'required_with:guia_serie,guia_numero'],
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.cantidad' => ['required', 'numeric', 'gt:0', 'max:99999999999', 'decimal:0,3'],
        ] + ($sinOrden ? [
            'moneda_id' => ['required', 'integer', Rule::exists('monedas', 'id')->where('empresa_id', $empresaId)->where('activo', true)],
            'incluye_igv' => ['required', 'boolean'],
            'items.*.asignacion_id' => ['required', 'integer', 'distinct'],
            'items.*.precio' => ['required', 'numeric', 'gt:0', 'max:9999999999', 'decimal:0,4'],
            'items.*.cotizacion_precio_envio_id' => ['nullable', 'integer'],
        ] : [
            'items.*.orden_item_id' => ['required', 'integer', 'distinct'],
        ]), [
            'moneda_id.required' => 'Elige la moneda del precio acordado.',
            'moneda_id.exists' => 'Esa moneda no existe o está inactiva.',
            'items.*.asignacion_id.distinct' => 'Un producto está repetido.',
            'items.*.precio.required' => 'Escribe el precio acordado.',
            'items.*.precio.gt' => 'El precio debe ser mayor que 0.',
            'items.*.precio.decimal' => 'El precio puede tener hasta 4 decimales.',
            'almacen_id.required' => 'Elige el almacén al que va el material.',
            'items.required' => 'Marca al menos un producto que manda el proveedor.',
            'items.min' => 'Marca al menos un producto que manda el proveedor.',
            'items.*.orden_item_id.distinct' => 'Un producto está repetido.',
            'items.*.cantidad.gt' => 'La cantidad debe ser mayor que 0.',
            'items.*.cantidad.decimal' => 'La cantidad puede tener hasta 3 decimales.',
            'guia_serie.regex' => 'La serie solo lleva letras y números (ej.: E001).',
            'guia_numero.regex' => 'El número de guía solo lleva números.',
            'guia_serie.required_with' => 'Escribe la serie de la guía.',
            'guia_numero.required_with' => 'Escribe el número de la guía.',
            'guia_fecha.required_with' => 'Elige la fecha de la guía.',
        ], [
            'guia_serie' => 'serie', 'guia_numero' => 'número', 'guia_fecha' => 'fecha de la guía',
            'items.*.cantidad' => 'cantidad',
        ]);

        return $data;
    }

    private function guia(array $data): array
    {
        $serie = isset($data['guia_serie']) ? mb_strtoupper(trim($data['guia_serie'])) : '';

        return $serie === ''
            ? ['guia_serie' => null, 'guia_numero' => null, 'guia_fecha' => null]
            : ['guia_serie' => $serie, 'guia_numero' => trim($data['guia_numero']), 'guia_fecha' => $data['guia_fecha']];
    }

    private function almacenValido(int $empresaId, int $almacenId): Almacen
    {
        $a = Almacen::where('empresa_id', $empresaId)->find($almacenId);
        if (! $a) {
            throw ValidationException::withMessages(['almacen_id' => ['Ese almacén no existe.']]);
        }
        if ($a->estado !== 'activo') {
            throw ValidationException::withMessages(['almacen_id' => ['El almacén '.$a->nombre.' no está activo.']]);
        }

        return $a;
    }

    /** Cada producto es de la orden y no pasa lo que falta mandar. */
    private function revisarCantidades(array $items, Orden $o, ?int $exceptoEnvioId): void
    {
        $productos = $o->items()->where('vigente', true)->get()->keyBy('id');
        $errores = [];
        foreach (array_values($items) as $n => $it) {
            $p = $productos[$it['orden_item_id']] ?? null;
            if (! $p) {
                $errores["items.$n.orden_item_id"] = ['Ese producto no es de esta orden.'];

                continue;
            }
            $pendiente = EnvioAlmacen::pendienteDe($p, $exceptoEnvioId);
            if ((float) $it['cantidad'] > $pendiente + 0.0005) {
                $errores["items.$n.cantidad"] = [$pendiente > 0
                    ? "{$p->descripcion}: solo faltan mandar ".rtrim(rtrim(number_format($pendiente, 3, '.', ''), '0'), '.').'.'
                    : "{$p->descripcion}: ya se mandó todo al almacén."];
            }
        }
        if ($errores) {
            throw ValidationException::withMessages($errores);
        }
    }

    private function guardarItems(EnvioAlmacen $e, Orden $o, array $items): void
    {
        $this->revisarCantidades($items, $o, $e->id);
        $productos = $o->items()->where('vigente', true)->get()->keyBy('id');
        $ordenados = collect($items)->sortBy(fn ($it) => $productos[$it['orden_item_id']]->item)->values();
        foreach ($ordenados as $n => $it) {
            $p = $productos[$it['orden_item_id']];
            $i = new EnvioAlmacenItem;
            $i->forceFill(['envio_almacen_id' => $e->id, 'item' => $n + 1, 'orden_item_id' => $p->id, 'requerimiento_item_id' => $p->requerimiento_item_id,
                'material_id' => $p->material_id, 'descripcion' => $p->descripcion, 'unidad_medida_id' => $p->unidad_medida_id,
                'cantidad' => round((float) $it['cantidad'], 3)])->save();
        }
    }

    /** La misma guía en dos envíos vigentes → mensaje claro. */
    private function guardando(callable $f)
    {
        try {
            return $f();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['guia_numero' => ['Esa guía ya está registrada en otro envío a almacén.']]);
        }
    }

    // ---------- Acceso ----------

    private function verificarOrden(Request $request, Orden $orden): void
    {
        abort_unless($orden->empresa_id === $this->cuenta($request)->empresa_id, 404);
        abort_unless($orden->estado === Orden::ENVIADA, 409, 'Solo se manda al almacén el material de una orden enviada al proveedor.');
        $this->sinMaterial($orden);
    }

    private function sinMaterial(Orden $orden): void
    {
        abort_if($orden->deValorizacion(), 409, 'Esta orden es de una valorización: no lleva material.');
    }

    private function verificarEnvio(Request $request, EnvioAlmacen $envio): void
    {
        abort_unless($envio->empresa_id === $this->cuenta($request)->empresa_id, 404);
    }

    /** El empleado de Logística que actúa (si trabaja en varios lugares, el primero con Logística). */
    private function empleadoLogistica(CuentaEmpleado $cuenta): Empleado
    {
        return $cuenta->empleadosActivos()->whereHas('area', fn ($q) => $q->whereJsonContains('modulos', 'logistica'))
            ->orderBy('id')->firstOrFail();
    }

    private function cuenta(Request $request): CuentaEmpleado
    {
        $cuenta = $request->user();
        abort_unless($cuenta instanceof CuentaEmpleado, 403);

        return $cuenta;
    }
}
