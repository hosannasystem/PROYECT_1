<?php

namespace App\Http\Controllers;

use App\Models\CorreoRecepcion;
use App\Models\EnvioAlmacen;
use App\Models\EnvioAlmacenItem;
use App\Models\Orden;
use App\Models\Proveedor;
use App\Models\ReingresoAlmacen;
use App\Models\Requerimiento;
use App\Services\CorreoEmpresa;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * «Conformidad de material recepcionado en almacén» del proveedor (Bloque F,
 * hoja «Parte de proveedor»). Ve, por producto, si el almacén lo dio
 * CONFORME u OBSERVADO y el comentario del almacén. De lo observado hace el
 * REINGRESO: fecha de compromiso de llegada, guía, cantidad y comentario
 * (EDITAR = guardar borrador) y lo ENVÍA con el PDF de la guía, que va por
 * correo a los «Correos de recepción» de la empresa (no se guarda).
 */
class ConformidadProveedorController extends Controller
{
    private const MAX_KB = 10240; // 10 MB

    public function opciones(Request $request)
    {
        $p = $this->proveedor($request);
        $motivo = $this->motivoNoEnvia($p);

        return response()->json([
            'puede_enviar' => $motivo === null,
            'motivo_no_envia' => $motivo,
            'max_mb' => self::MAX_KB / 1024,
            'hoy' => now()->setTimezone(Requerimiento::ZONA)->toDateString(),
        ]);
    }

