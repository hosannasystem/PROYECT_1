<?php

namespace App\Http\Controllers;

use App\Models\Proyecto;
use App\Models\RrhhIndicador;
use App\Models\Trabajador;
use App\Models\TrabajadorRecomendacion;
use App\Models\User;
use App\Services\AccesoHistorial;
use App\Services\AccesoKardexEpp;
use App\Services\HistorialTrabajador;
use App\Services\HistorialTrabajadorExcel;
use App\Services\HistorialTrabajadorPdf;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/**
 * «Historial del trabajador» (/empleado/historial-trabajador y
 * /staff/historial-trabajador): la gente de una obra con su resumen de
 * conducta, asistencia, EPP, herramientas y marca, y la hoja de vida de cada
 * uno. La lista se baja en Excel y la hoja de vida en PDF. Quién ve a quién:
 * AccesoHistorial; los cálculos: HistorialTrabajador.
 */
class HistorialTrabajadorController extends Controller
{
    private const POR_PAGINA = 50;

    /** Por qué se ordena => dónde está el dato en la fila. */
    private const ORDENES = [
        'nombre' => 'nombre_completo', 'conducta' => 'conducta.promedio', 'asistencia' => 'asistencia.porcentaje', 'faltas' => 'asistencia.faltas',
        'epp' => 'epp.entregas', 'herramientas' => 'herramientas.por_devolver',
    ];

    public function opciones(Request $request)
    {
        $actor = $request->user();
        $obras = AccesoHistorial::obras($actor);
        // El gerente siempre entra, aunque todavía no haya proyectos.
        abort_if($obras->isEmpty() && ! $actor instanceof User, 403, 'No tienes acceso al historial de los trabajadores.');
        $sinDni = Trabajador::whereIn('proyecto_id', $obras->pluck('id'))->where('activo', true)->whereNull('dni')->toBase()
            ->groupBy('proyecto_id')->selectRaw('proyecto_id, COUNT(*) AS n')->pluck('n', 'proyecto_id');

        return response()->json([
            'proyectos' => $obras->map(fn (Proyecto $p) => [
                'id' => $p->id, 'codigo' => $p->codigo, 'nombre' => $p->nombre,
                've_retirados' => AccesoHistorial::completo($actor, $p), 'sin_dni' => (int) ($sinDni[$p->id] ?? 0),
            ])->values(),
        ]);
    }

    /** ?proyecto_id, buscar (nombre o DNI), clase, estado, conducta, marca, deben, orden, sentido, page. */
    public function index(Request $request)
    {
        [, $filas] = $this->lista($request);
        $pagina = (int) ($request->input('page') ?: 1);

        return response()->json([
            'data' => $filas->forPage($pagina, self::POR_PAGINA)->values(),
            'total' => $filas->count(),
            'pagina' => $pagina,
            'por_pagina' => self::POR_PAGINA,
        ]);
    }

    /** La misma lista (filtros y orden), con todas sus páginas. */
    public function excel(Request $request)
    {
        [$obra, $filas, $filtrada] = $this->lista($request);

        return HistorialTrabajadorExcel::generar($obra, $filas, $filtrada);
    }

