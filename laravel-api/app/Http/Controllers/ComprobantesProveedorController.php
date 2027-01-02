<?php

namespace App\Http\Controllers;

use App\Models\Comprobante;
use App\Models\CondicionPago;
use App\Models\CorreoRecepcion;
use App\Models\EnvioAlmacen;
use App\Models\Orden;
use App\Models\PagoProveedor;
use App\Models\Proveedor;
use App\Models\Requerimiento;
use App\Models\TipoComprobante;
use App\Services\CorreoEmpresa;
use App\Services\ReglasComprobante;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * «5. Mis comprobantes» del proveedor (Bloque E3): registra el comprobante
 * de cada orden que Logística le envió (factura, detracción y guía), lo
 * corrige mientras está en borrador y lo ENVÍA con el PDF y el XML: van por
 * correo a los «Correos de recepción» de la empresa y no se guardan en el
 * servidor. Un comprobante enviado no se edita: se anula con motivo (aviso
 * por correo) y se registra otro.
 */
class ComprobantesProveedorController extends Controller
{
    /** Tamaño máximo de cada archivo (KB). */
    public const MAX_KB = 2048;

    /** Cuántas órdenes se muestran (las más recientes; las demás, con el buscador). */
    public const MAX_ORDENES = 200;

    public function opciones(Request $request)
    {
        $p = $this->proveedor($request);

        return response()->json([
            'tipos_comprobante' => TipoComprobante::where('empresa_id', $p->empresa_id)->where('activo', true)->orderBy('id')->get(['id', 'nombre']),
            // El informe es solo para personas que prestaron un servicio.
            'con_informe' => $p->esPersona(),
            'puede_enviar' => $this->motivoNoEnvia($p) === null,
            'motivo_no_envia' => $this->motivoNoEnvia($p),
            'max_mb' => self::MAX_KB / 1024,
        ]);
    }

    /**
     * Sus órdenes con lo facturado, lo que falta facturar y sus comprobantes.
     * Una orden anulada también sale si tiene algún comprobante registrado.
     */
    public function ordenes(Request $request)
    {
        $p = $this->proveedor($request);
        $buscar = trim((string) ($request->validate(['buscar' => ['nullable', 'string', 'max:50']])['buscar'] ?? ''));
        $ordenes = Orden::where('empresa_id', $p->empresa_id)->where('proveedor_id', $p->id)
            ->where(fn ($q) => $q->where('estado', Orden::ENVIADA)->orWhereHas('comprobantes'))
            ->when($buscar !== '', fn ($q) => $q->where(fn ($w) => $w->where(fn ($o) => $this->porNumeroOrden($o, $buscar))
                ->orWhereHas('comprobantes', fn ($c) => $this->porSerieNumero($c, $buscar))))
            ->with(['comprobantes' => fn ($q) => $q->with(['moneda:id,codigo,simbolo', 'pagos', 'programacion'])->orderByDesc('id')])
            ->with(['tipoOrden:id,nombre,abreviatura', 'moneda:id,codigo,simbolo', 'requerimiento:id,correlativo,codigo_area,anio', 'valorizacion:id,numero', 'valorizacionAlimentacion:id,numero', 'valorizacionHospedaje:id,numero', 'proyecto:id,nombre', 'envioAlmacen:id,guia_serie,guia_numero,guia_fecha,estado', 'enviosAlmacen'])
            ->withSum(['comprobantes as facturado' => fn ($q) => $q->where('estado', '<>', Comprobante::ANULADO)], 'monto')
            ->withCount(['comprobantes as comprobantes_vigentes' => fn ($q) => $q->where('estado', '<>', Comprobante::ANULADO)])
            ->orderByDesc('enviada_proveedor_en')->orderByDesc('id')->limit(self::MAX_ORDENES)->get();
        // Cada comprobante ya conoce su orden: no se vuelve a consultar.
        $ordenes->each(fn (Orden $o) => $o->comprobantes->each->setRelation('orden', $o));

        $dias = CondicionPago::where('empresa_id', $p->empresa_id)->pluck('dias', 'id');

        return response()->json(['max_ordenes' => self::MAX_ORDENES, 'rechazados' => $this->rechazados($p), 'data' => $ordenes->map(fn (Orden $o) => [
            'id' => $o->id,
            'enviada' => $o->estado === Orden::ENVIADA,
            'estado_texto' => Orden::ESTADOS[$o->estado],
            'numero' => $o->numero,
            'fecha' => $o->fecha?->format('Y-m-d'),
            'tipo_orden' => $o->tipoOrden?->nombre,
            'tipo_orden_abreviatura' => $o->tipoOrden?->abreviatura,
            'requerimiento_numero' => $o->origen(),
            // Para descargar los documentos de la orden.
            'requerimiento_id' => $o->requerimiento_id,
            'valorizacion_id' => $o->valorizacion_proveedor_id,
            'alimentacion_id' => $o->valorizacion_alimentacion_id,
            'hospedaje_id' => $o->valorizacion_hospedaje_id,
            // Para orientar la fecha de vencimiento.
            'condicion_pago' => $o->condicion_pago,
            'dias_credito' => (int) ($dias[$o->condicion_pago_id] ?? 0),
            'proyecto' => $o->proyecto?->nombre,
            // La guía con la que el almacén recibió el material (órdenes «después de recibir»).
            'guia_recibida' => $o->envioAlmacen ? ['guia' => $o->envioAlmacen->guia, 'serie' => $o->envioAlmacen->guia_serie, 'numero' => $o->envioAlmacen->guia_numero,
                'fecha' => $o->envioAlmacen->guia_fecha?->format('Y-m-d')] : null,
            'guias' => self::guias($o),
            'moneda' => $o->moneda?->simbolo,
            'total' => (float) $o->total,
            'facturado' => round((float) $o->facturado, 2),
            'pendiente' => max(0.0, round((float) $o->total - (float) $o->facturado, 2)),
            'comprobantes' => (int) $o->comprobantes_vigentes,
            'lista_comprobantes' => $o->comprobantes->map(fn (Comprobante $c) => self::fila($c))->values(),
        ])->values()]);
    }

