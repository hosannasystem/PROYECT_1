<?php

namespace App\Http\Controllers;

use App\Models\Cronograma;
use App\Models\CuentaEmpleado;
use App\Models\Empleado;
use App\Models\Presupuesto;
use App\Models\Proyecto;
use App\Models\Valorizacion;
use App\Services\CierreValorizacion;
use App\Services\MontosValorizacion;
use App\Services\PagoValorizacion;
use App\Services\ProgramadoEjecutado;
use App\Services\RegularizacionReportes;
use App\Services\ResumenMetrados;
use App\Services\ResumenMetradosDocumento;
use App\Services\ValorizacionDocumento;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * «Resumen de metrados»: Control de proyecto abre cada valorización con sus
 * fechas y el cuadro se llena con los reportes diarios aprobados. Ajusta lo que
 * haga falta con su motivo y la cierra; el residente da su conformidad. Lo ven
 * los mismos que ven el presupuesto.
 */
class ValorizacionController extends Controller
{
    public function show(Request $request, Proyecto $proyecto)
    {
        PresupuestoController::revisarAcceso($request, $proyecto);

        return response()->json($this->datos($request, $proyecto));
    }

    public function guardar(Request $request, Proyecto $proyecto, ?int $valorizacion = null)
    {
        $editor = PresupuestoController::editor($request, $proyecto);
        $x = $request->validate([
            'desde' => ['required', 'date_format:Y-m-d'],
            'hasta' => ['required', 'date_format:Y-m-d'],
            'dia_corte' => ['nullable', 'integer', 'between:1,30'],
        ], [
            'desde.*' => 'Elige la fecha de inicio.',
            'hasta.*' => 'Elige la fecha de cierre.',
            'dia_corte.*' => 'El día de corte va del 1 al 30.',
        ]);
        Cronograma::presupuesto($proyecto);
        Valorizacion::guardar($editor, $proyecto, ['desde' => $x['desde'], 'hasta' => $x['hasta'], 'dia_corte' => isset($x['dia_corte']) ? (int) $x['dia_corte'] : null], $valorizacion);

        return response()->json($this->datos($request, $proyecto));
    }

    public function quitar(Request $request, Proyecto $proyecto, int $valorizacion)
    {
        PresupuestoController::editor($request, $proyecto);
        Valorizacion::quitar($proyecto, $valorizacion);

        return response()->json($this->datos($request, $proyecto));
    }

    /** Con metrado null se quita el ajuste. */
    public function ajustar(Request $request, Proyecto $proyecto, int $valorizacion)
    {
        $editor = PresupuestoController::editor($request, $proyecto);
        $x = $request->validate(['partida_id' => ['required', 'integer'], 'metrado' => ['present', 'nullable'], 'motivo' => ['nullable', 'string']]);
        $metrado = $x['metrado'];
        CierreValorizacion::ajustar($editor, $proyecto, $valorizacion, (int) $x['partida_id'], $metrado === null ? null : (is_scalar($metrado) ? (string) $metrado : ''), $x['motivo'] ?? null);

        return response()->json($this->datos($request, $proyecto));
    }

    public function cerrar(Request $request, Proyecto $proyecto, int $valorizacion)
    {
        CierreValorizacion::cerrar(PresupuestoController::editor($request, $proyecto), $proyecto, $valorizacion, self::cambios($request));

        return response()->json($this->datos($request, $proyecto));
    }

    public function reabrir(Request $request, Proyecto $proyecto, int $valorizacion)
    {
        PresupuestoController::editor($request, $proyecto);
        CierreValorizacion::reabrir($proyecto, $valorizacion, self::cambios($request));

        return response()->json($this->datos($request, $proyecto));
    }

    /** El residente: conforme = true, o false con su observación. */
    public function revisar(Request $request, Proyecto $proyecto, int $valorizacion)
    {
        $residente = self::residente($request, $proyecto);
        abort_unless($residente, 403, 'La conformidad de la valorización la da el residente de obra.');
        $x = $request->validate(['conforme' => ['required', 'boolean'], 'observacion' => ['nullable', 'string']]);
        CierreValorizacion::revisar($residente, $proyecto, $valorizacion, self::cambios($request), (bool) $x['conforme'], $x['observacion'] ?? null);

        return response()->json($this->datos($request, $proyecto));
    }

    /** El residente retira su conformidad, mientras se regularizan reportes de esas fechas. */
    public function retirar(Request $request, Proyecto $proyecto, int $valorizacion)
    {
        $residente = self::residente($request, $proyecto);
        abort_unless($residente, 403, 'La conformidad la retira el residente de obra.');
        $x = $request->validate(['motivo' => ['nullable', 'string']]);
        CierreValorizacion::retirar($residente, $proyecto, $valorizacion, self::cambios($request), $x['motivo'] ?? null);

        return response()->json($this->datos($request, $proyecto));
    }

