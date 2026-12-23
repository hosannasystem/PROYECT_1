<?php

namespace App\Http\Controllers;

use App\Models\AccionTrabajador;
use App\Models\AccionTrabajadorCambio;
use App\Models\Proyecto;
use App\Models\RrhhConfiguracion;
use App\Models\RrhhIndicador;
use App\Models\User;
use App\Services\AccesoAcciones;
use App\Services\AccesoKardexEpp;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * «Acciones del trabajador» (/empleado/acciones-trabajador y
 * /staff/acciones-trabajador): cada área de la obra registra la conducta de su
 * personal y luego la concilia. Quién registra y quién ve: AccesoAcciones; las
 * reglas de cada acción: AccionTrabajador.
 */
class AccionTrabajadorController extends Controller
{
    /** Personas que se muestran de una vez en el buscador. */
    private const MAX_PERSONAS = 50;

    private const POR_PAGINA = 50;

    public function opciones(Request $request)
    {
        $actor = $request->user();
        $lugares = AccesoAcciones::lugares($actor);
        // El gerente siempre entra, aunque todavía no haya proyectos.
        abort_if($lugares->isEmpty() && ! $actor instanceof User, 403, 'Las acciones del trabajador las registran las áreas de cada obra: no estás en ninguna.');

        return response()->json([
            'proyectos' => Proyecto::whereIn('id', $lugares->keys())->orderBy('codigo')->get()->map(fn (Proyecto $p) => [
                'id' => $p->id, 'codigo' => $p->codigo, 'nombre' => $p->nombre,
                've_todo' => collect($lugares[$p->id])->contains('ve_todo', true),
                'areas' => collect($lugares[$p->id])->map(fn ($l) => ['area_id' => $l['area_id'], 'area' => $l['area'], 'produccion' => $l['produccion']])->values(),
                'sin_dni' => AccesoAcciones::sinDni($p, $lugares[$p->id]),
            ])->values(),
            // Los inactivos solo sirven para filtrar lo ya registrado.
            'indicadores' => RrhhConfiguracion::indicadores($actor->empresa_id),
            'puntajes' => RrhhIndicador::leyenda(),
            'hoy' => CarbonImmutable::now(AccionTrabajador::ZONA)->toDateString(),
        ]);
    }

    /** Las acciones que ve de una obra, la más reciente primero. Filtros: buscar (nombre o DNI), desde, hasta, indicador_id, tipo, estado. */
    public function index(Request $request)
    {
        $actor = $request->user();
        $obra = $this->obra($request);
        $areas = array_column(AccesoAcciones::lugares($actor)[$obra->id], 'area_id');
        $pagina = $this->filtrar(AccesoAcciones::visibles($actor, $obra), $request)->with('indicador')->withCount('cambios')
            ->orderByDesc('fecha')->orderByDesc('id')->paginate(self::POR_PAGINA);

        return response()->json([
            'data' => $pagina->getCollection()->map(fn (AccionTrabajador $a) => $this->fila($a, in_array($a->area_id, $areas, true)))->values(),
            'total' => $pagina->total(),
            'pagina' => $pagina->currentPage(),
            'por_pagina' => self::POR_PAGINA,
        ]);
    }

    /** Buscador de personas (nombre o DNI): ?proyecto_id, area_id, buscar. */
    public function personas(Request $request)
    {
        $obra = $this->obra($request);
        $lugar = AccesoAcciones::lugar($request->user(), $obra, $this->areaId($request));
        abort_unless($lugar, 403, 'No puedes registrar acciones en esa obra desde esa área.');
        $buscar = mb_substr($request->string('buscar')->toString(), 0, 200);
        $personas = AccesoAcciones::personas($request->user(), $obra, $lugar['area_id'])
            ->filter(fn ($p) => AccesoKardexEpp::coincide($p, $buscar, 'nombre_completo') || AccesoKardexEpp::coincide($p, $buscar, 'dni'));

        return response()->json([
            'data' => $personas->take(self::MAX_PERSONAS)->map(fn ($p) => collect($p)->only(['dni', 'nombre_completo', 'cargo', 'tipo', 'activo']))->values(),
            'total' => $personas->count(),
        ]);
    }

    public function registrar(Request $request)
    {
        $a = AccionTrabajador::registrar($request->user(), $this->obra($request), $this->areaId($request),
            $request->only(['dni', 'fecha', 'rrhh_indicador_id', 'puntaje', 'observacion', 'documento']));

        return response()->json(['data' => $this->fila($a, true), 'message' => 'Acción registrada.'], 201);
    }

    public function corregir(Request $request, int $id)
    {
        $a = $this->accion($request, $id)->corregir($request->user(), $request->only(['fecha', 'rrhh_indicador_id', 'puntaje', 'observacion', 'documento', 'version']));

        return response()->json(['data' => $this->fila($a, true), 'message' => 'Acción corregida.']);
    }

