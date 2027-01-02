<?php

namespace App\Http\Controllers;

use App\Models\Comprobante;
use App\Models\CuentaEmpleado;
use App\Models\Requerimiento;
use App\Services\AprobacionOrdenes;
use App\Services\AprobacionPrecios;
use App\Services\OrdenPdf;
use App\Services\RevisionComprobantes;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * «Comprobantes recibidos» (Bloque E3, fase 3): los comprobantes que los
 * proveedores ya ENVIARON (o enviaron y luego anularon). Los borradores
 * no se ven: el proveedor todavía no los manda.
 *
 * Quién lo ve (empleados; el gerente no):
 * - Logística y Contabilidad: todos los de la empresa.
 * - Administración: el administrador corporativo, todos; el administrador
 *   de obra, solo los de las órdenes de sus proyectos.
 *
 * El administrador corporativo los aprueba o rechaza (RevisionComprobantes).
 * Los archivos (PDF/XML) no se guardan en el sistema,
 * llegan por correo a los «Correos de recepción».
 */
class ComprobantesRecibidosController extends Controller
{
    public function index(Request $request)
    {
        $f = $request->validate([
            'estado' => ['nullable', Rule::in([Comprobante::ENVIADO, Comprobante::ANULADO])],
            'buscar' => ['nullable', 'string', 'max:100'],
            'revision' => ['nullable', Rule::in(['pendiente'])],
            'ambito' => ['nullable', Rule::in(['proyecto', 'corporativo'])],
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d'],
            'por_pagina' => ['nullable', 'integer', 'min:5', 'max:100'],
        ]);
        $yo = $this->alcance($request);
        $base = $this->visibles($yo)
            ->when(($f['ambito'] ?? null) === 'proyecto', fn ($q) => $q->whereHas('orden', fn ($o) => $o->whereNotNull('proyecto_id')))
            ->when(($f['ambito'] ?? null) === 'corporativo', fn ($q) => $q->whereHas('orden', fn ($o) => $o->whereNull('proyecto_id')))
            // Días de Lima (no UTC): de 00:00 del «desde» a 00:00 del día siguiente al «hasta».
            ->when($f['desde'] ?? null, fn ($q, $d) => $q->where('enviado_en', '>=', Carbon::parse($d, Requerimiento::ZONA)->startOfDay()->utc()))
            ->when($f['hasta'] ?? null, fn ($q, $d) => $q->where('enviado_en', '<', Carbon::parse($d, Requerimiento::ZONA)->addDay()->startOfDay()->utc()))
            ->when(trim((string) ($f['buscar'] ?? '')), fn ($q, $t) => $this->buscar($q, $t));
        $conteo = (clone $base)->selectRaw('estado, count(*) as n')->groupBy('estado')->pluck('n', 'estado');
        $revisa = RevisionComprobantes::puede($request->user());
        // Lo que espera la revisión del administrador corporativo.
        $pendientes = fn (Builder $q) => $q->where('comprobantes.estado', Comprobante::ENVIADO)->whereNull('revision');
        $conteo['por_revisar'] = $pendientes(clone $base)->count();
        $totales = (clone $base)->where('comprobantes.estado', Comprobante::ENVIADO)
            ->join('monedas', 'monedas.id', '=', 'comprobantes.moneda_id')
            ->selectRaw('monedas.simbolo, sum(comprobantes.monto) as monto, count(*) as n')
            ->groupBy('monedas.simbolo')->orderBy('monedas.simbolo')->get()
            ->map(fn ($t) => ['moneda' => $t->simbolo, 'monto' => (float) $t->monto, 'cantidad' => (int) $t->n])->values();

        $pagina = $base
            ->when($f['estado'] ?? null, fn ($q, $e) => $q->where('estado', $e))
            ->when($f['revision'] ?? null, fn ($q) => $pendientes($q))
            ->with(['orden' => fn ($q) => $q->with(['tipoOrden:id,nombre,abreviatura', 'requerimiento:id,correlativo,codigo_area,anio', 'valorizacion:id,numero', 'valorizacionAlimentacion:id,numero', 'valorizacionHospedaje:id,numero', 'proyecto:id,codigo,nombre', 'items']),
                'moneda:id,codigo,simbolo', 'proveedor:id,codigo,ruc,razon_social', 'programacion', 'pagos'])
            ->orderByDesc('enviado_en')->orderByDesc('id')
            ->paginate((int) ($f['por_pagina'] ?? 20));

        return response()->json([
            'data' => collect($pagina->items())->map(fn (Comprobante $c) => self::fila($c) + ['puede_revisar' => $revisa && self::seRevisa($c)])->values(),
            'revisa' => $revisa,
            'edita_glosa' => $request->user()->usaModulo('logistica'),
            'total' => $pagina->total(),
            'pagina' => $pagina->currentPage(),
            'por_pagina' => $pagina->perPage(),
            'conteo' => $conteo,
            'totales' => $totales,
            've' => $yo['todo'] ? 'todo' : 'sus_proyectos',
        ]);
    }