    /** Sus productos ya revisados por el almacén. `ver`: observados (por reingresar o reingreso en ruta) | todos. */
    public function index(Request $request)
    {
        $p = $this->proveedor($request);
        $request->validate([
            'ver' => ['nullable', Rule::in(['observados', 'todos'])],
            'buscar' => ['nullable', 'string', 'max:100'],
        ]);
        $buscar = trim((string) $request->query('buscar'));
        $base = EnvioAlmacenItem::whereNotNull('recibido_en')
            ->whereHas('envio', fn ($q) => $q->where('empresa_id', $p->empresa_id)->where('proveedor_id', $p->id)->where('estado', EnvioAlmacen::EN_RUTA))
            ->when($buscar !== '', function ($q) use ($buscar) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], mb_strtoupper($buscar)).'%';
                $q->where(fn ($w) => $w->where('descripcion', 'like', $like)
                    ->orWhereHas('envio.requerimiento', fn ($r) => $r->whereRaw("LPAD(correlativo::text, 4, '0') || '-' || LPAD(codigo_area::text, 4, '0') || '-' || anio LIKE ?", [$like]))
                    ->orWhereHas('envio.orden', fn ($o) => $o->whereRaw("LPAD(correlativo::text, 5, '0') || '-' || anio LIKE ?", [$like]))
                    ->orWhereHas('ordenItemGenerado.orden', fn ($o) => $o->where('estado', Orden::ENVIADA)->whereRaw("LPAD(correlativo::text, 5, '0') || '-' || anio LIKE ?", [$like])));
            });
        $observados = [EnvioAlmacenItem::OBSERVADO, EnvioAlmacenItem::REINGRESO_EN_RUTA];
        $items = (clone $base)
            ->when($request->query('ver', 'observados') === 'observados', fn ($q) => $q->whereIn('estado', $observados))
            ->with(['envio.requerimiento:id,correlativo,codigo_area,anio,area_nombre', 'envio.orden:id,correlativo,anio,tipo_orden_id', 'envio.orden.tipoOrden:id,abreviatura', 'ordenItemGenerado.orden.tipoOrden:id,abreviatura',
                'envio.almacen:id,nombre', 'unidadMedida:id,abreviatura', 'reingresos'])
            ->orderByDesc('recibido_en')->orderBy('id')->limit(300)->get();

        return response()->json([
            'data' => $items->map(fn (EnvioAlmacenItem $i) => $this->fila($i))->values(),
            'observados' => (clone $base)->whereIn('estado', $observados)->count(),
        ]);
    }

    /** EDITAR: guarda (o crea) el borrador del reingreso de un producto observado. */
    public function guardar(Request $request, EnvioAlmacenItem $item)
    {
        $p = $this->proveedor($request);
        $this->verificar($p, $item);
        $hoy = now()->setTimezone(Requerimiento::ZONA)->toDateString();
        $data = $request->validate([
            'fecha_compromiso' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$hoy],
            'guia' => ['nullable', 'string', 'max:30', 'regex:/^[A-Za-z0-9]+(-[A-Za-z0-9]+)*$/'],
            'cantidad' => ['nullable', 'numeric', 'gt:0', 'max:99999999999', 'decimal:0,3'],
            'comentario_proveedor' => ['nullable', 'string', 'max:300'],
        ], [
            'fecha_compromiso.required' => 'Elige la fecha en que llegará el material.',
            'fecha_compromiso.after_or_equal' => 'La fecha de compromiso no puede ser pasada.',
            'guia.regex' => 'Escribe la guía como E001-0056 (letras, números y guion).',
            'cantidad.gt' => 'La cantidad debe ser mayor que 0.',
            'cantidad.decimal' => 'La cantidad puede tener hasta 3 decimales.',
        ], ['fecha_compromiso' => 'fecha de compromiso', 'guia' => 'guía', 'comentario_proveedor' => 'comentario']);
        if (isset($data['cantidad']) && (float) $data['cantidad'] > (float) $item->cantidad + 0.0005) {
            throw ValidationException::withMessages(['cantidad' => ['No puede ser más de lo que pidió la orden en este envío ('.self::numero((float) $item->cantidad).').']]);
        }
        $texto = fn ($v) => ($t = mb_strtoupper(preg_replace('/\s+/u', ' ', trim((string) $v)))) === '' ? null : $t;

        DB::transaction(function () use ($item, $data, $texto) {
            $i = EnvioAlmacenItem::whereKey($item->id)->lockForUpdate()->first();
            $r = $i->reingresoAbierto()->first();
            abort_if($r && ! $r->editable(), 409, 'El reingreso ya se envió: espera a que el almacén lo reciba.');
            if (! $r) {
                abort_unless($i->estado === EnvioAlmacenItem::OBSERVADO, 409, 'Solo se reingresa un producto observado por el almacén.');
                $r = $i->abrirReingreso();
            }
            $r->fill([
                'fecha_compromiso' => $data['fecha_compromiso'],
                'guia' => $texto($data['guia'] ?? null),
                'cantidad' => isset($data['cantidad']) ? round((float) $data['cantidad'], 3) : null,
                'comentario_proveedor' => $texto($data['comentario_proveedor'] ?? null),
            ])->save();
        });

        return response()->json(['message' => 'Reingreso guardado. Falta enviarlo con el PDF de la guía.', 'data' => $this->fila($item->fresh())]);
    }

    /** Borra el borrador del reingreso. */
    public function borrar(Request $request, EnvioAlmacenItem $item)
    {
        $this->verificar($this->proveedor($request), $item);
        DB::transaction(function () use ($item) {
            $r = ReingresoAlmacen::where('envio_almacen_item_id', $item->id)->where('estado', '<>', ReingresoAlmacen::RECIBIDO)->lockForUpdate()->first();
            abort_unless($r, 404, 'No hay un reingreso por enviar.');
            abort_unless($r->editable(), 409, 'El reingreso ya se envió: no se borra.');
            $r->delete();
        });

        return response()->json(['message' => 'Reingreso borrado.', 'data' => $this->fila($item->fresh())]);
    }

    /** ENVIAR: con el PDF de la guía, a los «Correos de recepción»; el producto queda «reingreso en ruta». */
    public function enviar(Request $request, EnvioAlmacenItem $item, CorreoEmpresa $correo)
    {
        $p = $this->proveedor($request);
        $this->verificar($p, $item);
        if ($motivo = $this->motivoNoEnvia($p)) {
            abort(409, $motivo);
        }
        $r = $item->reingresoAbierto()->first();
        abort_unless($r, 409, 'Primero guarda el reingreso (fecha, guía y cantidad).');
        abort_unless($r->editable(), 409, 'El reingreso ya se envió.');
        $faltan = [];
        if ($r->guia === null) {
            $faltan['guia'] = ['Escribe el número de la guía.'];
        }
        if ($r->cantidad === null) {
            $faltan['cantidad'] = ['Escribe la cantidad que vuelves a enviar.'];
        }
        if ($faltan) {
            throw ValidationException::withMessages($faltan);
        }
        $request->validate(['guia_pdf' => ['required', 'file', 'extensions:pdf', 'mimes:pdf', 'max:'.self::MAX_KB]], [
            'guia_pdf.required' => 'Sube el PDF de la guía.',
            'guia_pdf.extensions' => 'La guía debe ser un archivo PDF.',
            'guia_pdf.mimes' => 'La guía no es un PDF válido.',
            'guia_pdf.max' => 'El PDF puede pesar hasta '.(self::MAX_KB / 1024).' MB.',
        ]);
        /** @var UploadedFile $f */
        $f = $request->file('guia_pdf');
        $pdf = ['nombre' => 'GUIA-'.$r->guia.'.pdf', 'contenido' => $f->get()];

        $resultado = $correo->enviarReingreso($r, $pdf);
        if (! $resultado['enviados']) {
            throw ValidationException::withMessages(['correo' => ['No se pudo enviar el correo: '.(reset($resultado['errores']) ?: 'no hay correos de recepción.').' Inténtalo otra vez.']]);
        }
        DB::transaction(function () use ($r, $pdf, $resultado) {
            $x = ReingresoAlmacen::whereKey($r->id)->lockForUpdate()->first();
            abort_unless($x->editable(), 409, 'El reingreso ya se envió.');
            $x->marcarEnviado($pdf['nombre']);
            $x->forceFill([
                'correo_destinos' => $resultado['enviados'],
                'correo_enviado_en' => now(),
                'correo_error' => $resultado['errores'] ? mb_substr(collect($resultado['errores'])->map(fn ($m, $c) => "$c: $m")->implode(' | '), 0, 300) : null,
            ])->save();
        });
        $n = count($resultado['enviados']);

        return response()->json([
            'message' => "Guía {$r->guia} enviada a ".($n === 1 ? '1 correo' : "$n correos").' de recepción. El almacén registrará el reingreso cuando llegue.',
            'aviso' => $resultado['errores'] ? 'No llegó a: '.implode(', ', array_keys($resultado['errores'])).'.' : null,
            'data' => $this->fila($item->fresh()),
        ]);
    }

    // ---------- Formatos ----------

    private function fila(EnvioAlmacenItem $i): array
    {
        $i->loadMissing(['envio.requerimiento', 'envio.orden.tipoOrden', 'envio.almacen', 'unidadMedida', 'reingresos']);
        $e = $i->envio;
        $recibido = $i->cantidadTotalRecibida();
        $abierto = $i->reingresos->firstWhere('estado', '<>', ReingresoAlmacen::RECIBIDO);

        return [
            'id' => $i->id,
            'requerimiento_numero' => $e->requerimiento?->numero,
            'area' => $e->requerimiento?->area_nombre,
            'orden_numero' => $i->numeroOrden(soloEnviada: true),
            'almacen' => $e->almacen?->nombre,
            'guia_envio' => $e->guia,
            'descripcion' => $i->descripcion,
            'unidad' => $i->unidadMedida?->abreviatura,
            'cantidad' => (float) $i->cantidad,
            'recibido' => $recibido,
            'faltante' => max(0.0, round((float) $i->cantidad - $recibido, 3)),
            'estado' => $i->estado,
            'conformidad' => match ($i->estado) {
                EnvioAlmacenItem::CONFORME => 'CONFORME',
                EnvioAlmacenItem::CERRADO => 'FALTANTE CERRADO',
                default => 'OBSERVADO',
            },
            'cierre_cantidad' => $i->cierre_cantidad === null ? null : (float) $i->cierre_cantidad,
            'comentario' => $i->comentario,
            'estado_material' => EnvioAlmacenItem::ESTADOS_MATERIAL[$i->estado_material] ?? null,
            'fecha_ingreso' => $i->fecha_ingreso?->format('Y-m-d'),
            'puede_reingresar' => $i->estado === EnvioAlmacenItem::OBSERVADO,
            'reingreso' => $abierto ? self::reingreso($abierto) : null,
            'reingresos' => $i->reingresos->where('estado', ReingresoAlmacen::RECIBIDO)->map(fn ($r) => self::reingreso($r))->values()->all(),
        ];
    }

    public static function reingreso(ReingresoAlmacen $r): array
    {
        return [
            'id' => $r->id,
            'numero' => $r->numero,
            'estado' => $r->estado,
            'estado_texto' => ReingresoAlmacen::ESTADOS[$r->estado] ?? $r->estado,
            'fecha_compromiso' => $r->fecha_compromiso?->format('Y-m-d'),
            'guia' => $r->guia,
            'cantidad' => $r->cantidad === null ? null : (float) $r->cantidad,
            'comentario_proveedor' => $r->comentario_proveedor,
            'enviado_en' => $r->enviado_en?->toIso8601String(),
            'archivo' => $r->archivo,
            'cantidad_recibida' => $r->cantidad_recibida === null ? null : (float) $r->cantidad_recibida,
            'fecha_reingreso' => $r->fecha_reingreso?->format('Y-m-d'),
            'estado_material' => EnvioAlmacenItem::ESTADOS_MATERIAL[$r->estado_material] ?? null,
            'ubicacion' => $r->ubicacion,
            'comentario' => $r->comentario,
            'resultado' => $r->resultado,
            'recibido_en' => $r->recibido_en?->toIso8601String(),
        ];
    }

    private static function numero(float $n): string
    {
        return rtrim(rtrim(number_format($n, 3, '.', ''), '0'), '.');
    }

    // ---------- Acceso ----------

    private function motivoNoEnvia(Proveedor $p): ?string
    {
        $empresa = $p->empresa;
        if (! $empresa->tieneCorreoEnvio()) {
            return 'La empresa aún no configuró su correo de envío. Avisa a Logística.';
        }
        if (! CorreoRecepcion::where('empresa_id', $empresa->id)->queRecibe('guias')->exists()) {
            return 'La empresa aún no registró los correos que reciben las guías. Avisa a Logística.';
        }

        return null;
    }

    private function verificar(Proveedor $p, EnvioAlmacenItem $i): void
    {
        $e = $i->envio;
        abort_unless($e && $e->empresa_id === $p->empresa_id && $e->proveedor_id === $p->id && $e->estado === EnvioAlmacen::EN_RUTA && $i->recibido_en, 404);
    }

    private function proveedor(Request $request): Proveedor
    {
        $p = $request->user();
        abort_unless($p instanceof Proveedor, 403);

        return $p;
    }
}
