<?php

namespace App\Http\Controllers;

use App\Models\CuentaEmpleado;
use App\Models\Empleado;
use App\Models\Proveedor;
use App\Models\Requerimiento;
use App\Models\RequerimientoEnvio;
use App\Models\RequerimientoItem;
use App\Models\RequerimientoItemAsignacion as Asignacion;
use App\Models\RequerimientoOrdenCambio;
use App\Models\RubroProveedor;
use App\Models\TipoRequerimiento;
use App\Models\TrasladoAlmacenItem;
use App\Services\CorreoEmpresa;
use App\Services\SeguimientoRequerimiento;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Logística envía un requerimiento aprobado a proveedores (Bloque E1), según
 * la hoja del usuario: 1) OK en la lista, 2) ver los productos, 3-4) elegir
 * el proveedor de cada producto (buscar por RUC), 5) enviar y avisar por
 * WhatsApp y por correo (con la cuenta del «Correo de envío» del gerente). Un producto observado o sin respuesta se
 * puede enviar a otro proveedor (el anterior queda «retirado»).
 */
class EnvioRequerimientoController extends Controller
{
    /** Estados en los que se puede enviar (atendido = ya no queda nada por enviar). */
    private const ENVIABLES = [Requerimiento::APROBADO, Requerimiento::ENVIADO, Requerimiento::OBSERVADO, Requerimiento::PARCIAL];