    /**
     * Las guías de la orden, sin repetir: las que Logística registró al atender
     * el requerimiento («Envío a almacén») y las que el proveedor puso en sus
     * comprobantes. Sin lo anulado.
     */
    private static function guias(Orden $o): Collection
    {
        return $o->enviosAlmacen->toBase()->push($o->envioAlmacen)->filter(fn (?EnvioAlmacen $e) => $e && $e->estado !== EnvioAlmacen::ANULADO)
            ->concat($o->comprobantes->where('estado', '<>', Comprobante::ANULADO))
            ->filter(fn ($x) => $x->guia_serie !== null)
            ->map(fn ($x) => ['serie' => $x->guia_serie, 'numero' => $x->guia_numero, 'fecha' => $x->guia_fecha?->toDateString()])
            ->unique(fn ($g) => $g['serie'].'-'.$g['numero'])->values();
    }

    /** Sus comprobantes registrados. */
    public function index(Request $request)
    {
        $p = $this->proveedor($request);
        $f = $request->validate([
            'estado' => ['nullable', Rule::in(array_keys(Comprobante::ESTADOS))],
            'buscar' => ['nullable', 'string', 'max:50'],
            'orden_id' => ['nullable', 'integer'],
            'por_pagina' => ['nullable', 'integer', 'min:5', 'max:100'],
        ]);
        $base = Comprobante::where('empresa_id', $p->empresa_id)->where('proveedor_id', $p->id);
        $rechazados = $this->rechazados($p);
        $conteo = (clone $base)->selectRaw('estado, count(*) as n')->groupBy('estado')->pluck('n', 'estado');
        $buscar = trim((string) ($f['buscar'] ?? ''));
        $pagina = $base
            ->when($f['estado'] ?? null, fn ($q, $e) => $q->where('estado', $e))
            ->when($f['orden_id'] ?? null, fn ($q, $id) => $q->where('orden_id', $id))
            ->when($buscar !== '', fn ($q) => $q->where(fn ($w) => $w->where(fn ($s) => $this->porSerieNumero($s, $buscar))
                ->orWhereHas('orden', fn ($o) => $this->porNumeroOrden($o, $buscar))))
            ->with(['orden' => fn ($q) => $q->with(['tipoOrden:id,nombre,abreviatura', 'requerimiento:id,correlativo,codigo_area,anio', 'valorizacion:id,numero', 'valorizacionAlimentacion:id,numero', 'valorizacionHospedaje:id,numero']), 'moneda:id,codigo,simbolo', 'pagos', 'programacion'])
            ->orderByDesc('id')
            ->paginate((int) ($f['por_pagina'] ?? 20));

        return response()->json([
            'data' => collect($pagina->items())->map(fn (Comprobante $c) => self::fila($c))->values(),
            'total' => $pagina->total(),
            'pagina' => $pagina->currentPage(),
            'por_pagina' => $pagina->perPage(),
            'conteo' => $conteo,
            'rechazados' => $rechazados,
        ]);
    }

