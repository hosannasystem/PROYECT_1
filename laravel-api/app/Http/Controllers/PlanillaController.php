<?php

namespace App\Http\Controllers;

use App\Models\Empleado;
use App\Models\Planilla;
use App\Models\PlanillaMensual;
use App\Models\Proyecto;
use App\Models\Trabajador;
use App\Services\PlanillaExcel;
use App\Services\PlanillaHoras;
use App\Services\PlanillaModelo;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** «Planilla quincenal»: la sube el administrador corporativo; la ven también el gerente y Recursos Humanos. */
class PlanillaController extends Controller
{
    public const CON_ERRORES = 'La planilla tiene errores: corrígelos en tu Excel y vuelve a subirla. No se guardó nada.';

    /** `mensual`: también ve la del régimen general. */
    public function opciones(Request $request)
    {
        return response()->json(['mensual' => PlanillaMensual::ve($request->user()), 'proyectos' => Planilla::proyectos($request->user())->map(fn (Proyecto $p) => $p->only(['id', 'codigo', 'nombre']))->values()]);
    }

    public function show(Request $request, Proyecto $proyecto)
    {
        $this->revisarAcceso($request, $proyecto);

        return response()->json($this->datos($request, $proyecto));
    }

    /** «Pagado contra horas» de una quincena, un mes o, sin nada, toda la obra. */
    public function horas(Request $request, Proyecto $proyecto)
    {
        $this->revisarAcceso($request, $proyecto);
        $f = $request->validate(['mes' => ['nullable', 'date_format:Y-m', 'required_with:quincena'], 'quincena' => ['nullable', 'integer', 'in:1,2']]);
        [$desde, $hasta] = ['2000-01-01', now('America/Lima')->toDateString()];
        if ($mes = $f['mes'] ?? null) {
            $q = (int) ($f['quincena'] ?? 0);
            [$desde, $hasta] = [$mes.($q === 2 ? '-16' : '-01'), $q === 1 ? "$mes-15" : Carbon::parse("$mes-01")->endOfMonth()->toDateString()];
        }
        $planillas = Planilla::where('proyecto_id', $proyecto->id)->whereDate('desde', '>=', $desde)->when($mes, fn ($x) => $x->whereDate('hasta', '<=', $hasta))->orderBy('desde')->get();

        return response()->json(PlanillaHoras::ver($proyecto, $planillas, $desde, max($hasta, $planillas->last()?->hasta->toDateString() ?? '')));
    }

    /** El Excel para llenar, con la gente de la obra. */
    public function modelo(Request $request, Proyecto $proyecto)
    {
        $this->administrador($request, $proyecto);

        return self::excel(PlanillaModelo::quincenal($proyecto));
    }

    /** Revisa el Excel o, con «guardar», lo guarda. */
    public function importar(Request $request, Proyecto $proyecto)
    {
        $quien = $this->administrador($request, $proyecto);
        $archivo = self::archivo($request);
        $leido = PlanillaExcel::revisar($archivo->getRealPath(), $proyecto);
        if (! $request->boolean('guardar')) {
            return response()->json($leido);
        }
        if ($leido['con_errores']) {
            return response()->json(['message' => self::CON_ERRORES] + $leido, 422);
        }
        Planilla::guardar($quien, $proyecto, $leido, $archivo->getClientOriginalName());

        return response()->json($this->datos($request, $proyecto));
    }

    public function quitar(Request $request, Proyecto $proyecto, int $planilla)
    {
        $this->administrador($request, $proyecto);
        Planilla::where('proyecto_id', $proyecto->id)->findOrFail($planilla)->delete();

        return response()->json($this->datos($request, $proyecto));
    }

    public static function excel(string $contenido): Response
    {
        return response($contenido, 200, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="planilla-modelo.xlsx"', 'Cache-Control' => 'no-store']);
    }

    public static function archivo(Request $request): UploadedFile
    {
        $request->validate(['archivo' => ['required', 'file', 'max:10240', 'mimes:xlsx,xls'], 'guardar' => ['nullable', 'boolean']], [
            'archivo.required' => 'Elige el archivo de Excel.', 'archivo.max' => 'El archivo pesa demasiado (máximo 10 MB).', 'archivo.mimes' => 'El archivo debe ser de Excel (.xlsx o .xls).',
        ]);

        return $request->file('archivo');
    }

    private function revisarAcceso(Request $request, Proyecto $proyecto): void
    {
        abort_unless(Planilla::proyectos($request->user())->contains('id', $proyecto->id), 403, 'Solo el administrador corporativo, Recursos Humanos y el gerente ven la planilla de una obra.');
    }

    private function administrador(Request $request, Proyecto $proyecto): Empleado
    {
        $this->revisarAcceso($request, $proyecto);
        $quien = Planilla::sube($request->user());
        abort_unless($quien, 403, 'La planilla la sube solo el administrador corporativo.');

        return $quien;
    }

    private function datos(Request $request, Proyecto $proyecto): array
    {
        $planillas = Planilla::where('proyecto_id', $proyecto->id)->orderBy('desde')->get();
        $filas = DB::table('planilla_trabajadores')->whereIn('planilla_id', $planillas->pluck('id'))->orderBy('nombre')->get()->groupBy('dni');
        $registrados = Trabajador::where('proyecto_id', $proyecto->id)->whereIn('dni', $filas->keys()->map(fn ($d) => (string) $d))->pluck('dni')->flip();
        $orden = $planillas->pluck('id')->flip();

        return [
            'proyecto' => $proyecto->only(['id', 'codigo', 'nombre']),
            'planillas' => $planillas->map(fn (Planilla $p) => $p->only(['id', 'nomina', 'total', 'archivo', 'subido_nombre']) + [
                'desde' => $p->desde->toDateString(), 'hasta' => $p->hasta->toDateString(), 'subido_en' => $p->created_at->toIso8601String()])->all(),
            // Una por persona; sus datos, los de su última quincena. La categoría puede cambiar de una quincena a otra.
            'personas' => $filas->map(function ($g, $dni) use ($registrados, $orden) {
                $g = $g->sortBy(fn ($x) => $orden[$x->planilla_id])->values();
                $u = $g->last();

                return ['dni' => (string) $dni, 'nombre' => $u->nombre, 'ingreso' => $u->ingreso, 'registrado' => $registrados->has($dni),
                    'pagos' => $g->map(fn ($x) => ['planilla_id' => $x->planilla_id, 'categoria' => $x->categoria, 'monto' => $x->monto])];
            })->sortBy('nombre')->values(),
            'puede_subir' => Planilla::sube($request->user()) !== null,
        ];
    }
}
