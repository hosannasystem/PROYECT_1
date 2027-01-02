<?php

namespace App\Http\Controllers;

use App\Models\Proveedor;
use App\Models\Requerimiento;
use App\Models\RequerimientoEnvio;
use App\Models\RequerimientoItemAsignacion as Asignacion;
use App\Services\RequerimientoPdf;
use App\Services\SeguimientoRequerimiento;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * «Requerimientos pendientes por atender» del proveedor que entró (Bloque
 * E1, fase 3). Ve solo los productos que Logística le asignó (los que le
 * quitaron para dárselos a otro proveedor ya no aparecen). Por producto o
 * todos juntos:
 *  - ATENDER OK: enviado → atendido;
 *  - COMENTARIO: enviado → observado (con el motivo);
 *  - REINGRESO DE ATENCIÓN OK: observado → atendido (reingreso).
 * Un producto con OK ya no cambia. El seguimiento del requerimiento lo
 * recalcula el sistema en cada respuesta.
 */
class RequerimientosProveedorController extends Controller
{
    /** El requerimiento sigue abierto a respuestas (atendido = ya no queda nada). */
    private const ABIERTOS = [Requerimiento::APROBADO, Requerimiento::ENVIADO, Requerimiento::OBSERVADO, Requerimiento::PARCIAL];

    public function index(Request $request)
    {
        $proveedor = $this->proveedor($request);
        $filtros = $request->validate([
            'estado' => ['nullable', 'in:pendientes,atendidos'],
            'buscar' => ['nullable', 'string', 'max:50'],
            'por_pagina' => ['nullable', 'integer', 'min:5', 'max:100'],
        ]);
        // Respuestas de sus productos vigentes, por envío.
        $conteos = fn (string $estado) => Asignacion::selectRaw('count(*)')
            ->whereColumn('requerimiento_envio_id', 'requerimiento_envios.id')->where('estado', $estado);

        $base = RequerimientoEnvio::where('proveedor_id', $proveedor->id)
            ->whereHas('asignacionesVigentes')
            ->whereHas('requerimiento', fn ($q) => $q->where('empresa_id', $proveedor->empresa_id));
        $pendiente = fn ($q) => $q->whereHas('asignacionesVigentes', fn ($a) => $a->whereIn('estado', [Asignacion::ENVIADO, Asignacion::OBSERVADO]));

        $resumen = [
            'pendientes' => (clone $base)->where($pendiente)->count(),
            'atendidos' => (clone $base)->whereDoesntHave('asignacionesVigentes', fn ($a) => $a->whereIn('estado', [Asignacion::ENVIADO, Asignacion::OBSERVADO]))->count(),
        ];

        $pagina = $base
            ->when(($filtros['estado'] ?? null) === 'pendientes', fn ($q) => $q->where($pendiente))
            ->when(($filtros['estado'] ?? null) === 'atendidos', fn ($q) => $q->whereDoesntHave('asignacionesVigentes',
                fn ($a) => $a->whereIn('estado', [Asignacion::ENVIADO, Asignacion::OBSERVADO])))
            ->when(trim((string) ($filtros['buscar'] ?? '')) !== '', function ($q) use ($filtros) {
                // Por número: «0001-0007-2026», «0001» o «1».
                $partes = array_map('intval', array_filter(explode('-', trim($filtros['buscar'])), 'strlen'));
                $q->whereHas('requerimiento', fn ($r) => $r->where('correlativo', $partes[0] ?? 0)
                    ->when(isset($partes[1]), fn ($w) => $w->where('codigo_area', $partes[1]))
                    ->when(isset($partes[2]), fn ($w) => $w->where('anio', $partes[2])));
            })
            ->addSelect(['requerimiento_envios.*',
                'productos' => Asignacion::selectRaw('count(*)')->whereColumn('requerimiento_envio_id', 'requerimiento_envios.id')
                    ->where('estado', '<>', Asignacion::RETIRADO),
                'sin_respuesta' => $conteos(Asignacion::ENVIADO),
                'atendidos' => $conteos(Asignacion::ATENDIDO),
                'observados' => $conteos(Asignacion::OBSERVADO),
            ])
            ->with(['requerimiento' => fn ($q) => $q->with(['proyecto:id,codigo,nombre', 'tipoRequerimiento:id,nombre'])])
            ->orderByRaw('(SELECT count(*) FROM requerimiento_item_asignaciones a WHERE a.requerimiento_envio_id = requerimiento_envios.id AND a.estado IN (?, ?)) = 0', [Asignacion::ENVIADO, Asignacion::OBSERVADO])
            ->orderByDesc('enviado_en')->orderByDesc('id')
            ->paginate((int) ($filtros['por_pagina'] ?? 20));

        $pagina->getCollection()->transform(fn (RequerimientoEnvio $e) => [
            'id' => $e->requerimiento_id,
            'numero' => $e->requerimiento->numero,
            'fecha' => $e->requerimiento->fecha?->toDateString(),
            'area_nombre' => $e->requerimiento->area_nombre,
            'proyecto' => $e->requerimiento->proyecto,
            'tipo' => $e->requerimiento->tipoRequerimiento?->nombre,
            'recibido_en' => $e->enviado_en,
            'actualizado_en' => $e->reenviado_en,
            'productos' => (int) $e->productos,
            'sin_respuesta' => (int) $e->sin_respuesta,
            'atendidos' => (int) $e->atendidos,
            'observados' => (int) $e->observados,
        ]);

        return response()->json($pagina->toArray() + ['resumen' => $resumen]);
    }