    public function show(Request $request, Comprobante $comprobante)
    {
        $this->verificar($this->proveedor($request), $comprobante);

        return response()->json(['data' => self::fila($comprobante) + [
            'pendiente_orden' => Comprobante::pendienteDe($comprobante->orden, $comprobante->id),
        ]]);
    }

    /** Registrar comprobante (queda en borrador). */
    public function store(Request $request)
    {
        $p = $this->proveedor($request);
        $ordenId = (int) $request->validate(['orden_id' => ['required', 'integer']], ['orden_id.required' => 'Elige la orden.'])['orden_id'];
        $c = DB::transaction(function () use ($request, $p, $ordenId) {
            $orden = Orden::where('empresa_id', $p->empresa_id)->where('proveedor_id', $p->id)->whereKey($ordenId)->lockForUpdate()->first();
            if (! $orden) {
                throw ValidationException::withMessages(['orden_id' => ['Esa orden no es tuya.']]);
            }
            abort_unless($orden->estado === Orden::ENVIADA, 409, 'Solo se registran comprobantes de órdenes enviadas (esta está '.mb_strtolower(Orden::ESTADOS[$orden->estado]).').');
            $datos = ReglasComprobante::validar($request->all(), $orden);
            $anio = (int) now(Requerimiento::ZONA)->format('Y');
            $c = new Comprobante($datos);
            $c->forceFill([
                'empresa_id' => $p->empresa_id, 'correlativo' => Comprobante::siguienteCorrelativo($p->empresa_id, $anio), 'anio' => $anio,
                'orden_id' => $orden->id, 'proveedor_id' => $p->id, 'moneda_id' => $orden->moneda_id,
                'tipo_comprobante' => TipoComprobante::find($datos['tipo_comprobante_id'])->nombre,
            ])->save();

            return $c;
        });

        return response()->json(['message' => 'Comprobante '.$c->serie_numero.' registrado. Revisa los datos y envíalo con sus archivos.', 'data' => self::fila($c->fresh())], 201);
    }

    /** Corregir un borrador. */
    public function update(Request $request, Comprobante $comprobante)
    {
        $this->verificar($this->proveedor($request), $comprobante);
        $c = DB::transaction(function () use ($request, $comprobante) {
            $orden = Orden::whereKey($comprobante->orden_id)->lockForUpdate()->first();
            $c = Comprobante::whereKey($comprobante->id)->lockForUpdate()->first();
            abort_unless($c->editable(), 409, 'Este comprobante ya se envió: no se puede corregir. Si está mal, anúlalo y registra otro.');
            $datos = ReglasComprobante::validar($request->all(), $orden, $c);
            $c->fill($datos);
            $c->tipo_comprobante = TipoComprobante::find($datos['tipo_comprobante_id'])->nombre;
            $c->save();

            return $c;
        });

        return response()->json(['message' => 'Comprobante corregido.', 'data' => self::fila($c->fresh())]);
    }

    /** Borrar un borrador (aún no se envió a nadie). */
    public function destroy(Request $request, Comprobante $comprobante)
    {
        $this->verificar($this->proveedor($request), $comprobante);
        abort_unless($comprobante->editable(), 409, 'Este comprobante ya se envió: no se puede borrar. Si está mal, anúlalo.');
        $comprobante->delete();

        return response()->json(['message' => 'Comprobante borrado.']);
    }