    /** Proveedores aprobados de la empresa, para elegir (buscar por RUC, nombre o código). */
    public function proveedores(Request $request)
    {
        $request->validate(['buscar' => ['nullable', 'string', 'max:100'], 'rubro_id' => ['nullable', 'integer']]);
        $empresaId = $request->user()->empresa_id;
        $texto = trim((string) $request->query('buscar'));

        $lista = Proveedor::where('empresa_id', $empresaId)->where('estado', Proveedor::ESTADO_APROBADO)
            ->when($texto !== '', function ($q) use ($texto) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], mb_strtoupper($texto)).'%';
                $q->where(function ($w) use ($like, $texto) {
                    $w->where('ruc', 'like', $like)->orWhere('razon_social', 'like', $like);
                    if (preg_match('/^(?:PRO)?0*(\d{1,6})$/i', $texto, $m)) {
                        $w->orWhere('codigo', (int) $m[1]);
                    }
                });
            })
            ->when($request->integer('rubro_id'), fn ($q, $id) => $q->whereHas('rubros', fn ($r) => $r->whereKey($id)))
            ->with('rubros')->orderBy('razon_social')->limit(100)
            ->get(['id', 'codigo', 'ruc', 'razon_social', 'celular', 'correo']);

        return response()->json(['data' => $lista, 'rubros' => RubroProveedor::activos($empresaId)]);
    }

    public function show(Request $request, Requerimiento $requerimiento)
    {
        $this->verificarEmpresa($request, $requerimiento);

        return response()->json(['data' => $this->detalle($requerimiento)]);
    }

    /**
     * Enviar productos a proveedores: asignaciones = [{item_id, proveedor_id}].
     * Producto sin proveedor → se asigna; con proveedor que no respondió u
     * observó → se cambia de proveedor; atendido → no se puede.
     */
    public function enviar(Request $request, Requerimiento $requerimiento, SeguimientoRequerimiento $seguimiento, CorreoEmpresa $correo)
    {
        $this->verificarEmpresa($request, $requerimiento);
        $data = $request->validate([
            'asignaciones' => ['required', 'array', 'min:1', 'max:500'],
            'asignaciones.*.item_id' => ['required', 'integer', 'distinct'],
            'asignaciones.*.proveedor_id' => ['required', 'integer'],
        ], [
            'asignaciones.required' => 'Elige el proveedor de al menos un producto.',
            'asignaciones.min' => 'Elige el proveedor de al menos un producto.',
            'asignaciones.*.item_id.distinct' => 'Un producto está dos veces.',
            'asignaciones.*.proveedor_id.required' => 'Falta elegir el proveedor de un producto.',
        ]);
        $logistico = $this->empleadoLogistica($request->user());

        $items = RequerimientoItem::where('requerimiento_id', $requerimiento->id)->get()->keyBy('id');
        $provIds = collect($data['asignaciones'])->pluck('proveedor_id')->map(fn ($id) => (int) $id)->unique();
        $proveedores = Proveedor::where('empresa_id', $requerimiento->empresa_id)->whereIn('id', $provIds)->get()->keyBy('id');
        $errores = [];
        foreach ($data['asignaciones'] as $i => $a) {
            if (! $items->has((int) $a['item_id'])) {
                $errores["asignaciones.$i.item_id"] = ['Ese producto no es de este requerimiento.'];
            }
            $p = $proveedores->get((int) $a['proveedor_id']);
            if (! $p) {
                $errores["asignaciones.$i.proveedor_id"] = ['Ese proveedor no existe en tu empresa.'];
            } elseif (! $p->estaAprobado()) {
                $errores["asignaciones.$i.proveedor_id"] = ["Solo se envía a proveedores aprobados: {$p->razon_social} no lo está."];
            }
        }
        if ($errores) {
            throw ValidationException::withMessages($errores);
        }

        $resultado = DB::transaction(function () use ($requerimiento, $data, $items, $logistico, $seguimiento) {
            $req = Requerimiento::whereKey($requerimiento->id)->lockForUpdate()->first();
            abort_unless(in_array($req->estado, self::ENVIABLES, true), 409, $req->estado === Requerimiento::ATENDIDO
                ? 'Este requerimiento ya está atendido por completo.'
                : 'Solo se envían requerimientos aprobados (este está «'.mb_strtolower(Requerimiento::ESTADOS[$req->estado]).'»).');

            $vigentes = Asignacion::whereIn('requerimiento_item_id', $items->keys())
                ->where('estado', '<>', Asignacion::RETIRADO)->with('envio:id,proveedor_id')
                ->lockForUpdate()->get()->keyBy('requerimiento_item_id');
            $ahora = now();
            $envios = [];
            $errores = [];
            $cambiados = 0;
            foreach ($data['asignaciones'] as $i => $a) {
                $itemId = (int) $a['item_id'];
                $provId = (int) $a['proveedor_id'];
                $actual = $vigentes->get($itemId);
                if ($actual) {
                    $n = $items[$itemId]->item;
                    if ($actual->estado === Asignacion::ATENDIDO) {
                        $errores["asignaciones.$i.item_id"] = ["El producto $n ya fue atendido por su proveedor: no se puede cambiar."];

                        continue;
                    }
                    if ($actual->envio->proveedor_id === $provId) {
                        $errores["asignaciones.$i.proveedor_id"] = ["El producto $n ya está enviado a ese proveedor."];

                        continue;
                    }
                    $actual->forceFill(['estado' => Asignacion::RETIRADO, 'retirado_en' => $ahora, 'retirado_por' => $logistico->id])->save();
                    $cambiados++;
                }
                $envio = $envios[$provId] ??= $this->envioPara($req, $provId, $logistico, $ahora);
                $nueva = new Asignacion;
                $nueva->forceFill([
                    'requerimiento_item_id' => $itemId, 'requerimiento_envio_id' => $envio->id,
                    'empleado_id' => $logistico->id, 'enviado_en' => $ahora,
                ])->save();
            }
            if ($errores) {
                throw ValidationException::withMessages($errores);
            }
            $seguimiento->recalcular($req);

            return ['envios' => array_values(array_map(fn ($e) => $e->id, $envios)), 'cambiados' => $cambiados];
        });

        $n = count($data['asignaciones']);
        $p = count($resultado['envios']);
        $avisoCorreo = $this->enviarCorreos($requerimiento, $resultado['envios'], $correo);

        return response()->json([
            'message' => ($n === 1 ? '1 producto enviado' : "$n productos enviados").($p === 1 ? ' a 1 proveedor.' : " a $p proveedores.")
                .($resultado['cambiados'] ? ' ('.$resultado['cambiados'].' con cambio de proveedor)' : ''),
            'correo' => $avisoCorreo,
            'envios' => $resultado['envios'],
            'data' => $this->detalle($requerimiento->fresh()),
        ]);
    }

    /** Cambia cuándo se genera la orden de este requerimiento (antes o después de recibir en almacén), con motivo. */
    public function ordenMomento(Request $request, Requerimiento $requerimiento)
    {
        $this->verificarEmpresa($request, $requerimiento);
        $request->merge(['motivo' => mb_strtoupper(trim(preg_replace('/\s+/u', ' ', (string) $request->input('motivo'))))]);
        $data = $request->validate([
            'orden_momento' => ['required', Rule::in(array_keys(TipoRequerimiento::ORDEN_MOMENTOS))],
            'motivo' => ['required', 'string', 'max:300'],
        ], [
            'orden_momento.*' => 'Elige cuándo se genera la orden.',
            'motivo.required' => 'Escribe por qué lo cambias.',
            'motivo.max' => 'El motivo puede tener como máximo 300 letras.',
        ]);
        $logistico = $this->empleadoLogistica($request->user());

        DB::transaction(function () use ($requerimiento, $data, $logistico) {
            $req = Requerimiento::whereKey($requerimiento->id)->lockForUpdate()->first();
            $bloqueo = $req->bloqueoOrdenMomento();
            abort_if($bloqueo !== null, 409, (string) $bloqueo);
            abort_if($req->orden_momento === $data['orden_momento'], 409, 'El requerimiento ya está así. Actualiza la página.');
            (new RequerimientoOrdenCambio)->forceFill([
                'requerimiento_id' => $req->id, 'de' => $req->orden_momento, 'a' => $data['orden_momento'],
                'motivo' => $data['motivo'], 'empleado_id' => $logistico->id, 'nombre' => mb_strtoupper($logistico->nombre_completo),
            ])->save();
            $req->forceFill(['orden_momento' => $data['orden_momento']])->save();
        });

        return response()->json([
            'message' => 'Listo: la orden se generará '.mb_strtolower(TipoRequerimiento::ORDEN_MOMENTOS[$data['orden_momento']]).'.',
            'data' => $this->detalle($requerimiento->fresh()),
        ]);
    }

    /** «Correo» de la tarjeta del proveedor: lo envía (otra vez) con el PDF de sus productos. */
    public function correo(Request $request, Requerimiento $requerimiento, RequerimientoEnvio $envio, CorreoEmpresa $correo)
    {
        $this->verificarEmpresa($request, $requerimiento);
        abort_unless($envio->requerimiento_id === $requerimiento->id, 404);
        abort_unless($envio->asignacionesVigentes()->exists(), 409, 'Ese proveedor ya no tiene productos de este requerimiento.');
        abort_unless($requerimiento->empresa->tieneCorreoEnvio(), 409, 'El gerente aún no configuró el «Correo de envío» de la empresa: avisa al proveedor por WhatsApp.');

        $error = $correo->enviarRequerimiento($envio);
        if ($error !== null) {
            throw ValidationException::withMessages(['correo' => [$error]]);
        }

        return response()->json([
            'message' => "Correo enviado a {$envio->proveedor->correo}.",
            'data' => $this->detalle($requerimiento->fresh()),
        ]);
    }

    /**
     * Después de enviar: un correo a cada proveedor con el PDF de sus
     * productos. Si falla, el envío ya quedó hecho (se avisa y se puede
     * reintentar con el botón «Correo»).
     */
    private function enviarCorreos(Requerimiento $req, array $envioIds, CorreoEmpresa $correo): array
    {
        if (! $req->empresa->tieneCorreoEnvio()) {
            return ['configurado' => false, 'enviados' => 0, 'errores' => []];
        }
        $enviados = 0;
        $errores = [];
        foreach (RequerimientoEnvio::whereIn('id', $envioIds)->with('proveedor')->get() as $envio) {
            $error = $correo->enviarRequerimiento($envio);
            if ($error === null) {
                $enviados++;
            } else {
                $errores[] = $envio->proveedor->razon_social.': '.$error;
            }
        }

        return ['configurado' => true, 'enviados' => $enviados, 'errores' => $errores];
    }

    /** Abre WhatsApp con el mensaje ya escrito al celular del proveedor (y lo registra). */
    public function whatsapp(Request $request, Requerimiento $requerimiento, RequerimientoEnvio $envio)
    {
        $this->verificarEmpresa($request, $requerimiento);
        abort_unless($envio->requerimiento_id === $requerimiento->id, 404);
        $proveedor = $envio->proveedor;
        $numero = self::numeroWhatsapp($proveedor->celular);
        if ($numero === null) {
            throw ValidationException::withMessages(['celular' => ["El celular de {$proveedor->razon_social} no es válido ({$proveedor->celular}). Pídele que lo corrija en sus datos generales."]]);
        }
        $envio->forceFill(['whatsapp_en' => now()])->save();

        return response()->json([
            'url' => 'https://wa.me/'.$numero.'?text='.rawurlencode(self::mensaje($proveedor, $requerimiento)),
            'whatsapp_en' => $envio->whatsapp_en,
        ]);
    }

    /** «Hola PEPITO SAC, te hemos enviado el Requerimiento N° 0001-0007-2026, para tu atención.» */
    public static function mensaje(Proveedor $proveedor, Requerimiento $req): string
    {
        return "Hola {$proveedor->razon_social}, te hemos enviado el Requerimiento N° {$req->numero}, para tu atención."
            .' Ingresa a tu portal de proveedor para verlo: '.rtrim(config('app.frontend_url'), '/').'/login?actor=proveedor';
    }

    /** Celular peruano de 9 dígitos (o con 51 delante) → 51XXXXXXXXX; si no, null. */
    public static function numeroWhatsapp(?string $celular): ?string
    {
        $d = preg_replace('/\D/', '', (string) $celular);
        if (strlen($d) === 11 && str_starts_with($d, '51')) {
            $d = substr($d, 2);
        }

        return preg_match('/^9\d{8}$/', $d) ? '51'.$d : null;
    }

    /** Todo lo que muestra la pantalla de envío. */
    private function detalle(Requerimiento $req): array
    {
        $req->load([
            'items.partida.presupuesto.proyecto', 'items.repartos.partida.presupuesto.proyecto', 'items.gasto.presupuesto.proyecto', 'items.centroAdicional.presupuesto.proyecto', 'items.partidaCorporativa.grupo', 'items.partidaCorporativa.presupuesto',
            'items.asignaciones' => fn ($q) => $q->orderBy('id'),
            'items.asignaciones.envio.proveedor:id,codigo,ruc,razon_social',
            'envios.proveedor:id,codigo,ruc,razon_social,celular,correo,estado',
            'envios.logistico:id,nombre_completo',
            'envios.asignaciones:id,requerimiento_envio_id,requerimiento_item_id,estado',
            'comentarios',
        ]);
        $formato = $req->paraFormato();
        $porItem = $req->items->keyBy('id');
        // «Atender desde almacén»: movimientos entre almacenes pedidos con este requerimiento (sin anulados).
        $traslados = TrasladoAlmacenItem::where('requerimiento_id', $req->id)->where('estado', '<>', TrasladoAlmacenItem::ANULADO)
            ->with(['traslado.origen:id,codigo', 'traslado.destino:id,codigo'])->orderBy('id')->get()->groupBy('requerimiento_item_id');

        $formato['items'] = collect($formato['items'])->map(function ($it) use ($porItem, $traslados, $req) {
            $it['centro_costo'] = implode("\n", $porItem[$it['id']]->lineasCentroCosto((bool) $req->proyecto_id));
            $asigs = $porItem[$it['id']]->asignaciones;
            $vig = $asigs->first(fn ($a) => $a->estado !== Asignacion::RETIRADO);
            $resumen = fn ($a) => [
                'id' => $a->id,
                'estado' => $a->estado,
                'estado_texto' => Asignacion::ESTADOS[$a->estado],
                'proveedor' => $a->envio->proveedor->only(['id', 'codigo_texto', 'ruc', 'razon_social']),
                'enviado_en' => $a->enviado_en,
                'atendido_en' => $a->atendido_en,
                'observado_en' => $a->observado_en,
                'comentario' => $a->comentario,
                'reingreso' => $a->reingreso,
                'retirado_en' => $a->retirado_en,
            ];

            return $it + [
                'asignacion' => $vig ? $resumen($vig) : null,
                'anteriores' => $asigs->filter(fn ($a) => $a->estado === Asignacion::RETIRADO)->map($resumen)->values(),
                'se_puede_enviar' => ! $vig || $vig->puedeRetirarse(),
                'traslados' => ($traslados[$it['id']] ?? collect())->map(fn (TrasladoAlmacenItem $t) => [
                    'id' => $t->id,
                    'numero' => $t->traslado->numero,
                    'origen' => $t->traslado->origen->codigo,
                    'destino' => $t->traslado->destino->codigo,
                    'cantidad' => (float) $t->cantidad,
                    'estado' => $t->estado,
                    'estado_texto' => TrasladoAlmacenItem::ESTADOS[$t->estado],
                ])->values(),
            ];
        })->values()->all();

        $formato['envios'] = $req->envios->map(function ($e) {
            $vig = $e->asignaciones->where('estado', '<>', Asignacion::RETIRADO);

            return [
                'id' => $e->id,
                'proveedor' => $e->proveedor->only(['id', 'codigo_texto', 'ruc', 'razon_social', 'celular', 'correo']),
                'logistico' => $e->logistico?->nombre_completo,
                'enviado_en' => $e->enviado_en,
                'reenviado_en' => $e->reenviado_en,
                'whatsapp_en' => $e->whatsapp_en,
                'correo_enviado_en' => $e->correo_enviado_en,
                'correo_error' => $e->correo_error,
                'whatsapp_valido' => self::numeroWhatsapp($e->proveedor->celular) !== null,
                'productos' => $vig->count(),
                'atendidos' => $vig->where('estado', Asignacion::ATENDIDO)->count(),
                'observados' => $vig->where('estado', Asignacion::OBSERVADO)->count(),
            ];
        })->filter(fn ($e) => $e['productos'] > 0)->values()->all();

        $formato['comentarios'] = $req->comentarios->map->only(['id', 'nombre', 'cargo', 'texto', 'created_at'])->values()->all();
        $formato['se_puede_enviar'] = in_array($req->estado, self::ENVIABLES, true);
        $formato['orden_momentos'] = collect(TipoRequerimiento::ORDEN_MOMENTOS)->map(fn ($texto, $valor) => ['valor' => $valor, 'texto' => $texto])->values();
        $formato['orden_momento_texto'] = TipoRequerimiento::ORDEN_MOMENTOS[$req->orden_momento];
        $formato['orden_momento_bloqueo'] = $req->bloqueoOrdenMomento(); // null = se puede cambiar
        $formato['orden_cambios'] = $req->ordenCambios()->get()->map(fn ($c) => [
            'id' => $c->id, 'a_texto' => TipoRequerimiento::ORDEN_MOMENTOS[$c->a], 'motivo' => $c->motivo, 'nombre' => $c->nombre, 'created_at' => $c->created_at,
        ])->all();
        $formato['correo_configurado'] = $req->empresa()->first()?->tieneCorreoEnvio() ?? false;

        return $formato;
    }

    /** El envío del requerimiento a ese proveedor (lo crea la primera vez). */
    private function envioPara(Requerimiento $req, int $provId, Empleado $logistico, $ahora): RequerimientoEnvio
    {
        $envio = RequerimientoEnvio::where('requerimiento_id', $req->id)->where('proveedor_id', $provId)->lockForUpdate()->first();
        if ($envio) {
            $envio->forceFill(['reenviado_en' => $ahora])->save();

            return $envio;
        }
        $envio = new RequerimientoEnvio;
        $envio->forceFill([
            'requerimiento_id' => $req->id, 'proveedor_id' => $provId,
            'empleado_id' => $logistico->id, 'enviado_en' => $ahora,
        ])->save();

        return $envio;
    }

    /** El registro (lugar) de Logística con el que actúa. */
    private function empleadoLogistica(CuentaEmpleado $cuenta): Empleado
    {
        return $cuenta->empleadosActivos()->whereHas('area', fn ($q) => $q->whereJsonContains('modulos', 'logistica'))
            ->orderBy('id')->firstOrFail();
    }

    private function verificarEmpresa(Request $request, Requerimiento $req): void
    {
        abort_unless($req->empresa_id === $request->user()->empresa_id, 404);
    }
}