    public function show(Request $request, Requerimiento $requerimiento)
    {
        $envio = $this->suyo($request, $requerimiento);

        return response()->json(['data' => $this->detalle($requerimiento, $envio)]);
    }

    /**
     * ATENDER OK / REINGRESO DE ATENCIÓN OK. item_ids vacío o ausente =
     * «Atender todo» (todos los que faltan, observados incluidos).
     */
    public function atender(Request $request, Requerimiento $requerimiento, SeguimientoRequerimiento $seguimiento)
    {
        $envio = $this->suyo($request, $requerimiento);
        $this->puedeResponder($request);
        $data = $request->validate([
            'item_ids' => ['nullable', 'array', 'max:500'],
            'item_ids.*' => ['integer', 'distinct'],
        ]);

        $n = $this->responder($requerimiento, $envio, $data['item_ids'] ?? [], $seguimiento, function (Asignacion $a, $ahora) {
            $a->forceFill([
                'estado' => Asignacion::ATENDIDO,
                'atendido_en' => $ahora,
                'reingreso' => $a->estado === Asignacion::OBSERVADO,
            ])->save();
        }, [Asignacion::ENVIADO, Asignacion::OBSERVADO]);

        return response()->json([
            'message' => $n === 1 ? '1 producto atendido (OK).' : "$n productos atendidos (OK).",
            'data' => $this->detalle($requerimiento->fresh(), $envio),
        ]);
    }

    /** COMENTARIO: no puede atender esos productos (o le falta algo). */
    public function observar(Request $request, Requerimiento $requerimiento, SeguimientoRequerimiento $seguimiento)
    {
        $envio = $this->suyo($request, $requerimiento);
        $this->puedeResponder($request);
        $request->merge(['comentario' => mb_strtoupper(trim(preg_replace('/\s+/u', ' ', (string) $request->input('comentario'))))]);
        $data = $request->validate([
            'item_ids' => ['required', 'array', 'min:1', 'max:500'],
            'item_ids.*' => ['integer', 'distinct'],
            'comentario' => ['required', 'string', 'max:300'],
        ], [
            'item_ids.required' => 'Marca al menos un producto.',
            'item_ids.min' => 'Marca al menos un producto.',
            'comentario.required' => 'Escribe el comentario: por qué no puedes atenderlo.',
            'comentario.max' => 'El comentario puede tener hasta 300 letras.',
        ]);

        $n = $this->responder($requerimiento, $envio, $data['item_ids'], $seguimiento, function (Asignacion $a, $ahora) use ($data) {
            $a->forceFill(['estado' => Asignacion::OBSERVADO, 'observado_en' => $ahora, 'comentario' => $data['comentario']])->save();
        }, [Asignacion::ENVIADO, Asignacion::OBSERVADO]);

        return response()->json([
            'message' => ($n === 1 ? '1 producto observado.' : "$n productos observados.").' Logística verá tu comentario.',
            'data' => $this->detalle($requerimiento->fresh(), $envio),
        ]);
    }

    /** PDF del requerimiento con solo sus productos y la columna ATENDER. */
    public function pdf(Request $request, Requerimiento $requerimiento, RequerimientoPdf $pdf)
    {
        $this->suyo($request, $requerimiento);

        return $pdf->generar($requerimiento, $this->proveedor($request));
    }

