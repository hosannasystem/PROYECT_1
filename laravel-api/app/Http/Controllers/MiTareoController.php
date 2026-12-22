<?php

namespace App\Http\Controllers;

use App\Models\CuentaTrabajador;
use App\Models\Proyecto;
use App\Models\RrhhConfiguracion;
use App\Models\Tareo;
use App\Models\TareoDia;
use App\Models\TareoJustificacion;
use App\Models\TareoTrabajador;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * «Mi tareo» del trabajador que entró con su DNI (/trabajador/tareo):
 * ve SU fila de cada mes (letra, horas y motivo de cada día, conteo y
 * horas) y justifica sus faltas dentro del plazo (días hábiles que pone
 * Recursos Humanos). Conversación corta con RRHH hasta que la acepta o la
 * declara improcedente.
 */
class MiTareoController extends Controller
{
    /** Los meses en que aparece, del más reciente al más antiguo. */
    public function index(Request $request)
    {
        $filas = $this->misFilas($request->user())->with('tareo')->get()
            ->sortByDesc(fn ($tt) => sprintf('%04d%02d%s', $tt->tareo->anio, $tt->tareo->mes, $tt->tareo->regimen))->values();
        $proyectos = Proyecto::whereIn('id', $filas->pluck('tareo.proyecto_id'))->get()->keyBy('id');
        $abiertas = TareoJustificacion::where('estado', 'abierta')
            ->whereHas('dia', fn ($q) => $q->whereIn('tareo_trabajador_id', $filas->pluck('id')))->with('mensajes')->get();

        return response()->json([
            'meses' => $filas->map(fn ($tt) => [
                'tareo_id' => $tt->tareo->id,
                'anio' => $tt->tareo->anio,
                'mes' => $tt->tareo->mes,
                'regimen_texto' => Tareo::REGIMENES[$tt->tareo->regimen],
                'estado_texto' => Tareo::ESTADOS[$tt->tareo->estado],
                'proyecto' => ($p = $proyectos->get($tt->tareo->proyecto_id)) ? "{$p->codigo} — {$p->nombre}" : '',
            ])->all(),
            // Conversaciones donde Recursos Humanos le escribió y espera su respuesta.
            'por_responder' => $abiertas->filter(fn ($j) => $j->mensajes->last()?->autor === 'rrhh')->count(),
            'plazo' => (int) (RrhhConfiguracion::where('empresa_id', $request->user()->empresa_id)->value('plazo_justificacion') ?? 3),
            'hoy' => Tareo::hoy()->toDateString(),
        ]);
    }

    public function ver(Request $request, Tareo $tareo)
    {
        $tt = $this->miFila($request->user(), $tareo);

        return response()->json($this->respuesta($tareo, $tt));
    }

    /** {fecha, texto}: justifica la falta de ese día. */
    public function justificar(Request $request, Tareo $tareo)
    {
        $tt = $this->miFila($request->user(), $tareo);
        $dia = TareoDia::where('tareo_trabajador_id', $tt->id)->whereDate('fecha', (string) $request->input('fecha'))->first();
        abort_unless($dia, 422, 'Ese día no tiene nada marcado en tu tareo.');
        TareoJustificacion::pedir($dia, $request->user(), $request->input('texto'));

        return response()->json($this->respuesta($tareo->fresh(), $tt) + ['message' => 'Justificación enviada a Recursos Humanos.'], 201);
    }

    /** {texto}: responde en la conversación de una justificación suya. */
    public function escribir(Request $request, TareoJustificacion $justificacion)
    {
        $tt = TareoTrabajador::findOrFail(TareoDia::whereKey($justificacion->tareo_dia_id)->value('tareo_trabajador_id'));
        $tareo = Tareo::findOrFail($tt->tareo_id);
        abort_unless($this->misFilas($request->user())->whereKey($tt->id)->exists(), 404);
        $justificacion->escribirTrabajador($request->user(), $request->input('texto'));

        return response()->json($this->respuesta($tareo, $tt) + ['message' => 'Mensaje enviado.']);
    }

    // ── Ayudas ──

    /** Sus filas en los tareos de su empresa: por su DNI. */
    private function misFilas(CuentaTrabajador $cuenta): Builder
    {
        $dni = $cuenta->numero_documento;

        return TareoTrabajador::whereHas('tareo', fn ($q) => $q->where('empresa_id', $cuenta->empresa_id))
            ->where(fn ($q) => $q->where('dni', $dni)->orWhereHas('trabajador', fn ($w) => $w->where('dni', $dni)));
    }

    private function miFila(CuentaTrabajador $cuenta, Tareo $tareo): TareoTrabajador
    {
        $tt = $this->misFilas($cuenta)->where('tareo_id', $tareo->id)->first();
        abort_unless($tt, 404, 'No apareces en ese tareo.');

        return $tt;
    }

    private function respuesta(Tareo $t, TareoTrabajador $tt): array
    {
        $r = $t->resumen();
        $fila = collect($r['trabajadores'])->firstWhere('id', $tt->id);
        $p = Proyecto::find($t->proyecto_id);
        $leyenda = collect($r['leyenda'])->keyBy('id');
        $justificaciones = TareoJustificacion::whereHas('dia', fn ($q) => $q->where('tareo_trabajador_id', $tt->id))
            ->with(['dia', 'mensajes'])->get()->map->paraLista()->keyBy('fecha');
        // Cada día: si es falta y aún está a tiempo, puede justificarla.
        $dias = [];
        foreach ($fila['dias'] as $fecha => $d) {
            $falta = TareoJustificacion::esFalta($leyenda->get($d['leyenda_id']));
            $limite = $falta ? Tareo::limiteJustificacion($t->empresa_id, $fecha) : null;
            $dias[$fecha] = [
                'abreviatura' => $d['abreviatura'],
                'descripcion' => $leyenda->get($d['leyenda_id'])['descripcion'] ?? '',
                'horas' => $d['horas'],
                'motivo' => $d['motivo'],
                'bloqueado' => $d['bloqueado'],
                'falta' => $falta,
                'limite' => $limite?->toDateString(),
                'puede_justificar' => $falta && ! $justificaciones->has($fecha) && $t->estado !== 'cerrado' && Tareo::hoy()->lte($limite),
                'justificacion' => $justificaciones->get($fecha),
            ];
        }

        return [
            'tareo_id' => $t->id,
            'anio' => $t->anio,
            'mes' => $t->mes,
            'dias_mes' => $r['dias_mes'],
            'regimen_texto' => $r['regimen_texto'],
            'estado' => $t->estado,
            'estado_texto' => $r['estado_texto'],
            'proyecto' => "{$p->codigo} — {$p->nombre}",
            'trabajador' => ['codigo' => $fila['codigo'], 'nombre_completo' => $fila['nombre_completo']],
            'dias' => $dias,
            'conteo' => collect($r['leyenda'])->filter(fn ($l) => isset($fila['conteo'][$l['id']]))
                ->map(fn ($l) => ['abreviatura' => $l['abreviatura'], 'descripcion' => $l['descripcion'], 'dias' => $fila['conteo'][$l['id']]])->values()->all(),
            'horas_trabajadas' => $fila['horas_trabajadas'],
            'horas_proyectadas' => $fila['horas_proyectadas'],
            'leyenda' => collect($r['leyenda'])->filter(fn ($l) => $l['activo'])->map(fn ($l) => ['abreviatura' => $l['abreviatura'], 'descripcion' => $l['descripcion']])->values()->all(),
            'hoy' => Tareo::hoy()->toDateString(),
        ];
    }
}