    public function show(Request $request, Comprobante $comprobante)
    {
        $this->verificar($comprobante, $this->alcance($request));

        return response()->json(['data' => self::fila($comprobante)]);
    }

    /** El administrador corporativo lo aprueba o lo rechaza con su motivo. */
    public function revisar(Request $request, Comprobante $comprobante)
    {
        $this->verificar($comprobante, $this->alcance($request));
        $d = $request->validate(['revision' => ['required', Rule::in([Comprobante::APROBADA, Comprobante::RECHAZADA])], 'motivo' => ['nullable', 'string', 'max:300']], ['revision.*' => 'Elige si lo apruebas o lo rechazas.', 'motivo.*' => 'El motivo va hasta 300 letras.']);
        $motivo = mb_strtoupper(trim(preg_replace('/\s+/u', ' ', (string) ($d['motivo'] ?? ''))));
        if ($d['revision'] === Comprobante::RECHAZADA && $motivo === '') {
            throw ValidationException::withMessages(['motivo' => ['Escribe por qué lo rechazas.']]);
        }
        $c = RevisionComprobantes::revisar($request->user(), $comprobante, $d['revision'], $motivo);

        return response()->json(['message' => "Comprobante {$c->serie_numero} ".($c->revision === Comprobante::APROBADA ? 'aprobado.' : 'rechazado.'), 'data' => self::fila($c) + ['puede_revisar' => true]]);
    }

    private static function seRevisa(Comprobante $c): bool
    {
        return $c->estado === Comprobante::ENVIADO && $c->programacion === null;
    }

    /** La orden del comprobante en PDF. */
    public function ordenPdf(Request $request, Comprobante $comprobante, OrdenPdf $pdf)
    {
        $this->verificar($comprobante, $this->alcance($request));

        return $pdf->generar($comprobante->orden);
    }

    // ------------------------------------------------------------------

    public static function fila(Comprobante $c): array
    {
        $c->loadMissing(['proveedor:id,codigo,ruc,razon_social', 'orden.proyecto:id,codigo,nombre']);

        return ComprobantesProveedorController::fila($c) + [
            'proveedor' => $c->proveedor?->razon_social,
            'proveedor_ruc' => $c->proveedor?->ruc,
            'proveedor_codigo' => $c->proveedor?->codigo,
            'ambito' => $c->orden?->proyecto_id ? 'proyecto' : 'corporativo',
            'proyecto' => $c->orden?->proyecto?->codigo,
            'proyecto_nombre' => $c->orden?->proyecto?->nombre,
            'glosa' => $c->textoGlosa(),
            'glosa_completa' => $c->textoGlosa(null),
            'glosa_orden' => $c->orden?->glosa(null),
            'correo_destinos' => array_values($c->correo_destinos ?? []),
            'correo_enviado_en' => $c->correo_enviado_en?->toIso8601String(),
            'revision' => $c->revision ? ['es' => $c->revision, 'motivo' => $c->revision_motivo, 'por' => $c->revisado_nombre, 'cuando' => $c->revisado_en->toIso8601String()] : null,
            'pago_programado' => $c->programacion?->fechaDePago(),
        ];
    }

