<?php

namespace App\Http\Controllers;

use App\Models\Orden;
use App\Models\Proveedor;
use App\Services\OrdenFormato;
use App\Services\OrdenPdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * «Mis órdenes» del proveedor (Bloque E2, fase 5): las órdenes de compra y
 * servicio que Logística le envió (aprobadas y enviadas; si luego se anula,
 * la ve anulada con el motivo). Al abrirla por primera vez queda anotado
 * (vista_proveedor_en) para que el logístico sepa que ya la vio.
 */
class OrdenesProveedorController extends Controller
{
    /** Datos internos que el proveedor no necesita ver. */
    private const OCULTOS = ['editable', 'historial', 'motivo_rechazo', 'rechazada_en', 'enviada_aprobacion_en', 'ronda', 'pendiente_de',
        'modo_aprobacion', 'correo_error', 'correo_enviado_en', 'whatsapp_en', 'whatsapp_valido', 'requerimiento_envio_id', 'condicion_pago_id'];

    public function index(Request $request)
    {
        $proveedor = $this->proveedor($request);
        $filtros = $request->validate([
            'vista' => ['nullable', Rule::in(['nuevas', 'todas'])],
            'buscar' => ['nullable', 'string', 'max:50'],
            'por_pagina' => ['nullable', 'integer', 'min:5', 'max:100'],
        ]);
        $base = $this->suyas($proveedor);
        $nuevas = fn (Builder $q) => $q->where('estado', Orden::ENVIADA)->whereNull('vista_proveedor_en');
        $resumen = ['nuevas' => $nuevas(clone $base)->count(), 'todas' => (clone $base)->count()];

        $pagina = $base
            ->when(($filtros['vista'] ?? null) === 'nuevas', $nuevas)
            ->when(trim((string) ($filtros['buscar'] ?? '')) !== '', function ($q) use ($filtros) {
                // Por número: «00001-2026», «00001» o «1».
                if (preg_match('/^0*(\d{1,5})(?:-(\d{4}))?$/', trim($filtros['buscar']), $m)) {
                    $q->where('correlativo', (int) $m[1])->when(isset($m[2]), fn ($w) => $w->where('anio', (int) $m[2]));
                } else {
                    $q->whereRaw('1 = 0');
                }
            })
            ->with(['tipoOrden:id,nombre,abreviatura', 'moneda:id,codigo,simbolo', 'proyecto:id,codigo,nombre',
                'requerimiento:id,correlativo,codigo_area,anio', 'valorizacion:id,numero', 'valorizacionAlimentacion:id,numero', 'valorizacionHospedaje:id,numero'])
            ->orderByDesc('enviada_proveedor_en')->orderByDesc('id')
            ->paginate((int) ($filtros['por_pagina'] ?? 20));

        return response()->json([
            'data' => collect($pagina->items())->map(fn (Orden $o) => [
                'id' => $o->id,
                'numero' => $o->numero,
                'fecha' => $o->fecha?->format('Y-m-d'),
                'estado' => $o->estado,
                'tipo_orden' => $o->tipoOrden?->nombre,
                'tipo_orden_abreviatura' => $o->tipoOrden?->abreviatura,
                'requerimiento_numero' => $o->origen(),
                'proyecto' => $o->proyecto?->nombre,
                'moneda' => $o->moneda?->simbolo,
                'total' => (float) $o->total,
                'enviada_en' => $o->enviada_proveedor_en?->toIso8601String(),
                'nueva' => $o->estado === Orden::ENVIADA && $o->vista_proveedor_en === null,
                'motivo_anulacion' => $o->estado === Orden::ANULADA ? $o->motivo_anulacion : null,
            ])->values(),
            'total' => $pagina->total(),
            'pagina' => $pagina->currentPage(),
            'por_pagina' => $pagina->perPage(),
            'resumen' => $resumen,
        ]);
    }

    public function show(Request $request, Orden $orden)
    {
        $proveedor = $this->proveedor($request);
        $this->verificar($proveedor, $orden);
        if ($orden->estado === Orden::ENVIADA && $orden->vista_proveedor_en === null) {
            $orden->forceFill(['vista_proveedor_en' => now()])->save();
        }

        return response()->json(['data' => array_diff_key(OrdenFormato::detalle($orden), array_flip(self::OCULTOS))]);
    }

    public function pdf(Request $request, Orden $orden, OrdenPdf $pdf)
    {
        $this->verificar($this->proveedor($request), $orden);

        return $pdf->generar($orden);
    }

    private function suyas(Proveedor $proveedor): Builder
    {
        return Orden::where('empresa_id', $proveedor->empresa_id)->where('proveedor_id', $proveedor->id)
            ->whereNotNull('enviada_proveedor_en');
    }

    private function verificar(Proveedor $proveedor, Orden $orden): void
    {
        abort_unless($this->suyas($proveedor)->whereKey($orden->id)->exists(), 404);
    }

    private function proveedor(Request $request): Proveedor
    {
        $p = $request->user();
        abort_unless($p instanceof Proveedor, 403);

        return $p;
    }
}