    /**
     * ENVIAR: con el PDF y el XML del comprobante (y los de la guía y el
     * informe, si los tiene) manda el correo a los «Correos de recepción». Los archivos no
     * se guardan. Si no llegó a ningún correo, sigue en borrador.
     */
    public function enviar(Request $request, Comprobante $comprobante, CorreoEmpresa $correo)
    {
        $p = $this->proveedor($request);
        $this->verificar($p, $comprobante);
        abort_unless($comprobante->editable(), 409, 'Este comprobante ya se envió.');
        if ($motivo = $this->motivoNoEnvia($p)) {
            abort(409, $motivo);
        }
        $conGuia = $comprobante->guia_serie !== null;
        $pdf = ['required', 'file', 'extensions:pdf', 'mimes:pdf', 'max:'.self::MAX_KB];
        $xml = ['file', 'extensions:xml', 'mimetypes:text/xml,application/xml,text/plain', 'max:'.self::MAX_KB];
        $request->validate([
            'factura_pdf' => $pdf,
            'factura_xml' => ['required', ...$xml],
            'guia_pdf' => $conGuia ? $pdf : ['prohibited'],
            'guia_xml' => $conGuia ? ['nullable', ...$xml] : ['prohibited'],
            'informe_pdf' => $comprobante->informe_numero !== null ? $pdf : ['prohibited'],
        ], [
            'factura_pdf.required' => 'Adjunta el PDF del comprobante.',
            'factura_xml.required' => 'Adjunta el XML del comprobante.',
            'guia_pdf.required' => 'Adjunta el PDF de la guía.',
            'informe_pdf.required' => 'Adjunta el PDF del informe.',
            'informe_pdf.prohibited' => 'Este comprobante no tiene informe: registra sus datos primero.',
            '*.extensions' => 'El archivo no es del tipo pedido.',
            'factura_pdf.mimes' => 'El PDF del comprobante no es un PDF válido.',
            'guia_pdf.mimes' => 'El PDF de la guía no es un PDF válido.',
            'informe_pdf.mimes' => 'El PDF del informe no es un PDF válido.',
            '*.mimetypes' => 'El XML no es un archivo XML válido.',
            '*.max' => 'Cada archivo puede pesar hasta '.(self::MAX_KB / 1024).' MB.',
            '*.prohibited' => 'Este comprobante no tiene guía: registra sus datos primero.',
        ]);
        // Los datos siguen valiendo (otro comprobante pudo usar lo pendiente).
        ReglasComprobante::validar($comprobante->only(['tipo_comprobante_id', 'serie', 'numero', 'monto', 'detraccion_tasa', 'detraccion', 'corriente', 'detraccion_cuenta', 'guia_serie', 'guia_numero', 'informe_numero'])
            + ['fecha_emision' => $comprobante->fecha_emision->toDateString(), 'fecha_vencimiento' => $comprobante->fecha_vencimiento?->toDateString(), 'guia_fecha' => $comprobante->guia_fecha?->toDateString(), 'informe_fecha' => $comprobante->informe_fecha?->toDateString()],
            $comprobante->orden, $comprobante);

        $base = $comprobante->tipo_comprobante.'-'.$comprobante->serie_numero;
        $archivos = [];
        foreach (['factura_pdf' => [$base, 'pdf'], 'factura_xml' => [$base, 'xml'],
            'guia_pdf' => ['GUIA-'.$comprobante->guia_serie.'-'.$comprobante->guia_numero, 'pdf'],
            'guia_xml' => ['GUIA-'.$comprobante->guia_serie.'-'.$comprobante->guia_numero, 'xml'],
            'informe_pdf' => ['INFORME-'.str_replace('/', '-', (string) $comprobante->informe_numero), 'pdf']] as $campo => [$nombre, $ext]) {
            $f = $request->file($campo);
            if ($f instanceof UploadedFile) {
                $archivos[$campo] = ['nombre' => str_replace(' ', '_', $nombre).'.'.$ext, 'contenido' => $f->get(),
                    'mime' => $ext === 'pdf' ? 'application/pdf' : 'application/xml'];
            }
        }

        $resultado = $correo->enviarComprobante($comprobante, $archivos);
        if (! $resultado['enviados']) {
            throw ValidationException::withMessages(['correo' => ['No se pudo enviar el correo: '.(reset($resultado['errores']) ?: 'no hay correos de recepción.').' Inténtalo otra vez.']]);
        }
        $c = DB::transaction(function () use ($comprobante, $archivos, $resultado) {
            $c = Comprobante::whereKey($comprobante->id)->lockForUpdate()->first();
            abort_unless($c->editable(), 409, 'Este comprobante ya se envió.');
            $c->marcarEnviado(array_map(fn ($a) => $a['nombre'], $archivos));
            $c->correo_destinos = $resultado['enviados'];
            $c->correo_enviado_en = now();
            $c->correo_error = $resultado['errores'] ? mb_substr(collect($resultado['errores'])->map(fn ($m, $correo) => "$correo: $m")->implode(' | '), 0, 300) : null;
            $c->save();

            return $c;
        });
        $n = count($resultado['enviados']);

        return response()->json([
            'message' => "Comprobante {$c->serie_numero} enviado a ".($n === 1 ? '1 correo' : "$n correos").' de recepción de '.$p->empresa->razon_social.'.',
            'aviso' => $resultado['errores'] ? 'No llegó a: '.implode(', ', array_keys($resultado['errores'])).'.' : null,
            'data' => self::fila($c->fresh()),
        ]);
    }