    public function conciliar(Request $request, int $id)
    {
        $a = $this->accion($request, $id)->conciliar($request->user(), $request->only(['accion_tomada', 'respuesta', 'comentario', 'version']));

        return response()->json(['data' => $this->fila($a, true), 'message' => 'Conciliación guardada: la acción quedó cerrada.']);
    }

    public function borrar(Request $request, int $id)
    {
        $this->accion($request, $id)->borrar($request->user(), $request->input('version'));

        return response()->json(['message' => 'Acción borrada.']);
    }

    /** Qué se corrigió en una acción, quién y cuándo. */
    public function cambios(Request $request, int $id)
    {
        return response()->json(['data' => $this->accion($request, $id)->cambios()->limit(200)->get()->map(fn (AccionTrabajadorCambio $c) => [
            'id' => $c->id, 'campo' => AccionTrabajadorCambio::CAMPOS[$c->campo], 'antes' => $c->antes, 'despues' => $c->despues,
            'nombre' => $c->nombre, 'en' => $c->created_at?->toIso8601String(),
        ])]);
    }

    private function filtrar(Builder $q, Request $request): Builder
    {
        $f = $request->validate([
            'buscar' => ['nullable', 'string', 'max:200'],
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d'],
            'indicador_id' => ['nullable', 'integer'],
            'tipo' => ['nullable', Rule::in(array_keys(RrhhIndicador::TIPOS))],
            'estado' => ['nullable', Rule::in(['por_conciliar', 'cerrada'])],
        ]);
        $buscar = trim($f['buscar'] ?? '');
        if ($buscar !== '') {
            // Igual que el buscador de personas: sin tildes y en cualquier orden.
            $dnis = (clone $q)->toBase()->distinct()->get(['dni', 'nombre_completo'])->map(fn ($p) => (array) $p)
                ->filter(fn ($p) => AccesoKardexEpp::coincide($p, $buscar, 'nombre_completo') || AccesoKardexEpp::coincide($p, $buscar, 'dni'))->pluck('dni')->unique();
            $q->whereIn('dni', $dnis);
        }

        return $q->when($f['desde'] ?? null, fn ($w, $v) => $w->where('fecha', '>=', $v))
            ->when($f['hasta'] ?? null, fn ($w, $v) => $w->where('fecha', '<=', $v))
            ->when($f['indicador_id'] ?? null, fn ($w, $v) => $w->where('rrhh_indicador_id', $v))
            ->when($f['tipo'] ?? null, fn ($w, $v) => $w->where('puntaje', $v === 'negativo' ? '<=' : '>', RrhhIndicador::MAX_NEGATIVO))
            ->when($f['estado'] ?? null, fn ($w, $v) => $v === 'cerrada' ? $w->whereNotNull('conciliado_en') : $w->whereNull('conciliado_en'));
    }

    private function obra(Request $request): Proyecto
    {
        $obra = AccesoAcciones::proyectos($request->user())->firstWhere('id', (int) $request->input('proyecto_id'));
        abort_unless($obra, 403, 'No tienes acceso a las acciones de esa obra.');

        return $obra;
    }

    private function areaId(Request $request): ?int
    {
        return $request->filled('area_id') ? (int) $request->input('area_id') : null;
    }

    /** La acción, solo si la ve (si no, como si no existiera). */
    private function accion(Request $request, int $id): AccionTrabajador
    {
        $actor = $request->user();
        $a = AccionTrabajador::where('empresa_id', $actor->empresa_id)->with('proyecto')->findOrFail($id);

        return AccesoAcciones::visibles($actor, $a->proyecto)->findOrFail($id);
    }

    private function fila(AccionTrabajador $a, bool $suya): array
    {
        return [
            'id' => $a->id,
            'dni' => $a->dni,
            'nombre_completo' => $a->nombre_completo,
            'cargo' => $a->cargo,
            'fecha' => $a->fecha->toDateString(),
            'rrhh_indicador_id' => $a->rrhh_indicador_id,
            'indicador' => $a->indicador->nombre,
            'puntaje' => $a->puntaje,
            'puntaje_texto' => RrhhIndicador::PUNTAJES[$a->puntaje],
            'tipo' => $a->tipo(),
            'tipo_texto' => RrhhIndicador::TIPOS[$a->tipo()],
            'observacion' => $a->observacion,
            'documento' => $a->documento,
            'accion_tomada' => $a->accion_tomada,
            'respuesta' => $a->respuesta,
            'comentario' => $a->comentario,
            'conciliada' => $a->conciliada(),
            'conciliado_nombre' => $a->conciliado_nombre,
            'conciliado_en' => $a->conciliado_en?->toIso8601String(),
            'registrado_nombre' => $a->registrado_nombre,
            'registrado_area' => $a->registrado_area,
            'version' => $a->version,
            'cambios' => (int) ($a->cambios_count ?? $a->cambios()->count()),
            // Solo su área, y mientras no esté conciliada.
            'puede_cambiar' => $suya && ! $a->conciliada(),
        ];
    }
}
