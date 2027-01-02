<?php

namespace App\Http\Controllers;

use App\Models\Cotizacion;
use App\Models\CotizacionItem;
use App\Models\CotizacionPrecio;
use App\Models\CotizacionPrecioEnvio;
use App\Models\CotizacionProveedor;
use App\Models\CuentaEmpleado;
use App\Models\Empleado;
use App\Models\Moneda;
use App\Models\Proveedor;
use App\Models\Requerimiento;
use App\Models\RequerimientoItem;
use App\Models\RequerimientoItemAsignacion;
use App\Models\RubroProveedor;
use App\Models\UnidadMedida;
use App\Services\BuscadorMateriales;
use App\Services\ReglasCotizacion;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * «Crear materiales para cotización a proveedor» (Logística), en 5 pasos:
 * 1) moneda (solo para esta lista), 2) materiales, 3) guardar (queda en
 * borrador y se puede cambiar), 4) elegir proveedores aprobados (por RUC o
 * de la lista con código), 5) enviar: aparece en el portal del proveedor.
 * Ya enviada, los materiales quedan fijos, pero se pueden enviar a más
 * proveedores. Se puede anular (con motivo); un borrador se puede borrar.
 */
class CotizacionController extends Controller
{
    /** Lo que necesita la pantalla: monedas, unidades y proveedores aprobados. */
    public function opciones(Request $request)
    {
        $empresaId = $this->cuenta($request)->empresa_id;

        return response()->json([
            'monedas' => Moneda::where('empresa_id', $empresaId)->where('activo', true)->orderBy('codigo')->get(['id', 'codigo', 'nombre', 'simbolo']),
            'unidades' => UnidadMedida::where('empresa_id', $empresaId)->where('activo', true)->orderBy('nombre')->get(['id', 'nombre', 'abreviatura']),
            'proveedores' => Proveedor::where('empresa_id', $empresaId)->where('estado', Proveedor::ESTADO_APROBADO)
                ->with('rubros')->orderBy('codigo')->get(['id', 'codigo', 'ruc', 'razon_social'])
                ->map(fn (Proveedor $p) => ['id' => $p->id, 'codigo' => $p->codigo_texto, 'ruc' => $p->ruc, 'razon_social' => $p->razon_social, 'rubros' => $p->rubros->map->only(['id', 'nombre'])->values()]),
            'rubros' => RubroProveedor::activos($empresaId),
            'estados' => collect(Cotizacion::ESTADOS)->map(fn ($t, $v) => ['valor' => $v, 'texto' => $t])->values(),
            'maximo_items' => ReglasCotizacion::MAXIMO_ITEMS,
            'igv' => Cotizacion::IGV,
        ]);
    }

    public function materiales(Request $request)
    {
        return response()->json(['data' => BuscadorMateriales::buscar($this->cuenta($request)->empresa_id, (string) $request->query('buscar', ''))]);
    }