    /** Anular un comprobante enviado (con motivo; aviso por correo a quienes lo recibieron). */
    public function anular(Request $request, Comprobante $comprobante, CorreoEmpresa $correo)
    {
        $this->verificar($this->proveedor($request), $comprobante);
        $data = $request->validate(['motivo' => ['required', 'string', 'max:300']], ['motivo.required' => 'Escribe por qué anulas el comprobante.']);
        $motivo = mb_strtoupper(preg_replace('/\s+/u', ' ', trim($data['motivo'])));
        if ($motivo === '') {
            throw ValidationException::withMessages(['motivo' => ['Escribe por qué anulas el comprobante.']]);
        }
        DB::transaction(function () use ($comprobante, $motivo) {
            $c = Comprobante::whereKey($comprobante->id)->lockForUpdate()->first();
            abort_if($c->estado === Comprobante::ANULADO, 409, 'El comprobante ya está anulado.');
            abort_unless($c->estado === Comprobante::ENVIADO, 409, 'Un borrador no se anula: bórralo.');
            abort_if($c->programacion()->exists(), 409, 'La empresa ya programó el pago de este comprobante. Si está mal, avisa a Logística.');
            $c->anular($motivo);
        });
        $c = $comprobante->fresh();
        $error = $correo->avisarAnulacion($c);

        return response()->json([
            'message' => "Comprobante {$c->serie_numero} anulado. Ya puedes registrar otro.",
            'aviso' => $error ? 'No se pudo avisar por correo: '.$error : null,
            'data' => self::fila($c),
        ]);
    }

    // ------------------------------------------------------------------

    /** Una fila (también la usa la pantalla interna de comprobantes recibidos). */
    public static function fila(Comprobante $c): array
    {
        $c->loadMissing(['orden' => fn ($q) => $q->with(['tipoOrden:id,nombre,abreviatura', 'requerimiento:id,correlativo,codigo_area,anio', 'valorizacion:id,numero', 'valorizacionAlimentacion:id,numero', 'valorizacionHospedaje:id,numero']), 'moneda:id,codigo,simbolo']);

        return [
            'id' => $c->id,
            'numero_registro' => $c->numero_registro,
            'estado' => $c->estado,
            'editable' => $c->editable(),
            'orden_id' => $c->orden_id,
            'orden_numero' => $c->orden?->numero,
            'orden_total' => (float) $c->orden?->total,
            'guia_recibida' => $c->orden?->envioAlmacen?->guia,
            'tipo_orden' => $c->orden?->tipoOrden?->nombre,
            'tipo_orden_abreviatura' => $c->orden?->tipoOrden?->abreviatura,
            'requerimiento_numero' => $c->orden?->origen(),
            'tipo_comprobante_id' => $c->tipo_comprobante_id,
            'tipo_comprobante' => $c->tipo_comprobante,
            'serie' => $c->serie,
            'numero' => $c->numero,
            'serie_numero' => $c->serie_numero,
            'fecha_emision' => $c->fecha_emision?->format('Y-m-d'),
            'fecha_vencimiento' => $c->fecha_vencimiento?->format('Y-m-d'),
            'moneda' => $c->moneda?->simbolo,
            'monto' => (float) $c->monto,
            'detraccion_tasa' => $c->detraccion_tasa === null ? null : (float) $c->detraccion_tasa,
            'detraccion' => $c->detraccion === null ? null : (float) $c->detraccion,
            'corriente' => $c->corriente === null ? null : (float) $c->corriente,
            'detraccion_cuenta' => $c->detraccion_cuenta,
            'guia_serie' => $c->guia_serie,
            'guia_numero' => $c->guia_numero,
            'guia_fecha' => $c->guia_fecha?->format('Y-m-d'),
            'informe_numero' => $c->informe_numero,
            'informe_fecha' => $c->informe_fecha?->format('Y-m-d'),
            // Si el administrador lo rechazó: por qué.
            'motivo_rechazo' => $c->revision === Comprobante::RECHAZADA ? $c->revision_motivo : null,
            // Con el pago programado ya no lo puede anular (ver `anular`).
            'programado' => $c->programacion !== null,
            // Nueva fecha de pago que puso Tesorería. Solo la fecha: su comentario es interno.
            'reprogramado_para' => $c->programacion?->reprogramada_para?->toDateString(),
            // Lo que ya le pagaron: al proveedor y su detracción.
            'pago' => self::pago($c, PagoProveedor::PROVEEDOR),
            'pago_detraccion' => self::pago($c, PagoProveedor::DETRACCION),
            'enviado_en' => $c->enviado_en?->toIso8601String(),
            'archivos' => array_values($c->archivos ?? []),
            'correos_enviados' => count($c->correo_destinos ?? []),
            'correo_error' => $c->correo_error,
            'motivo_anulacion' => $c->motivo_anulacion,
            'anulado_en' => $c->anulado_en?->toIso8601String(),
        ];
    }