    /** «Valorización»: los montos de una; sin decir cuál, la que toca cerrar o la última. */
    public function montos(Request $request, Proyecto $proyecto)
    {
        PresupuestoController::revisarAcceso($request, $proyecto);
        $request->validate(['valorizacion' => ['nullable', 'integer']]);

        return response()->json($this->datosMontos($request, $proyecto, $request->integer('valorizacion') ?: null));
    }

    public function otros(Request $request, Proyecto $proyecto, int $valorizacion)
    {
        PresupuestoController::editor($request, $proyecto);
        $x = $request->validate(['monto' => ['required']], ['monto.required' => 'Escribe el monto. Si no se cobra nada, escribe 0.']);
        CierreValorizacion::otros($proyecto, $valorizacion, self::cambios($request), is_scalar($x['monto']) ? trim((string) $x['monto']) : '');

        return response()->json($this->datosMontos($request, $proyecto, $valorizacion));
    }

    public function pago(Request $request, Proyecto $proyecto, int $valorizacion)
    {
        PresupuestoController::editor($request, $proyecto);
        CierreValorizacion::pago($proyecto, $valorizacion, self::cambios($request), $request->only(['directo', 'materiales', 'deductivos', 'deductivos_motivo', 'reajustes', 'reajustes_motivo']));

        return response()->json($this->datosMontos($request, $proyecto, $valorizacion));
    }

    /** Retención y adelantos de la obra. */
    public function condiciones(Request $request, Proyecto $proyecto)
    {
        $editor = PresupuestoController::editor($request, $proyecto);
        $request->validate(['valorizacion' => ['nullable', 'integer']]);
        DB::transaction(function () use ($request, $proyecto, $editor) {
            Presupuesto::where('proyecto_id', $proyecto->id)->lockForUpdate()->first();
            Cronograma::presupuesto($proyecto);
            PagoValorizacion::guardarCondiciones($editor, $proyecto, $request->only(['retencion', 'adelanto_directo', 'adelanto_materiales']));
        });

        return response()->json($this->datosMontos($request, $proyecto, $request->integer('valorizacion') ?: null));
    }

    private function datosMontos(Request $request, Proyecto $proyecto, ?int $id): array
    {
        $presupuesto = Presupuesto::where('proyecto_id', $proyecto->id)->first();
        $todas = Valorizacion::where('proyecto_id', $proyecto->id)->orderBy('numero')->get();
        $v = $id ? $todas->firstWhere('id', $id) : ($todas->first(fn ($x) => ! $x->conforme_en) ?? $todas->last());
        abort_if($id && ! $v, 404, 'Esa valorización ya no existe. Vuelve a cargar la página.');

        $edita = $presupuesto?->esConforme() && $request->user() instanceof CuentaEmpleado && Presupuesto::editor($request->user(), $proyecto) !== null;
        $pagos = $presupuesto ? PagoValorizacion::todas($proyecto, $presupuesto, $todas) : collect();

        return [
            'proyecto' => PresupuestoController::proyecto($proyecto, $proyecto->proyecto_padre_id ? Proyecto::whereKey($proyecto->proyecto_padre_id)->value('codigo') : null),
            'moneda' => $presupuesto->moneda ?? 'PEN',
            'valorizaciones' => $todas->map(fn (Valorizacion $x) => ['id' => $x->id, 'numero' => $x->numero, 'desde' => $x->desde->toDateString(), 'hasta' => $x->hasta->toDateString(), 'estado' => $x->estado(), 'cambios' => $x->cambios])->all(),
            'valorizacion_id' => $v?->id,
            'otros' => $v ? ['monto' => $v->otros_costos, 'maximo' => MontosValorizacion::otrosLibre($presupuesto, $todas, $v)] : null,
            // Sin ellos solo se cobraría el costo directo.
            'sin_gastos' => $presupuesto !== null && $presupuesto->gastos_total === null,
            'pagos' => $pagos->values(),
            'avance' => $presupuesto ? ProgramadoEjecutado::de($proyecto, $presupuesto, $todas, $pagos) : [],
            'condiciones' => PagoValorizacion::condiciones($proyecto, $pagos),
            'puede_editar' => $edita && $v !== null && ! $v->cerrado_en,
            'puede_condiciones' => (bool) $edita,
        ] + ($v ? array_diff_key(MontosValorizacion::de($proyecto, $presupuesto, $todas, $v), ['por_valorizacion' => 1]) : ['filas' => [], 'pie' => []]);
    }

    /** La valorización para cobrar: montos, pago y control. */
    public function documentoMontos(Request $request, Proyecto $proyecto, int $valorizacion, string $formato)
    {
        PresupuestoController::revisarAcceso($request, $proyecto);
        $v = Valorizacion::where('proyecto_id', $proyecto->id)->findOrFail($valorizacion);

        return $formato === 'pdf' ? ReporteDiarioController::descarga(ValorizacionDocumento::pdf($proyecto, $v), 'application/pdf')
            : ReporteDiarioController::descarga(ValorizacionDocumento::excel($proyecto, $v));
    }

