<?php

namespace App\Http\Controllers;

use App\Models\Cronograma;
use App\Models\CuentaEmpleado;
use App\Models\Empleado;
use App\Models\Presupuesto;
use App\Models\PresupuestoPartida;
use App\Models\Proyecto;
use App\Services\AvanceReal;
use App\Services\CronogramaExcel;
use App\Services\CronogramaModelo;
use App\Services\CronogramaPantalla;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * «Cronograma» de cada obra: Control de proyecto lo sube desde Excel o lo modifica en pantalla, el
 * residente le da su conformidad y el gerente lo ve. Los permisos son los del
 * presupuesto.
 */
class CronogramaController extends Controller
{
    public function show(Request $request, Proyecto $proyecto)
    {
        PresupuestoController::revisarAcceso($request, $proyecto);
        $request->validate(['version' => ['nullable', 'integer', 'between:1,30000']]);

        return response()->json($this->datos($request, $proyecto, $request->filled('version') ? $request->integer('version') : null));
    }

    /** El Excel para llenar, con las partidas de la obra y una columna por semana o por mes. */
    public function modelo(Request $request, Proyecto $proyecto)
    {
        PresupuestoController::editor($request, $proyecto);
        $x = $request->validate([
            'tipo' => ['required', 'in:semana,mes'],
            'desde' => ['required', 'date_format:Y-m-d'],
            'hasta' => ['required', 'date_format:Y-m-d', 'after_or_equal:desde'],
        ], [
            'tipo.*' => 'Elige si va por semana o por mes.',
            'desde.*' => 'Elige la fecha de inicio.',
            'hasta.after_or_equal' => 'La fecha de fin es antes que la de inicio.',
            'hasta.*' => 'Elige la fecha de fin.',
        ]);

        return response(CronogramaModelo::excel($proyecto, Cronograma::presupuesto($proyecto), $x['tipo'], $x['desde'], $x['hasta']), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="cronograma-modelo.xlsx"', 'Cache-Control' => 'no-store',
        ]);
    }

    /** Revisa el Excel (sin guardar) o, con guardar = true, lo deja como borrador si no tiene errores. */
    public function importar(Request $request, Proyecto $proyecto)
    {
        $editor = PresupuestoController::editor($request, $proyecto);
        $request->validate([
            'archivo' => ['required', 'file', 'max:10240', 'mimes:xlsx,xls'],
            'guardar' => ['nullable', 'boolean'],
            'dias' => ['required', 'array', 'min:1'],
            'dias.*' => ['integer', 'between:1,7', 'distinct'],
            'motivo' => ['nullable', 'string', 'max:500'],
        ], [
            'archivo.required' => 'Elige el archivo de Excel.',
            'archivo.max' => 'El archivo pesa demasiado (máximo 10 MB).',
            'archivo.mimes' => 'El archivo debe ser de Excel (.xlsx o .xls).',
            'dias.*' => 'Marca los días que se trabaja en la obra.',
            'motivo.max' => 'El motivo es muy largo (máximo 500 letras).',
        ]);
        $dias = collect($request->input('dias'))->map(fn ($d) => (int) $d)->sort()->values()->all();
        $archivo = $request->file('archivo');
        $leido = CronogramaExcel::revisar($archivo->getRealPath(), $proyecto, Cronograma::presupuesto($proyecto));
        $leido = $this->conDias($leido, $proyecto, $dias);
        if (! $request->boolean('guardar')) {
            return response()->json($leido);
        }
        if ($leido['con_errores']) {
            return response()->json(['message' => 'El cronograma tiene errores: corrígelos en tu Excel y vuelve a subirlo. No se guardó nada.'] + $leido, 422);
        }
        Cronograma::guardar($editor, $proyecto, $leido, $dias, $archivo->getClientOriginalName(), $request->input('motivo'));

        return response()->json($this->datos($request, $proyecto));
    }

    /**
     * Lo mismo, con los montos y las fechas escritos en pantalla: revisa o, con
     * guardar = true, guarda la modificatoria (versión nueva, o el mismo borrador).
     */
    public function modificar(Request $request, Proyecto $proyecto)
    {
        $editor = PresupuestoController::editor($request, $proyecto);
        $x = $request->validate([
            'cronograma_id' => ['required', 'integer'],
            'guardar' => ['nullable', 'boolean'],
            'dias' => ['required', 'array', 'min:1', 'max:7'],
            'dias.*' => ['integer', 'between:1,7', 'distinct'],
            'motivo' => ['nullable', 'string', 'max:500'],
            'periodos' => ['required', 'array', 'list', 'min:1', 'max:'.CronogramaModelo::PERIODOS_MAXIMO],
            'periodos.*.desde' => ['required', 'date_format:Y-m-d'],
            'periodos.*.hasta' => ['required', 'date_format:Y-m-d'],
            // Los montos los revisa CronogramaPantalla: con reglas por celda, una obra grande demora demasiado.
            'filas' => ['required', 'array', 'list', 'max:'.CronogramaExcel::FILAS_MAXIMO],
        ], [
            'dias.*' => 'Marca los días que se trabaja en la obra.',
            'motivo.max' => 'El motivo es muy largo (máximo 500 letras).',
            'periodos.max' => 'El cronograma puede tener hasta '.CronogramaModelo::PERIODOS_MAXIMO.' periodos.',
            'periodos.*.*' => 'Completa las fechas de todos los periodos.',
            'periodos.*' => 'El cronograma necesita por lo menos un periodo.',
        ]);
        $actual = Cronograma::where('proyecto_id', $proyecto->id)->find($x['cronograma_id']);
        if (! $actual) {
            throw ValidationException::withMessages(['cronograma' => ['Otra persona cambió el cronograma mientras lo modificabas. Vuelve a cargar la página.']]);
        }
        $dias = collect($x['dias'])->map(fn ($d) => (int) $d)->sort()->values()->all();
        $periodos = array_map(fn ($p) => ['desde' => $p['desde'], 'hasta' => $p['hasta']], $x['periodos']);
        $leido = CronogramaPantalla::revisar($x['filas'], $periodos, $proyecto, Cronograma::presupuesto($proyecto), $actual);
        $leido = $this->conDias($leido, $proyecto, $dias);
        if (! $request->boolean('guardar')) {
            return response()->json($leido);
        }
        if ($leido['con_errores']) {
            return response()->json(['message' => 'El cronograma tiene errores: corrígelos y vuelve a guardar. No se guardó nada.'] + $leido, 422);
        }
        Cronograma::guardar($editor, $proyecto, $leido, $dias, null, $x['motivo'] ?? null, $actual->id);

        return response()->json($this->datos($request, $proyecto));
    }

    /** Los días de trabajo de cada periodo, y el aviso de los que no tienen ninguno. */
    private function conDias(array $leido, Proyecto $proyecto, array $dias): array
    {
        foreach (Cronograma::diasDeTrabajo($proyecto->empresa_id, $leido['periodos'], $dias) as $i => $n) {
            $leido['periodos'][$i]['dias'] = $n;
            if ($n === 0) {
                $leido['avisos'][] = 'El periodo '.($i + 1).' no tiene ningún día de trabajo con los días que marcaste.';
            }
        }

        return $leido;
    }

    /** Quita el borrador. */
    public function eliminar(Request $request, Proyecto $proyecto)
    {
        PresupuestoController::editor($request, $proyecto);
        $c = Cronograma::de($proyecto);
        abort_unless($c, 404, 'Esta obra no tiene cronograma.');
        $c->exigirBorrador();
        $c->delete();

        return response()->json($this->datos($request, $proyecto));
    }

    public function conformar(Request $request, Proyecto $proyecto)
    {
        $data = $request->validate(['cronograma_id' => ['required', 'integer'], 'conforme' => ['required', 'boolean']]);
        $residente = $this->residente($request, $proyecto);
        abort_unless($residente, 403, 'La conformidad del cronograma la da el residente de obra.');
        Cronograma::conformar($residente, $proyecto, (int) $data['cronograma_id'], (bool) $data['conforme']);

        return response()->json($this->datos($request, $proyecto));
    }

    private function residente(Request $request, Proyecto $proyecto): ?Empleado
    {
        return $request->user() instanceof CuentaEmpleado ? Presupuesto::residente($request->user(), $proyecto) : null;
    }

    /** $version: null = la última. */
    private function datos(Request $request, Proyecto $proyecto, ?int $version = null): array
    {
        $presupuesto = Presupuesto::where('proyecto_id', $proyecto->id)->first();
        $versiones = Cronograma::where('proyecto_id', $proyecto->id)->orderByDesc('version')->get();
        $c = $version === null ? $versiones->first() : $versiones->firstWhere('version', $version);
        abort_if($version !== null && ! $c, 404, 'Esa versión del cronograma ya no existe.');
        $vigente = $versiones->first(fn (Cronograma $x) => $x->conforme_en !== null)?->version;
        $periodos = $c ? $c->periodos->map(fn ($p) => ['desde' => $p->desde->toDateString(), 'hasta' => $p->hasta->toDateString()])->all() : [];
        $dias = $c ? Cronograma::diasDeTrabajo($c->empresa_id, $periodos, $c->dias_laborables) : [];
        $programado = $c?->programado();
        $partidas = $c ? $presupuesto->partidas()->get() : collect();

        return [
            'proyecto' => PresupuestoController::proyecto($proyecto, $proyecto->proyecto_padre_id ? Proyecto::whereKey($proyecto->proyecto_padre_id)->value('codigo') : null),
            // Las fechas de la obra, para el modelo de Excel.
            'inicio' => $proyecto->fecha_inicio ? substr((string) $proyecto->fecha_inicio, 0, 10) : null,
            'fin' => $proyecto->fecha_fin ? substr((string) $proyecto->fecha_fin, 0, 10) : null,
            'presupuesto_conforme' => (bool) $presupuesto?->esConforme(),
            'moneda' => $presupuesto?->moneda ?? 'PEN',
            'cronograma' => $c ? $c->only(['id', 'version', 'motivo', 'dias_laborables', 'archivo', 'total', 'subido_nombre', 'conforme_nombre']) + [
                'subido_en' => $c->created_at->toIso8601String(), 'conforme_en' => $c->conforme_en?->toIso8601String(),
                // El presupuesto se modificó después de subirlo.
                'total_presupuesto' => $presupuesto?->total,
            ] : null,
            // De la más nueva a la más vieja; solo la primera se puede cambiar.
            'versiones' => $versiones->map(fn (Cronograma $x) => ['version' => $x->version, 'estado' => match (true) {
                $x->conforme_en === null => 'borrador', $x->version === $vigente => 'vigente', default => 'anterior',
            }])->all(),
            // Para la curva S: costo directo + gastos generales + utilidad, sin IGV.
            'resumen' => $c ? $presupuesto->resumen() : null,
            'periodos' => array_map(fn ($p, $n) => $p + ['dias' => $n], $periodos, $dias),
            // Lo de los reportes diarios aprobados, a costo directo.
            'avance' => $c ? AvanceReal::de($proyecto, $partidas) : null,
            'filas' => $partidas->map(fn (PresupuestoPartida $p) => $p->only(['id', 'item', 'nivel', 'es_titulo', 'descripcion', 'unidad', 'metrado', 'parcial', 'valoriza'])
                + ['programado' => (object) ($programado[$p->id] ?? collect())->all()]),
            'puede_editar' => $request->user() instanceof CuentaEmpleado && Presupuesto::editor($request->user(), $proyecto) !== null,
            'puede_conformar' => $this->residente($request, $proyecto) !== null,
        ];
    }
}