    /**
     * Lo de los requerimientos aprobados que ningún proveedor atendió todavía,
     * para ponerlo en la lista sin digitarlo: lo que no tiene proveedor y lo
     * enviado u observado. Avisa si ya está en otra lista (el mismo material
     * o, si se escribió a mano, la misma descripción).
     */
    public function pendientes(Request $request)
    {
        $empresaId = $this->cuenta($request)->empresa_id;
        $items = RequerimientoItem::whereHas('requerimiento', fn ($q) => $q->where('empresa_id', $empresaId)
            ->whereIn('estado', [Requerimiento::APROBADO, Requerimiento::ENVIADO, Requerimiento::OBSERVADO, Requerimiento::PARCIAL]))
            ->whereDoesntHave('asignaciones', fn ($q) => $q->where('estado', RequerimientoItemAsignacion::ATENDIDO))
            ->with(['requerimiento.proyecto:id,codigo,nombre', 'requerimiento.tipoRequerimiento:id,nombre', 'unidadMedida:id,nombre', 'material:id,codigo',
                'asignaciones' => fn ($q) => $q->where('estado', '<>', RequerimientoItemAsignacion::RETIRADO)->with('envio.proveedor:id,razon_social')])
            ->orderByDesc('requerimiento_id')->orderBy('item')->limit(1000)->get();

        $clave = fn ($i) => $i->material_id ? "m{$i->material_id}" : "d{$i->descripcion}";
        $listas = CotizacionItem::whereHas('cotizacion', fn ($q) => $q->where('empresa_id', $empresaId)->where('estado', '<>', Cotizacion::ANULADA))
            ->where(fn ($q) => $q->whereIn('material_id', $items->pluck('material_id')->filter()->unique())
                ->orWhere(fn ($w) => $w->whereNull('material_id')->whereIn('descripcion', $items->whereNull('material_id')->pluck('descripcion')->unique())))
            ->with('cotizacion')->orderBy('cotizacion_id')->get()->keyBy($clave); // la última

        return response()->json(['data' => $items->map(function (RequerimientoItem $i) use ($clave, $listas) {
            $r = $i->requerimiento;
            $a = $i->asignaciones->first();

            return ['id' => $i->id, 'requerimiento' => $r->numero, 'tipo' => $r->tipoRequerimiento?->nombre, 'obra' => $r->proyecto?->codigo, 'obra_nombre' => $r->proyecto?->nombre ?? 'Oficina central',
                'material_id' => $i->material_id, 'codigo' => $i->material?->codigo, 'descripcion' => $i->descripcion, 'unidad_medida_id' => $i->unidad_medida_id, 'unidad' => $i->unidadMedida?->nombre,
                'cantidad' => (float) $i->cantidad, 'observaciones' => $i->observaciones,
                'proveedor' => $a?->envio?->proveedor?->razon_social, 'observado' => $a?->estado === RequerimientoItemAsignacion::OBSERVADO,
                'lista' => $listas->get($clave($i))?->cotizacion->numero];
        })->values()]);
    }

    /** Lista de cotizaciones de la empresa. Filtros: estado, buscar (número, material o proveedor). */
    public function index(Request $request)
    {
        $empresaId = $this->cuenta($request)->empresa_id;
        $filtros = $request->validate([
            'estado' => ['nullable', 'in:borrador,enviada,anulada'],
            'buscar' => ['nullable', 'string', 'max:100'],
            'por_pagina' => ['nullable', 'integer', 'min:5', 'max:100'],
        ]);

        $base = Cotizacion::where('empresa_id', $empresaId);
        if ($texto = trim($filtros['buscar'] ?? '')) {
            if (preg_match('/^(\d{1,6})(?:-(\d{4}))?$/', $texto, $m)) {
                // Número corto («2», «0002») o con año («0002-2026»): solo el número de la lista.
                $base->where('correlativo', (int) $m[1])->when(isset($m[2]), fn ($x) => $x->where('anio', (int) $m[2]));
            } else {
                $base->where(function ($q) use ($texto) {
                    $like = '%'.addcslashes(mb_strtoupper($texto), '%_\\').'%';
                    $q->orWhereHas('items', fn ($w) => $w->where('descripcion', 'like', $like))
                        ->orWhereHas('proveedores', fn ($w) => $w->where('razon_social', 'like', $like)->orWhere('ruc', 'like', $like));
                });
            }
        }
        $conteo = (clone $base)->selectRaw('estado, count(*) as n')->groupBy('estado')->pluck('n', 'estado');

        $pagina = $base->when($filtros['estado'] ?? null, fn ($q, $e) => $q->where('estado', $e))
            ->with(['moneda:id,codigo,simbolo', 'creador:id,nombre_completo'])
            ->withCount(['items', 'cotizacionProveedores as proveedores_count'])
            ->orderByDesc('id')
            ->paginate((int) ($filtros['por_pagina'] ?? 20));

        // Avance de precios de cada cotización de la página.
        $avance = $this->avancePorCotizacion($pagina->getCollection()->pluck('id')->all());
        $pagina->getCollection()->transform(fn (Cotizacion $c) => $c->setAttribute('avance', $avance[$c->id] ?? $this->avanceVacio()));

        return response()->json($pagina->toArray() + ['conteo' => $conteo]);
    }

    public function show(Request $request, Cotizacion $cotizacion)
    {
        $this->verificarEmpresa($request, $cotizacion);

        return response()->json(['data' => $this->detalle($cotizacion)]);
    }

