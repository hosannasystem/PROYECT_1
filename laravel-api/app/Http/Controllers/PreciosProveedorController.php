<?php

namespace App\Http\Controllers;

use App\Models\Cotizacion;
use App\Models\CotizacionPrecioEnvio;
use App\Models\CotizacionProveedor;
use App\Models\CuentaEmpleado;
use App\Models\Empleado;
use App\Models\Proveedor;
use App\Models\User;
use App\Services\AprobacionPrecios;
use App\Services\PreciosProveedor;
use App\Services\RevisionPrecios;
use Illuminate\Http\Request;

/**
 * «Precios de proveedor» (hoja del gerente y del administrador): elegir
 * proveedor, ver sus precios con la columna APROBAR, el cuadro comparativo
 * de una lista y el historial de precios modificados.
 * - /staff: el gerente (permiso precios.aprobar); decide cuando le toca.
 * - /empleado: el administrador corporativo (decide cuando le toca) y
 *   Logística (solo mira, para seguir sus listas).
 */
class PreciosProveedorController extends Controller
{
    /** Quién es, si puede decidir y cuántos precios tiene pendientes. */
    public function resumen(Request $request)
    {
        $a = $this->acceso($request);
        $modo = AprobacionPrecios::modo($a['empresa_id']);

        return response()->json([
            'quien' => $a['quien'],
            'modo' => $modo,
            'modo_texto' => CotizacionPrecioEnvio::MODOS[$modo] ?? $modo,
            'pendientes' => $a['quien'] ? RevisionPrecios::pendientes($a['empresa_id'], $a['quien'])->count() : 0,
        ]);
    }

    /** Proveedores a los que se les envió alguna lista (los que tienen pendientes, primero). */
    public function proveedores(Request $request)
    {
        $a = $this->acceso($request);
        $buscar = trim((string) $request->query('buscar', ''));
        $cps = CotizacionProveedor::whereNotNull('enviado_en')
            ->whereHas('cotizacion', fn ($q) => $q->where('empresa_id', $a['empresa_id']))
            ->get(['id', 'proveedor_id', 'cotizacion_id']);
        $pend = RevisionPrecios::pendientesPorEnvio($a['empresa_id'], $a['quien']);

        $porProveedor = $cps->groupBy('proveedor_id');
        $lista = Proveedor::whereIn('id', $porProveedor->keys())
            ->when($buscar !== '', fn ($q) => $q->where(fn ($w) => $w->where('razon_social', 'ilike', '%'.addcslashes($buscar, '%_\\').'%')
                ->orWhere('ruc', 'like', '%'.preg_replace('/\D/', '', $buscar).'%')))
            ->get(['id', 'empresa_id', 'codigo', 'ruc', 'razon_social', 'estado'])
            ->map(fn (Proveedor $p) => [
                'id' => $p->id,
                'codigo' => $p->codigo_texto,
                'ruc' => $p->ruc,
                'razon_social' => $p->razon_social,
                'listas' => $porProveedor[$p->id]->count(),
                'pendientes' => $porProveedor[$p->id]->sum(fn ($cp) => $pend[$cp->id] ?? 0),
            ])
            ->sortBy([['pendientes', 'desc'], ['codigo', 'asc']])->values();

        return response()->json(['data' => $lista]);
    }

    /** Listas que se le enviaron a un proveedor, con su avance y mis pendientes. */
    public function listasDeProveedor(Request $request, Proveedor $proveedor)
    {
        $a = $this->acceso($request);
        abort_unless($proveedor->empresa_id === $a['empresa_id'], 404);
        $cps = CotizacionProveedor::where('proveedor_id', $proveedor->id)->whereNotNull('enviado_en')
            ->with(['cotizacion' => fn ($q) => $q->withCount('items')->with('moneda:id,codigo,simbolo')])
            ->orderByDesc('enviado_en')->orderByDesc('id')->get();
        $avance = PreciosProveedor::avance($cps->pluck('id')->all());
        $pend = RevisionPrecios::pendientesPorEnvio($a['empresa_id'], $a['quien']);

        return response()->json(['data' => $cps->map(fn (CotizacionProveedor $cp) => [
            'id' => $cp->cotizacion_id,
            'numero' => $cp->cotizacion->numero,
            'estado' => $cp->cotizacion->estado,
            'moneda' => $cp->cotizacion->moneda,
            'items' => $cp->cotizacion->items_count,
            'enviado_en' => $cp->enviado_en,
            'avance' => $avance[$cp->id] ?? PreciosProveedor::avanceVacio(),
            'pendientes' => $pend[$cp->id] ?? 0,
        ])->values()]);
    }