    private static function pago(Comprobante $c, string $tipo): ?array
    {
        $p = $c->pagoVigente($tipo);

        return $p ? ['fecha' => $p->fecha->toDateString(), 'monto' => (float) $p->monto, 'banco' => $p->banco, 'operacion' => $p->operacion] : null;
    }

    /** Por qué todavía no se pueden enviar comprobantes (o null si sí). */
    private function motivoNoEnvia(Proveedor $p): ?string
    {
        $empresa = $p->empresa;
        if (! $empresa->tieneCorreoEnvio()) {
            return 'La empresa aún no configuró su correo de envío. Avisa a Logística.';
        }
        if (! CorreoRecepcion::where('empresa_id', $empresa->id)->queRecibe('facturas')->exists()) {
            return 'La empresa aún no registró los correos que reciben los comprobantes. Avisa a Logística.';
        }

        return null;
    }

    /** Los que rechazó el administrador: tiene que anularlos y registrar otro. */
    private function rechazados(Proveedor $p): Collection
    {
        return Comprobante::where('empresa_id', $p->empresa_id)->where('proveedor_id', $p->id)
            ->where('estado', Comprobante::ENVIADO)->where('revision', Comprobante::RECHAZADA)->orderBy('id')->get(['id', 'tipo_comprobante', 'serie', 'numero'])
            ->map(fn (Comprobante $c) => $c->tipo_comprobante.' '.$c->serie_numero);
    }

    /** Por serie y número: «E001-56» encuentra «E001-0056» (sin contar los ceros de la izquierda). */
    private function porSerieNumero(Builder $q, string $texto): Builder
    {
        $txt = mb_strtoupper(preg_replace('/\s+/u', '', $texto));
        if (preg_match('/^([A-Z0-9]+)-0*(\d+)$/', $txt, $m)) {
            return $q->where('serie', $m[1])->whereRaw("LTRIM(numero, '0') = ?", [$m[2]]);
        }

        return $q->whereRaw("serie || '-' || numero LIKE ?", ['%'.str_replace(['%', '_'], ['\%', '\_'], $txt).'%']);
    }

    /** «00001-2026», «00001» o «1». */
    private function porNumeroOrden(Builder $q, string $texto): Builder
    {
        if (preg_match('/^0*(\d{1,5})(?:-(\d{4}))?$/', trim($texto), $m)) {
            return $q->where('correlativo', (int) $m[1])->when(isset($m[2]), fn ($w) => $w->where('anio', (int) $m[2]));
        }

        return $q->whereRaw('1 = 0');
    }

    private function verificar(Proveedor $p, Comprobante $c): void
    {
        abort_unless($c->empresa_id === $p->empresa_id && $c->proveedor_id === $p->id, 404);
    }

    private function proveedor(Request $request): Proveedor
    {
        $p = $request->user();
        abort_unless($p instanceof Proveedor, 403);

        return $p;
    }
}
