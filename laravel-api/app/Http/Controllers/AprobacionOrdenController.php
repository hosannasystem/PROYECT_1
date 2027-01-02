<?php

namespace App\Http\Controllers;

use App\Models\CuentaEmpleado;
use App\Models\Empleado;
use App\Models\Orden;
use App\Models\User;
use App\Services\AprobacionOrdenes;
use App\Services\AprobacionPrecios;
use App\Services\ControlCorporativo;
use App\Services\FueraPresupuesto;
use App\Services\OrdenFormato;
use App\Services\OrdenPdf;
use App\Services\RequerimientoPdf;
use App\Services\ValorizacionAlimentacionDocumento;
use App\Services\ValorizacionHospedajeDocumento;
use App\Services\ValorizacionProveedorDocumento;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Aprobación de órdenes (Bloque E2), según las hojas «PARTE DE GERENCIA» y
 * «PARTE DE MÓDULO DE ADMINISTRADOR»: lista de órdenes con su requerimiento
 * (descargar), tipo y número de orden, fecha de elaboración, ver la orden,
 * APROBAR (OK) y fecha de aprobación.
 *
 * - /staff: el gerente (permiso ordenes.aprobar). Ve todas las órdenes que
 *   ya se mandaron a aprobar; decide cuando le toca (modo gerente, o ambos
 *   después del administrador).
 * - /empleado: el administrador. Ve las órdenes de los proyectos donde es
 *   administrador de obra y, si es administrador corporativo, las
 *   corporativas; decide cuando le toca (modo administrador o ambos).
 *   En «Ver órdenes» (vista consulta) mira también las que aprueba el gerente:
 *   el de obra, las de sus proyectos; el corporativo, las de toda la empresa.
 */
class AprobacionOrdenController extends Controller
{
    public function resumen(Request $request)
    {
        $yo = $this->quien($request);

        return response()->json(['pendientes' => $this->pendientes($this->visibles($yo), $yo)->count()]);
    }

    public function index(Request $request)
    {
        $request->validate([
            'vista' => ['nullable', Rule::in(['pendientes', 'todas', 'consulta'])],
            'estado' => ['nullable', Rule::in(array_keys(Orden::ESTADOS))],
            'ambito' => ['nullable', Rule::in(['proyecto', 'corporativo'])],
            'buscar' => ['nullable', 'string', 'max:100'],
            'por_pagina' => ['nullable', 'integer', 'min:5', 'max:100'],
        ]);
        $yo = $this->quien($request);
        $filtrar = fn (Builder $q) => $q->when($request->query('ambito') === 'proyecto', fn ($q) => $q->whereNotNull('proyecto_id'))
            ->when($request->query('ambito') === 'corporativo', fn ($q) => $q->whereNull('proyecto_id'))
            ->when(trim((string) $request->query('buscar')), fn ($q, $t) => $this->buscar($q, $t));
        $base = $filtrar($this->visibles($yo));
        $consulta = match ($request->query('vista')) {
            'todas' => clone $base,
            'consulta' => $filtrar($this->consultables($yo))->when($request->query('estado'), fn ($q, $e) => $q->where('estado', $e)),
            default => $this->pendientes(clone $base, $yo),
        };

        $pagina = $consulta
            ->with(['tipoOrden:id,nombre,abreviatura', 'proveedor:id,codigo,ruc,razon_social', 'moneda:id,codigo,simbolo',
                'proyecto:id,codigo,nombre', 'requerimiento:id,correlativo,codigo_area,anio,fecha', 'valorizacion:id,numero', 'valorizacionAlimentacion:id,numero', 'valorizacionHospedaje:id,numero', 'aprobaciones'])
            ->orderByDesc('enviada_aprobacion_en')->orderByDesc('id')
            ->paginate((int) ($request->query('por_pagina') ?: 20));

        return response()->json([
            'data' => collect($pagina->items())->map(fn (Orden $o) => $this->fila($o, $yo))->values(),
            'total' => $pagina->total(),
            'pagina' => $pagina->currentPage(),
            'por_pagina' => $pagina->perPage(),
            'pendientes' => $this->pendientes(clone $base, $yo)->count(),
            'quien' => $yo['quien'],
        ]);
    }