    /** Listas de la empresa ya enviadas (para el cuadro comparativo). */
    public function listas(Request $request)
    {
        $a = $this->acceso($request);
        $buscar = trim((string) $request->query('buscar', ''));
        $listas = Cotizacion::where('empresa_id', $a['empresa_id'])->whereIn('estado', [Cotizacion::ENVIADA, Cotizacion::ANULADA])
            ->when(preg_match('/^(\d{1,6})(?:-(\d{4}))?$/', $buscar, $m) === 1, fn ($q) => $q->where('correlativo', (int) $m[1])
                ->when($m[2] ?? null, fn ($w, $anio) => $w->where('anio', (int) $anio)))
            ->withCount(['items', 'cotizacionProveedores as proveedores_count' => fn ($q) => $q->whereNotNull('enviado_en')])
            ->with('moneda:id,codigo,simbolo')
            ->orderByDesc('anio')->orderByDesc('correlativo')->limit(100)->get();

        return response()->json(['data' => $listas->map(fn (Cotizacion $c) => [
            'id' => $c->id,
            'numero' => $c->numero,
            'estado' => $c->estado,
            'moneda' => $c->moneda,
            'items' => $c->items_count,
            'proveedores' => $c->proveedores_count,
            'enviada_en' => $c->enviada_en,
        ])->values()]);
    }

    /** Precios de un proveedor en una lista, con la columna APROBAR para quien le toca. */
    public function detalle(Request $request, Cotizacion $cotizacion, Proveedor $proveedor)
    {
        $a = $this->acceso($request);
        abort_unless($cotizacion->empresa_id === $a['empresa_id'], 404);
        $cp = CotizacionProveedor::where('cotizacion_id', $cotizacion->id)->where('proveedor_id', $proveedor->id)
            ->whereNotNull('enviado_en')->first();
        abort_if($cp === null, 404);

        $datos = PreciosProveedor::detalle($cp, true);
        $puede = $a['quien'] !== null && $cotizacion->estado === Cotizacion::ENVIADA;
        $datos['items'] = collect($datos['items'])->map(fn ($i) => $i + [
            'puedo_decidir' => $puede && ($i['ultimo']['pendiente_de'] ?? null) === $a['quien'],
        ])->values();
        $datos['proveedor'] = ['id' => $proveedor->id, 'codigo' => $proveedor->codigo_texto, 'ruc' => $proveedor->ruc, 'razon_social' => $proveedor->razon_social];
        $datos['quien'] = $a['quien'];

        return response()->json(['data' => $datos]);
    }

    /** APROBAR: decisiones [{envio_id, aprueba}] de los precios que le tocan. */
    public function decidir(Request $request)
    {
        $a = $this->acceso($request);
        abort_if($a['quien'] === null, 403, 'Tú no apruebas precios de proveedores.');
        $data = $request->validate([
            'decisiones' => ['required', 'array', 'min:1', 'max:500'],
            'decisiones.*.envio_id' => ['required', 'integer', 'distinct'],
            'decisiones.*.aprueba' => ['required', 'boolean'],
        ], [
            'decisiones.required' => 'Marca al menos un precio como APROBADO o NO ACEPTADO.',
            'decisiones.min' => 'Marca al menos un precio como APROBADO o NO ACEPTADO.',
        ]);

        $c = RevisionPrecios::decidir($a['empresa_id'], $a['quien'], $a['nombre'], $a['empleado_id'], $a['user_id'], $data['decisiones']);
        $partes = array_filter([
            $c['aprobados'] ? "{$c['aprobados']} aprobado(s)" : null,
            $c['no_aceptados'] ? "{$c['no_aceptados']} no aceptado(s)" : null,
            $c['pasan_al_gerente'] ? "{$c['pasan_al_gerente']} aprobado(s) por ti, ahora los decide el gerente" : null,
        ]);

        return response()->json(['message' => 'Decisiones guardadas: '.implode(', ', $partes).'.', 'data' => $c]);
    }