    /**
     * Aplica $cambio a los productos pedidos (todos los que falten si
     * $itemIds está vacío) y recalcula el seguimiento. Devuelve cuántos.
     */
    private function responder(Requerimiento $requerimiento, RequerimientoEnvio $envio, array $itemIds, SeguimientoRequerimiento $seguimiento, callable $cambio, array $desde): int
    {
        return DB::transaction(function () use ($requerimiento, $envio, $itemIds, $seguimiento, $cambio, $desde) {
            $req = Requerimiento::whereKey($requerimiento->id)->lockForUpdate()->first();
            abort_unless(in_array($req->estado, self::ABIERTOS, true), 409, $req->estado === Requerimiento::ATENDIDO
                ? 'Este requerimiento ya está atendido.'
                : 'Este requerimiento ya no se puede atender (está «'.mb_strtolower(Requerimiento::ESTADOS[$req->estado] ?? $req->estado).'»).');

            $suyas = Asignacion::where('requerimiento_envio_id', $envio->id)->where('estado', '<>', Asignacion::RETIRADO)
                ->with('item:id,item')->lockForUpdate()->get()->keyBy('requerimiento_item_id');

            if ($itemIds) {
                $errores = [];
                foreach ($itemIds as $i => $itemId) {
                    $a = $suyas->get((int) $itemId);
                    if (! $a) {
                        $errores["item_ids.$i"] = ['Ese producto ya no está a tu cargo (Logística pudo enviarlo a otro proveedor). Actualiza la página.'];
                    } elseif (! in_array($a->estado, $desde, true)) {
                        $errores["item_ids.$i"] = ["El producto {$a->item->item} ya tiene OK: no se puede cambiar."];
                    }
                }
                if ($errores) {
                    throw ValidationException::withMessages($errores);
                }
                // toBase(): en una colección de modelos, only() filtra por id del modelo, no por la clave.
                $elegidas = $suyas->toBase()->only(array_map('intval', $itemIds));
            } else {
                $elegidas = $suyas->filter(fn ($a) => in_array($a->estado, $desde, true));
                abort_if($elegidas->isEmpty(), 409, 'No te queda ningún producto por atender en este requerimiento.');
            }

            $ahora = now();
            foreach ($elegidas as $a) {
                $cambio($a, $ahora);
            }
            $seguimiento->recalcular($req);

            return $elegidas->count();
        });
    }

    /** Cabecera + solo sus productos vigentes, con su respuesta. */
    private function detalle(Requerimiento $req, RequerimientoEnvio $envio): array
    {
        $req->load('empresa:id,razon_social,ruc,direccion,correo,telefono');
        $asignaciones = Asignacion::where('requerimiento_envio_id', $envio->id)->where('estado', '<>', Asignacion::RETIRADO)
            ->with(['item' => fn ($q) => $q->with(['unidadMedida:id,nombre,abreviatura', 'fase:id,nombre,codigo', 'partida.presupuesto.proyecto', 'repartos.partida.presupuesto.proyecto', 'gasto.presupuesto.proyecto', 'centroAdicional.presupuesto.proyecto', 'partidaCorporativa.grupo', 'partidaCorporativa.presupuesto'])])
            ->get()->sortBy(fn ($a) => $a->item->item)->values();

        return [
            'id' => $req->id,
            'numero' => $req->numero,
            'fecha' => $req->fecha?->toDateString(),
            'area_nombre' => $req->area_nombre,
            'solicitante_nombre' => $req->solicitante_nombre,
            'proyecto' => $req->proyecto()->first(['id', 'codigo', 'nombre']),
            'tipo' => $req->tipoRequerimiento()->value('nombre'),
            'empresa' => $req->empresa,
            'abierto' => in_array($req->estado, self::ABIERTOS, true),
            'recibido_en' => $envio->enviado_en,
            'actualizado_en' => $envio->reenviado_en,
            'items' => $asignaciones->map(fn (Asignacion $a) => [
                'id' => $a->item->id,
                'item' => $a->item->item,
                'descripcion' => $a->item->descripcion,
                'unidad_medida' => $a->item->unidadMedida,
                'cantidad' => $a->item->cantidad,
                'centro_costo' => implode("\n", $a->item->lineasCentroCosto((bool) $req->proyecto_id)),
                'observaciones' => $a->item->observaciones,
                'fase' => $a->item->fase,
                'estado' => $a->estado,
                'comentario' => $a->comentario,
                'reingreso' => $a->reingreso,
                'recibido_en' => $a->enviado_en,
                'atendido_en' => $a->atendido_en,
                'observado_en' => $a->observado_en,
            ])->all(),
        ];
    }

    /** Su envío de ese requerimiento (404 si no se lo enviaron o ya no tiene productos). */
    private function suyo(Request $request, Requerimiento $requerimiento): RequerimientoEnvio
    {
        $proveedor = $this->proveedor($request);
        abort_unless($requerimiento->empresa_id === $proveedor->empresa_id, 404);
        $envio = RequerimientoEnvio::where('requerimiento_id', $requerimiento->id)->where('proveedor_id', $proveedor->id)
            ->whereHas('asignacionesVigentes')->first();
        abort_if($envio === null, 404);

        return $envio;
    }

    /** Mientras su cuenta está pendiente de aprobación ve, pero no responde. */
    private function puedeResponder(Request $request): void
    {
        abort_unless($this->proveedor($request)->estaAprobado(), 403,
            'Tu cuenta está pendiente de aprobación por Logística: podrás responder cuando la aprueben.');
    }

    private function proveedor(Request $request): Proveedor
    {
        $p = $request->user();
        abort_unless($p instanceof Proveedor, 403);

        return $p;
    }
}