    public function show(Request $request, Orden $orden)
    {
        $yo = $this->quien($request);
        $this->verificar($orden, $yo);

        return response()->json(['data' => OrdenFormato::detalle($orden) + [
            'puede_decidir' => $this->meToca($orden, $yo),
            'quien' => $yo['quien'],
            'por_decidir' => FueraPresupuesto::detienen($orden),
            'decido_yo' => $yo['corporativo'] !== null,
            'pasa_corporativo' => $orden->estado === Orden::POR_APROBAR ? ControlCorporativo::excede($orden) : [],
        ]]);
    }

    public function aprobar(Request $request, Orden $orden)
    {
        $request->validate(['acepta_exceso' => ['nullable', 'boolean']]);

        return $this->decidir($request, $orden, true, null);
    }

    public function rechazar(Request $request, Orden $orden)
    {
        $data = $request->validate(['motivo' => ['required', 'string', 'max:300']], [
            'motivo.required' => 'Escribe por qué rechazas la orden.',
        ]);
        $motivo = mb_strtoupper(preg_replace('/\s+/u', ' ', trim($data['motivo'])));
        if ($motivo === '') {
            throw ValidationException::withMessages(['motivo' => ['Escribe por qué rechazas la orden.']]);
        }

        return $this->decidir($request, $orden, false, $motivo);
    }

    /** El requerimiento de la orden en PDF (para «Descargar requerimiento»), o la valorización de la que salió. */
    public function requerimientoPdf(Request $request, Orden $orden, RequerimientoPdf $pdf, ValorizacionProveedorDocumento $valorizacion)
    {
        $this->verificar($orden, $this->quien($request));

        if ($orden->valorizacion_alimentacion_id) {
            return ValorizacionAlimentacionDocumento::pdf($orden->valorizacionAlimentacion);
        }
        if ($orden->valorizacion_hospedaje_id) {
            return ValorizacionHospedajeDocumento::en('pdf', $orden->valorizacionHospedaje);
        }

        return $orden->valorizacion_proveedor_id ? $valorizacion->pdf($orden->valorizacion) : $pdf->generar($orden->requerimiento);
    }

    /** La orden en PDF (para «Descargar orden»). */
    public function pdf(Request $request, Orden $orden, OrdenPdf $pdf)
    {
        $this->verificar($orden, $this->quien($request));

        return $pdf->generar($orden);
    }

    // ------------------------------------------------------------------