    /** @return array{0: Proyecto, 1: Collection<int, array<string, mixed>>, 2: bool} la obra, sus filas ya filtradas y ordenadas, y si hay filtros */
    private function lista(Request $request): array
    {
        $f = $request->validate([
            'proyecto_id' => ['required', 'integer'],
            'buscar' => ['nullable', 'string', 'max:200'],
            'clase' => ['nullable', Rule::in(['trabajador', 'staff'])],
            'estado' => ['nullable', Rule::in(['activo', 'retirado'])],
            'conducta' => ['nullable', Rule::in([...array_keys(RrhhIndicador::TIPOS), 'sin_acciones'])],
            'marca' => ['nullable', Rule::in(array_keys(TrabajadorRecomendacion::VALORES))],
            'deben' => ['nullable', 'boolean'],
            'orden' => ['nullable', Rule::in(array_keys(self::ORDENES))],
            'sentido' => ['nullable', Rule::in(['asc', 'desc'])],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $obra = $this->obra($request);

        $personas = AccesoHistorial::personas($request->user(), $obra)
            ->when($f['clase'] ?? null, fn ($x, $v) => $x->where('tipo', $v))
            ->when($f['estado'] ?? null, fn ($x, $v) => $x->where('activo', $v === 'activo'))
            ->when(trim($f['buscar'] ?? ''), fn ($x, $v) => $x->filter(fn ($p) => AccesoKardexEpp::coincide($p, $v, 'nombre_completo') || AccesoKardexEpp::coincide($p, $v, 'dni')));
        $resumen = HistorialTrabajador::resumenes($obra->empresa_id, $personas->pluck('dni')->all());
        $filas = $personas->map(fn ($p) => collect($p)->only(['dni', 'nombre_completo', 'cargo', 'tipo', 'activo'])->all() + $resumen[$p['dni']])->values()
            ->when($f['conducta'] ?? null, fn ($x, $v) => $x->filter(fn ($p) => ($p['conducta']['tipo'] ?? 'sin_acciones') === $v))
            ->when($f['marca'] ?? null, fn ($x, $v) => $x->filter(fn ($p) => ($p['marca']['valor'] ?? TrabajadorRecomendacion::SIN_MARCA) === $v))
            ->when($request->boolean('deben'), fn ($x) => $x->filter(fn ($p) => $p['herramientas']['pendientes'] > 0));
        $filtrada = $request->boolean('deben') || collect($f)->only(['buscar', 'clase', 'estado', 'conducta', 'marca'])->filter(fn ($v) => trim((string) $v) !== '')->isNotEmpty();

        return [$obra, $this->ordenar($filas, $f['orden'] ?? null, ($f['sentido'] ?? 'asc') === 'desc'), $filtrada];
    }

    /** La hoja de vida de una persona de esa obra. */
    public function ver(Request $request, string $dni)
    {
        return response()->json($this->hoja($request, $this->obra($request), $dni));
    }

    /** La hoja de vida para imprimir: lo mismo que ve en pantalla. */
    public function pdf(Request $request, string $dni, HistorialTrabajadorPdf $pdf)
    {
        $obra = $this->obra($request);

        return $pdf->generar($obra, $this->hoja($request, $obra, $dni));
    }

    /** Pone, cambia o quita la marca «Recomendado» (solo Recursos Humanos). */
    public function recomendar(Request $request, string $dni)
    {
        $obra = $this->obra($request);
        $r = TrabajadorRecomendacion::marcar($request->user(), $obra, $dni, $request->only(['valor', 'motivo', 'ultima_id']));

        return response()->json($this->hoja($request, $obra, $dni) + [
            'message' => $r->valor === TrabajadorRecomendacion::SIN_MARCA ? 'Marca quitada.' : 'Guardado: '.mb_strtolower(TrabajadorRecomendacion::VALORES[$r->valor]).'.',
        ]);
    }

    private function obra(Request $request): Proyecto
    {
        $obra = AccesoHistorial::obras($request->user())->firstWhere('id', (int) $request->input('proyecto_id'));
        abort_unless($obra, 403, 'No tienes acceso al historial de esa obra.');

        return $obra;
    }

    private function hoja(Request $request, Proyecto $obra, string $dni): array
    {
        $actor = $request->user();
        $persona = AccesoHistorial::personas($actor, $obra)->get($dni);
        abort_unless($persona, 404, 'No puedes ver el historial de esa persona en esta obra.');
        $e = $obra->empresa_id;
        $completo = AccesoHistorial::completo($actor, $obra);

        return [
            'obra' => ['id' => $obra->id, 'codigo' => $obra->codigo, 'nombre' => $obra->nombre],
            'persona' => collect($persona)->only(['dni', 'nombre_completo', 'cargo', 'tipo', 'activo'])->all(),
            'resumen' => HistorialTrabajador::resumenes($e, [$dni])[$dni],
            'linea' => HistorialTrabajador::linea($e, $dni, $completo),
            'conducta' => HistorialTrabajador::conducta($e, $dni),
            'asistencia' => HistorialTrabajador::asistencia($e, $dni),
            'obras' => HistorialTrabajador::obras($e, $dni),
            'epp' => HistorialTrabajador::epp($e, $dni),
            'herramientas' => HistorialTrabajador::herramientas($e, $dni),
            'ficha' => HistorialTrabajador::ficha($e, $dni, $completo),
            'marcas' => HistorialTrabajador::marcas($e, $dni),
            'puede_marcar' => AccesoHistorial::marca($actor, $obra) !== null,
        ];
    }

    /** Sin orden: activos primero y por nombre. Quien no tiene el dato va siempre al final. */
    private function ordenar(Collection $filas, ?string $orden, bool $desc): Collection
    {
        if (! $orden) {
            return $filas;
        }
        [$sin, $con] = $filas->partition(fn ($p) => data_get($p, self::ORDENES[$orden]) === null);

        return $con->sortBy(fn ($p) => data_get($p, self::ORDENES[$orden]), SORT_REGULAR, $desc)->concat($sin);
    }
}