    /** Paso 3: guardar una lista nueva (queda en borrador). */
    public function store(Request $request)
    {
        $cuenta = $this->cuenta($request);
        $empresaId = $cuenta->empresa_id;
        [$monedaId, $items] = $this->validarLista($request, $empresaId);
        $logistico = $this->empleadoLogistica($cuenta);

        try {
            $cotizacion = DB::transaction(function () use ($empresaId, $monedaId, $items, $logistico) {
                $hoy = now('America/Lima');
                $c = new Cotizacion;
                $c->forceFill([
                    'empresa_id' => $empresaId,
                    'anio' => (int) $hoy->year,
                    'correlativo' => Cotizacion::siguienteCorrelativo($empresaId, (int) $hoy->year),
                    'fecha' => $hoy->toDateString(),
                    'moneda_id' => $monedaId,
                    'estado' => Cotizacion::BORRADOR,
                    'empleado_id' => $logistico->id,
                ])->save();
                foreach ($items as $i => $item) {
                    $c->items()->create(['item' => $i + 1] + $item);
                }

                return $c;
            });
        } catch (QueryException $e) {
            if (str_contains($e->getMessage(), 'cotizaciones_empresa_id_anio_correlativo_unique')) {
                throw ValidationException::withMessages(['moneda_id' => ['Otra lista se guardó al mismo tiempo. Vuelve a intentarlo.']]);
            }
            throw $e;
        }

        return response()->json(['message' => "Lista {$cotizacion->numero} guardada.", 'data' => $this->detalle($cotizacion)], 201);
    }

    /** Cambiar moneda y materiales: solo mientras está en borrador (antes de enviar). */
    public function update(Request $request, Cotizacion $cotizacion)
    {
        $this->verificarEmpresa($request, $cotizacion);
        [$monedaId, $items] = $this->validarLista($request, $cotizacion->empresa_id, $cotizacion);

        DB::transaction(function () use ($cotizacion, $monedaId, $items) {
            $bloqueada = Cotizacion::whereKey($cotizacion->id)->lockForUpdate()->first();
            abort_unless($bloqueada->esBorrador(), 409, 'Esta lista ya fue enviada: sus materiales ya no se pueden cambiar.');
            $bloqueada->moneda_id = $monedaId;
            $bloqueada->save();
            $bloqueada->items()->delete();
            foreach ($items as $i => $item) {
                $bloqueada->items()->create(['item' => $i + 1] + $item);
            }
            $bloqueada->touch();
        });

        return response()->json(['message' => 'Cambios guardados.', 'data' => $this->detalle($cotizacion->fresh())]);
    }

    /** Borrar una lista que nunca se envió. */
    public function destroy(Request $request, Cotizacion $cotizacion)
    {
        $this->verificarEmpresa($request, $cotizacion);
        $borradas = Cotizacion::whereKey($cotizacion->id)->where('estado', Cotizacion::BORRADOR)->delete();
        abort_if($borradas === 0, 409, 'Solo se puede borrar una lista que aún no se envió. Si ya se envió, anúlala.');

        return response()->json(['message' => "Lista {$cotizacion->numero} borrada."]);
    }