    private function decidir(Request $request, Orden $orden, bool $aprueba, ?string $motivo)
    {
        $yo = $this->quien($request);
        $this->verificar($orden, $yo);
        DB::transaction(function () use ($request, $orden, $yo, $aprueba, $motivo) {
            $o = Orden::whereKey($orden->id)->lockForUpdate()->first();
            abort_unless($o->pendienteDe() === $yo['quien'], 409, $o->estado === Orden::POR_APROBAR
                ? 'Esta orden todavía no te toca o ya la decidiste.'
                : 'Esta orden ya no está por aprobar (está '.mb_strtolower(Orden::ESTADOS[$o->estado]).').');
            // Lo que no está en el presupuesto espera a que se decida de dónde sale. Rechazar sí se puede.
            if ($aprueba && $faltan = FueraPresupuesto::detienen($o)) {
                abort(409, 'Falta que el administrador corporativo decida de dónde sale lo que no está en el presupuesto: '.implode(', ', array_slice($faltan, 0, 5)).(count($faltan) > 5 ? ' y '.(count($faltan) - 5).' más' : '').'. Lo hace en «Fuera de presupuesto».');
            }
            // Lo que pasa el presupuesto corporativo lo decide el gerente, a sabiendas.
            $pasa = $aprueba ? ControlCorporativo::excede($o, true) : [];
            if ($yo['quien'] === Orden::MODO_ADMINISTRADOR) {
                $admin = $this->adminPara($o, $yo);
                abort_unless($admin, 403, 'No eres administrador de esta orden.');
                if ($pasa) {
                    $o->modo_aprobacion = Orden::MODO_AMBOS;
                }
                $decision = $o->decidir(Orden::MODO_ADMINISTRADOR, $aprueba, $admin->nombre_completo, mb_strtoupper($admin->area?->nombre ?? 'ADMINISTRADOR'), $motivo, $admin->id);
            } else {
                abort_if($pasa && ! $request->boolean('acepta_exceso'), 409, 'Esta orden pasa lo presupuestado. Vuelve a abrirla para ver en cuánto y decidir.');
                $decision = $o->decidir(Orden::MODO_GERENTE, $aprueba, $yo['nombre'], 'GERENTE GENERAL', $motivo, null, $yo['user_id']);
            }
            if ($pasa) {
                $decision->forceFill(['pasa_presupuesto' => $pasa])->save();
            }
        });
        $orden->refresh();
        $texto = $aprueba
            ? ($orden->estado === Orden::APROBADA ? 'Orden '.$orden->numero.' aprobada.' : 'Aprobaste la orden '.$orden->numero.'. Ahora le toca al gerente.')
            : 'Orden '.$orden->numero.' rechazada. Vuelve al logístico.';

        return response()->json(['message' => $texto, 'data' => OrdenFormato::detalle($orden) + [
            'puede_decidir' => false, 'quien' => $yo['quien'],
        ]]);
    }

    /**
     * Quién pide:
     * - gerente (User con ordenes.aprobar): quien = gerente;
     * - empleado administrador: quien = administrador, con los proyectos
     *   donde es administrador de obra y si es administrador corporativo.
     *
     * @return array{empresa_id:int, quien:string, nombre:string, user_id:?int, obra:array<int, Empleado>, corporativo:?Empleado}
     */
    private function quien(Request $request): array
    {
        $actor = $request->user();
        if ($actor instanceof User) {
            abort_if($actor->empresa_id === null, 403);

            return ['empresa_id' => $actor->empresa_id, 'quien' => Orden::MODO_GERENTE, 'nombre' => mb_strtoupper($actor->name),
                'user_id' => $actor->id, 'obra' => [], 'corporativo' => null];
        }
        abort_unless($actor instanceof CuentaEmpleado, 403);
        $obra = AprobacionOrdenes::administradoresDeObra($actor->empresa_id)->where('cuenta_empleado_id', $actor->id)
            ->with('area:id,nombre')->orderBy('id')->get()->keyBy('proyecto_id')->all();
        $corp = AprobacionPrecios::administradoresCorporativos($actor->empresa_id)->where('cuenta_empleado_id', $actor->id)
            ->with('area:id,nombre')->orderBy('id')->first();
        abort_if(! $obra && ! $corp, 403, 'No eres administrador: no apruebas órdenes.');

        return ['empresa_id' => $actor->empresa_id, 'quien' => Orden::MODO_ADMINISTRADOR, 'nombre' => '',
            'user_id' => null, 'obra' => $obra, 'corporativo' => $corp];
    }

    /** Órdenes que ve: ya mandadas a aprobar alguna vez; el administrador, solo las suyas y si el modo lo incluye. */
    private function visibles(array $yo): Builder
    {
        $q = Orden::where('empresa_id', $yo['empresa_id'])->where('ronda', '>=', 1);
        if ($yo['quien'] === Orden::MODO_GERENTE) {
            return $q;
        }

        return $q->whereIn('modo_aprobacion', [Orden::MODO_ADMINISTRADOR, Orden::MODO_AMBOS])
            ->where(function ($w) use ($yo) {
                $w->whereIn('proyecto_id', array_keys($yo['obra']) ?: [0]);
                if ($yo['corporativo']) {
                    $w->orWhereNull('proyecto_id');
                }
            });
    }