    /**
     * Qué ve quien pide: todo (Logística, Contabilidad, administrador
     * corporativo) o solo los proyectos donde es administrador de obra.
     *
     * @return array{empresa_id:int, todo:bool, proyectos:array<int,int>}
     */
    private function alcance(Request $request): array
    {
        $cuenta = $request->user();
        abort_unless($cuenta instanceof CuentaEmpleado, 403);
        $empresa = $cuenta->empresa_id;
        $todo = $cuenta->usaModulo('logistica') || $cuenta->usaModulo('contabilidad')
            || AprobacionPrecios::administradoresCorporativos($empresa)->where('cuenta_empleado_id', $cuenta->id)->exists();
        $proyectos = $todo ? [] : AprobacionOrdenes::administradoresDeObra($empresa)
            ->where('cuenta_empleado_id', $cuenta->id)->pluck('proyecto_id')->unique()->values()->all();
        abort_if(! $todo && ! $proyectos, 403, 'No eres administrador de obra ni corporativo: no ves comprobantes.');

        return ['empresa_id' => $empresa, 'todo' => $todo, 'proyectos' => $proyectos];
    }

    private function visibles(array $yo): Builder
    {
        return Comprobante::where('comprobantes.empresa_id', $yo['empresa_id'])
            ->whereIn('comprobantes.estado', [Comprobante::ENVIADO, Comprobante::ANULADO])
            ->when(! $yo['todo'], fn ($q) => $q->whereHas('orden', fn ($o) => $o->whereIn('proyecto_id', $yo['proyectos'])));
    }

    private function verificar(Comprobante $c, array $yo): void
    {
        abort_unless($this->visibles($yo)->whereKey($c->id)->exists(), 404);
    }

    /**
     * Busca por comprobante («E001-56» = «E001-0056»), n.º de orden
     * («1», «00001-2026»), n.º de registro, proveedor (razón social o RUC)
     * o código de proyecto.
     */
    private function buscar(Builder $q, string $texto): Builder
    {
        $txt = mb_strtoupper(preg_replace('/\s+/u', ' ', trim($texto)));
        $sin = str_replace(' ', '', $txt);
        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $txt).'%';

        return $q->where(function ($w) use ($sin, $like) {
            if (preg_match('/^([A-Z0-9]*[A-Z][A-Z0-9]*)-0*(\d+)$/', $sin, $m)) {
                $w->orWhere(fn ($x) => $x->where('serie', $m[1])->whereRaw("LTRIM(numero, '0') = ?", [$m[2]]));
            }
            if (preg_match('/^0*(\d{1,5})(?:-(\d{4}))?$/', $sin, $m)) {
                $n = (int) $m[1];
                $anio = isset($m[2]) ? (int) $m[2] : null;
                $w->orWhereHas('orden', fn ($o) => $o->where('correlativo', $n)->when($anio, fn ($y) => $y->where('anio', $anio)))
                    ->orWhere(fn ($x) => $x->where('correlativo', $n)->when($anio, fn ($y) => $y->where('anio', $anio)));
            }
            $w->orWhereRaw("serie || '-' || numero LIKE ?", ['%'.str_replace(['%', '_'], ['\%', '\_'], $sin).'%'])
                ->orWhereHas('proveedor', fn ($p) => $p->where('razon_social', 'like', $like)->orWhere('ruc', 'like', $like))
                ->orWhereHas('orden.proyecto', fn ($p) => $p->where('codigo', 'like', $like));
        });
    }
}