    /** El resumen hasta esa valorización, en Excel o PDF. */
    public function documento(Request $request, Proyecto $proyecto, int $valorizacion, string $formato)
    {
        PresupuestoController::revisarAcceso($request, $proyecto);
        $v = Valorizacion::where('proyecto_id', $proyecto->id)->findOrFail($valorizacion);

        return $formato === 'pdf' ? ReporteDiarioController::descarga(ResumenMetradosDocumento::pdf($proyecto, $v), 'application/pdf')
            : ReporteDiarioController::descarga(ResumenMetradosDocumento::excel($proyecto, $v));
    }

    private static function cambios(Request $request): int
    {
        return (int) $request->validate(['cambios' => ['required', 'integer']])['cambios'];
    }

    private static function residente(Request $request, Proyecto $proyecto): ?Empleado
    {
        return $request->user() instanceof CuentaEmpleado ? Presupuesto::residente($request->user(), $proyecto) : null;
    }

    private function datos(Request $request, Proyecto $proyecto): array
    {
        $presupuesto = Presupuesto::where('proyecto_id', $proyecto->id)->first();
        $conforme = (bool) $presupuesto?->esConforme();
        $todas = Valorizacion::where('proyecto_id', $proyecto->id)->orderBy('numero')->get();
        $reportes = ResumenMetrados::reportes($proyecto, $todas);
        $edita = $conforme && $request->user() instanceof CuentaEmpleado && Presupuesto::editor($request->user(), $proyecto) !== null;
        $sigue = $todas->first(fn (Valorizacion $v) => ! $v->conforme_en); // la que toca cerrar
        $pagos = $conforme ? PagoValorizacion::todas($proyecto, $presupuesto, $todas) : collect();
        $retiros = DB::table('valorizacion_retiros')->whereIn('valorizacion_id', $todas->pluck('id'))->orderBy('id')->get()->groupBy('valorizacion_id');
        $regulariza = RegularizacionReportes::activa($proyecto);

        return [
            'proyecto' => PresupuestoController::proyecto($proyecto, $proyecto->proyecto_padre_id ? Proyecto::whereKey($proyecto->proyecto_padre_id)->value('codigo') : null),
            'presupuesto_conforme' => $conforme,
            'valorizaciones' => $todas->map(fn (Valorizacion $v) => ['id' => $v->id, 'numero' => $v->numero, 'desde' => $v->desde->toDateString(), 'hasta' => $v->hasta->toDateString(),
                'dia_corte' => $v->dia_corte, 'creado_nombre' => $v->creado_nombre, 'cambios' => $v->cambios,
                'estado' => $v->estado(),
                'cerrado_nombre' => $v->cerrado_nombre, 'cerrado_en' => $v->cerrado_en?->toIso8601String(), 'conforme_nombre' => $v->conforme_nombre, 'conforme_en' => $v->conforme_en?->toIso8601String(),
                'observacion' => $v->observacion, 'observado_nombre' => $v->observado_nombre,
                'total' => $pagos[$v->id]['total'] ?? null, // con IGV
                'impide_retirar' => CierreValorizacion::impideRetirar($proyecto, $v, $todas),
                'retiros' => ($retiros[$v->id] ?? collect())->map(fn ($x) => ['nombre' => $x->retirado_nombre, 'en' => Carbon::parse($x->created_at)->toIso8601String(), 'motivo' => $x->motivo])->values()] + $reportes['por_numero'][$v->numero])->all(),
            // Los reportes aprobados que no entran en ninguna.
            'antes' => $reportes['antes'], 'despues' => $reportes['despues'],
            // Para proponer dónde empieza la primera.
            'inicio' => Cronograma::vigente($proyecto)?->periodos->first()?->desde->toDateString() ?? ($proyecto->fecha_inicio ? substr((string) $proyecto->fecha_inicio, 0, 10) : null),
            'filas' => $conforme || $todas->isNotEmpty() ? ResumenMetrados::filas($proyecto, $presupuesto, $todas) : [],
            'moneda' => $presupuesto->moneda ?? 'PEN',
            'regularizacion' => $regulariza ? ['desde' => $regulariza->desde->toDateString(), 'hasta' => $regulariza->hasta->toDateString()] : null,
            'sigue' => $sigue?->numero,
            'impide_cerrar' => $edita && $sigue && ! $sigue->cerrado_en ? CierreValorizacion::impide($proyecto, $sigue, $todas, $presupuesto) : null,
            'puede_editar' => $edita,
            'puede_conformar' => $conforme && self::residente($request, $proyecto) !== null,
        ];
    }
}