    /** Las que puede mirar, las apruebe quien las apruebe. */
    private function consultables(array $yo): Builder
    {
        if ($yo['quien'] === Orden::MODO_GERENTE) {
            return $this->visibles($yo);
        }

        return Orden::where('empresa_id', $yo['empresa_id'])->where('ronda', '>=', 1)
            ->when(! $yo['corporativo'], fn ($q) => $q->whereIn('proyecto_id', array_keys($yo['obra'])));
    }

    /** Espera MI decisión: la mira cualquiera de los dos administradores, pero la decide el suyo. */
    private function meToca(Orden $o, array $yo): bool
    {
        return $o->pendienteDe() === $yo['quien'] && ($yo['quien'] === Orden::MODO_GERENTE || $this->adminPara($o, $yo) !== null);
    }

    /** Las que esperan MI decisión. */
    private function pendientes(Builder $q, array $yo): Builder
    {
        $q->where('estado', Orden::POR_APROBAR);
        $adminAprobo = fn ($s) => $s->selectRaw('1')->from('orden_aprobaciones as oa')
            ->whereColumn('oa.orden_id', 'ordenes.id')->whereColumn('oa.ronda', 'ordenes.ronda')
            ->where('oa.quien', Orden::MODO_ADMINISTRADOR);
        if ($yo['quien'] === Orden::MODO_GERENTE) {
            return $q->where(fn ($w) => $w->where('modo_aprobacion', Orden::MODO_GERENTE)
                ->orWhere(fn ($x) => $x->where('modo_aprobacion', Orden::MODO_AMBOS)->whereExists($adminAprobo)));
        }

        return $q->whereNotExists($adminAprobo);
    }

    private function verificar(Orden $orden, array $yo): void
    {
        abort_unless($this->consultables($yo)->whereKey($orden->id)->exists(), 404);
    }

    private function adminPara(Orden $o, array $yo): ?Empleado
    {
        return $o->proyecto_id === null ? $yo['corporativo'] : ($yo['obra'][$o->proyecto_id] ?? null);
    }

    private function fila(Orden $o, array $yo): array
    {
        $mia = $o->aprobaciones->where('ronda', $o->ronda)->firstWhere('quien', $yo['quien']);
        $pendienteDe = $o->pendienteDe();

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
            'proveedor' => $o->proveedor?->razon_social,
            'moneda' => $o->moneda?->simbolo,
            'total' => (float) $o->total,
            'puede_decidir' => $this->meToca($o, $yo),
            // Mi decisión en la vuelta vigente (aprobado | rechazado) o null.
            'mi_decision' => $mia?->decision,
            'mi_decision_en' => $mia?->decidido_en?->toIso8601String(),
            // Si espera a otro: «administrador» o «gerente».
            'espera_a' => $pendienteDe && $pendienteDe !== $yo['quien'] ? $pendienteDe : null,
            'aprobada_en' => $o->aprobada_en?->toIso8601String(),
            'aprobacion' => OrdenFormato::estadoAprobacion($o),
            'motivo_rechazo' => $o->estado === Orden::RECHAZADA ? $o->motivo_rechazo : null,
        ];
    }

    private function buscar(Builder $q, string $texto): Builder
    {
        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], mb_strtoupper($texto)).'%';
        if (preg_match('/^0*(\d{1,5})(?:-(\d{4}))?$/', $texto, $m)) {
            return $q->where('correlativo', (int) $m[1])->when(isset($m[2]), fn ($w) => $w->where('anio', (int) $m[2]));
        }

        return $q->where(fn ($w) => $w->whereHas('proveedor', fn ($p) => $p->where('razon_social', 'like', $like)->orWhere('ruc', 'like', $like))
            ->orWhereHas('requerimiento', fn ($r) => $r->whereRaw("LPAD(correlativo::text, 4, '0') || '-' || LPAD(codigo_area::text, 4, '0') || '-' || anio LIKE ?", [$like]))
            ->orWhereHas('proyecto', fn ($p) => $p->where('codigo', 'like', $like)));
    }
}