    /** Cuadro comparativo de una lista. */
    public function comparativo(Request $request, Cotizacion $cotizacion)
    {
        $a = $this->acceso($request);
        abort_unless($cotizacion->empresa_id === $a['empresa_id'] && $cotizacion->estado !== Cotizacion::BORRADOR, 404);

        return response()->json(['data' => RevisionPrecios::comparativo($cotizacion)]);
    }

    /** Historial de precios modificados (filtros: proveedor_id, cotizacion_id, estado, buscar). */
    public function historial(Request $request)
    {
        $a = $this->acceso($request);
        $filtros = $request->validate([
            'proveedor_id' => ['nullable', 'integer'],
            'cotizacion_id' => ['nullable', 'integer'],
            'estado' => ['nullable', 'in:'.implode(',', array_keys(CotizacionPrecioEnvio::ESTADOS))],
            'buscar' => ['nullable', 'string', 'max:100'],
            'por_pagina' => ['nullable', 'integer', 'min:5', 'max:100'],
        ]);
        $pagina = RevisionPrecios::historial($a['empresa_id'], $filtros)->paginate((int) ($filtros['por_pagina'] ?? 20));

        // El envío anterior de cada uno (para mostrar «antes → ahora»).
        $anteriores = CotizacionPrecioEnvio::query()
            ->where(function ($q) use ($pagina) {
                foreach ($pagina->getCollection() as $e) {
                    $q->orWhere(fn ($w) => $w->where('cotizacion_precio_id', $e->cotizacion_precio_id)->where('envio', $e->envio - 1));
                }
            })
            ->when($pagina->isEmpty(), fn ($q) => $q->whereRaw('false'))
            ->get()->keyBy(fn ($e) => $e->cotizacion_precio_id.'-'.$e->envio);
        $pagina->getCollection()->transform(fn (CotizacionPrecioEnvio $e) => RevisionPrecios::filaHistorial(
            $e, $anteriores->get($e->cotizacion_precio_id.'-'.($e->envio - 1))
        ));

        return response()->json($pagina);
    }

    /**
     * Quién pide y qué puede hacer:
     * - gerente (staff con precios.aprobar): decide como «gerente»;
     * - empleado administrador corporativo: decide como «administrador»;
     * - empleado de Logística: solo mira (quien = null).
     *
     * @return array{empresa_id:int, quien:?string, nombre:string, empleado_id:?int, user_id:?int}
     */
    private function acceso(Request $request): array
    {
        $actor = $request->user();
        if ($actor instanceof User) {
            abort_if($actor->empresa_id === null, 403);

            return ['empresa_id' => $actor->empresa_id, 'quien' => CotizacionPrecioEnvio::MODO_GERENTE,
                'nombre' => mb_strtoupper($actor->name), 'empleado_id' => null, 'user_id' => $actor->id];
        }
        abort_unless($actor instanceof CuentaEmpleado, 403);
        $admin = AprobacionPrecios::administradoresCorporativos($actor->empresa_id)
            ->where('cuenta_empleado_id', $actor->id)->orderBy('id')->first();
        if ($admin instanceof Empleado) {
            return ['empresa_id' => $actor->empresa_id, 'quien' => CotizacionPrecioEnvio::MODO_ADMINISTRADOR,
                'nombre' => $admin->nombre_completo, 'empleado_id' => $admin->id, 'user_id' => null];
        }
        abort_unless($actor->usaModulo('logistica'), 403, 'No tienes acceso a los precios de proveedores.');

        return ['empresa_id' => $actor->empresa_id, 'quien' => null, 'nombre' => '', 'empleado_id' => null, 'user_id' => null];
    }
}