    /**
     * Pasos 4 y 5: enviar a los proveedores elegidos. La primera vez la
     * lista pasa a «enviada»; después se puede enviar a más proveedores.
     */
    public function enviar(Request $request, Cotizacion $cotizacion)
    {
        $this->verificarEmpresa($request, $cotizacion);
        $data = $request->validate([
            'proveedor_ids' => ['required', 'array', 'min:1', 'max:'.ReglasCotizacion::MAXIMO_PROVEEDORES],
            'proveedor_ids.*' => ['required', 'integer', 'distinct'],
        ], [
            'proveedor_ids.required' => 'Elige al menos un proveedor.',
            'proveedor_ids.min' => 'Elige al menos un proveedor.',
            'proveedor_ids.max' => 'Puedes enviar a '.ReglasCotizacion::MAXIMO_PROVEEDORES.' proveedores como máximo a la vez.',
            'proveedor_ids.*.distinct' => 'Elegiste el mismo proveedor dos veces.',
        ]);

        $ids = array_map('intval', $data['proveedor_ids']);
        $proveedores = Proveedor::where('empresa_id', $cotizacion->empresa_id)->whereIn('id', $ids)->get()->keyBy('id');
        $malos = collect($ids)->reject(fn ($id) => $proveedores->get($id)?->estaAprobado());
        if ($malos->isNotEmpty()) {
            $nombres = $malos->map(fn ($id) => $proveedores->get($id)?->razon_social)->filter()->implode(', ');
            throw ValidationException::withMessages(['proveedor_ids' => [$nombres
                ? "Solo se envía a proveedores aprobados: {$nombres} no lo está."
                : 'Ese proveedor no existe en tu empresa.']]);
        }

        $nuevos = DB::transaction(function () use ($cotizacion, $ids) {
            $c = Cotizacion::whereKey($cotizacion->id)->lockForUpdate()->first();
            abort_if($c->estado === Cotizacion::ANULADA, 409, 'Esta lista está anulada: ya no se puede enviar.');
            $ya = $c->cotizacionProveedores()->pluck('proveedor_id')->all();
            $nuevos = array_values(array_diff($ids, $ya));
            if (! $nuevos) {
                throw ValidationException::withMessages(['proveedor_ids' => ['Esa lista ya se envió a los proveedores que elegiste.']]);
            }
            $ahora = now();
            foreach ($nuevos as $id) {
                $cp = new CotizacionProveedor;
                $cp->forceFill(['cotizacion_id' => $c->id, 'proveedor_id' => $id, 'enviado_en' => $ahora])->save();
            }
            if ($c->esBorrador()) {
                $c->estado = Cotizacion::ENVIADA;
                $c->enviada_en = $ahora;
                $c->save();
            } else {
                $c->touch();
            }

            return count($nuevos);
        });

        return response()->json([
            'message' => $nuevos === 1 ? 'Enviada a 1 proveedor.' : "Enviada a {$nuevos} proveedores.",
            'data' => $this->detalle($cotizacion->fresh()),
        ]);
    }

    /** Anular una lista enviada: los proveedores ya no podrán cotizarla. */
    public function anular(Request $request, Cotizacion $cotizacion)
    {
        $this->verificarEmpresa($request, $cotizacion);
        $data = $request->validate(['motivo' => ['required', 'string', 'max:300']], [
            'motivo.required' => 'Escribe por qué la anulas.',
            'motivo.max' => 'El motivo puede tener como máximo 300 letras.',
        ]);
        $motivo = ReglasCotizacion::texto($data['motivo']);
        if ($motivo === null) {
            throw ValidationException::withMessages(['motivo' => ['Escribe por qué la anulas.']]);
        }

        $hechas = Cotizacion::whereKey($cotizacion->id)->where('estado', Cotizacion::ENVIADA)->update([
            'estado' => Cotizacion::ANULADA,
            'motivo_anulacion' => $motivo,
            'anulada_en' => now(),
            'updated_at' => now(),
        ]);
        abort_if($hechas === 0, 409, 'Solo se anula una lista enviada. Un borrador se puede borrar.');

        return response()->json(['message' => "Lista {$cotizacion->numero} anulada.", 'data' => $this->detalle($cotizacion->fresh())]);
    }

    // ---------- Ayudas ----------

    /** [moneda_id, ítems limpios]. */
    private function validarLista(Request $request, int $empresaId, ?Cotizacion $actual = null): array
    {
        $data = $request->validate(
            ['moneda_id' => ['required', 'integer']] + ReglasCotizacion::reglasItems(),
            ['moneda_id.required' => 'Elige la moneda.'] + ReglasCotizacion::mensajesItems(),
        );
        $moneda = Moneda::where('empresa_id', $empresaId)->find($data['moneda_id']);
        // Una moneda que se desactivó después puede quedarse en la lista que ya la tenía.
        if (! $moneda || (! $moneda->activo && $actual?->moneda_id !== $moneda->id)) {
            throw ValidationException::withMessages(['moneda_id' => ['Esa moneda no existe o está inactiva.']]);
        }

        return [$moneda->id, ReglasCotizacion::validarItems($empresaId, $data['items'])];
    }

    /** Cabecera + ítems + proveedores con su avance. */
    private function detalle(Cotizacion $c): array
    {
        $c->load([
            'moneda:id,codigo,nombre,simbolo',
            'creador:id,nombre_completo',
            'items.unidadMedida:id,nombre,abreviatura',
            'cotizacionProveedores.proveedor:id,codigo,ruc,razon_social,estado',
        ]);
        $avance = $this->avancePorProveedor($c->cotizacionProveedores->pluck('id')->all());

        return [
            'id' => $c->id,
            'numero' => $c->numero,
            'fecha' => $c->fecha?->toDateString(),
            'estado' => $c->estado,
            'estado_texto' => Cotizacion::ESTADOS[$c->estado] ?? $c->estado,
            'moneda_id' => $c->moneda_id,
            'moneda' => $c->moneda,
            'creador' => $c->creador?->nombre_completo,
            'enviada_en' => $c->enviada_en,
            'motivo_anulacion' => $c->motivo_anulacion,
            'anulada_en' => $c->anulada_en,
            'items' => $c->items->map(fn ($i) => [
                'id' => $i->id,
                'item' => $i->item,
                'material_id' => $i->material_id,
                'descripcion' => $i->descripcion,
                'unidad_medida_id' => $i->unidad_medida_id,
                'unidad' => $i->unidadMedida?->nombre,
                'cantidad' => $i->cantidad,
                'comentario' => $i->comentario,
            ])->values(),
            'proveedores' => $c->cotizacionProveedores->map(fn (CotizacionProveedor $cp) => [
                'id' => $cp->id,
                'proveedor_id' => $cp->proveedor_id,
                'codigo' => $cp->proveedor?->codigo_texto,
                'ruc' => $cp->proveedor?->ruc,
                'razon_social' => $cp->proveedor?->razon_social,
                'estado_proveedor' => $cp->proveedor?->estado,
                'enviado_en' => $cp->enviado_en,
                'avance' => $avance[$cp->id] ?? $this->avanceVacio(),
            ])->values(),
        ];
    }

    private function avanceVacio(): array
    {
        return ['cotizados' => 0, 'por_aprobar' => 0, 'aprobados' => 0, 'no_aceptados' => 0];
    }

    /** Por proveedor de la lista: cuántos ítems cotizó y cómo está el último envío de cada uno. */
    private function avancePorProveedor(array $cotizacionProveedorIds): array
    {
        if (! $cotizacionProveedorIds) {
            return [];
        }
        $resultado = [];
        CotizacionPrecio::whereIn('cotizacion_proveedor_id', $cotizacionProveedorIds)->with('ultimoEnvio')
            ->get(['id', 'cotizacion_proveedor_id'])
            ->each(function (CotizacionPrecio $p) use (&$resultado) {
                $estado = $p->ultimoEnvio?->estado;
                if ($estado === null) {
                    return;
                }
                $r = &$resultado[$p->cotizacion_proveedor_id];
                $r ??= $this->avanceVacio();
                $r['cotizados']++;
                $r[match ($estado) {
                    CotizacionPrecioEnvio::APROBADO => 'aprobados',
                    CotizacionPrecioEnvio::NO_ACEPTADO => 'no_aceptados',
                    default => 'por_aprobar',
                }]++;
            });

        return $resultado;
    }

    /** Lo mismo, sumado por cotización (para la lista). */
    private function avancePorCotizacion(array $cotizacionIds): array
    {
        if (! $cotizacionIds) {
            return [];
        }
        $cps = CotizacionProveedor::whereIn('cotizacion_id', $cotizacionIds)->get(['id', 'cotizacion_id']);
        $porCp = $this->avancePorProveedor($cps->pluck('id')->all());
        $resultado = [];
        foreach ($cps as $cp) {
            $r = &$resultado[$cp->cotizacion_id];
            $r ??= $this->avanceVacio();
            foreach ($porCp[$cp->id] ?? [] as $k => $v) {
                $r[$k] += $v;
            }
        }

        return $resultado;
    }

    /** El empleado de Logística que actúa (si trabaja en varios lugares, el primero con Logística). */
    private function empleadoLogistica(CuentaEmpleado $cuenta): Empleado
    {
        return $cuenta->empleadosActivos()->whereHas('area', fn ($q) => $q->whereJsonContains('modulos', 'logistica'))
            ->orderBy('id')->firstOrFail();
    }

    private function verificarEmpresa(Request $request, Cotizacion $cotizacion): void
    {
        abort_unless($cotizacion->empresa_id === $this->cuenta($request)->empresa_id, 404);
    }

    private function cuenta(Request $request): CuentaEmpleado
    {
        $cuenta = $request->user();
        abort_unless($cuenta instanceof CuentaEmpleado, 403);

        return $cuenta;
    }
}
