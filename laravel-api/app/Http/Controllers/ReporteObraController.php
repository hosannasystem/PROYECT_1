<?php

namespace App\Http\Controllers;

use App\Models\CuentaEmpleado;
use App\Models\Planilla;
use App\Models\PlanillaMensual;
use App\Models\Presupuesto;
use App\Models\Proyecto;
use App\Services\AprobacionPrecios;
use App\Services\ReporteGastos;
use App\Services\ReporteGastosDocumento;
use App\Services\ReportePersonal;
use App\Services\ReportePersonalDocumento;
use App\Services\ReporteValorizado;
use App\Services\ReporteValorizadoDocumento;
use Illuminate\Http\Request;

/**
 * «Reportes» de una obra entre dos fechas. Los ve quien ve su presupuesto: el
 * gerente y el administrador corporativo, todas; Control de proyecto y el
 * residente, las suyas y sin lo que se pagó a cada persona. Recursos Humanos ve
 * solo el de personal, con lo pagado en las planillas quincenales.
 */
class ReporteObraController extends Controller
{
    /** Las obras y, de cada una, los reportes que ve: gastos y valorizado, si tiene presupuesto; personal, solo la obra principal. */
    public function opciones(Request $request)
    {
        $suyos = collect(app(PresupuestoController::class)->opciones($request)->getData(true)['proyectos'])->keyBy('id');
        $con = Presupuesto::whereIn('proyecto_id', $suyos->keys())->pluck('id', 'proyecto_id');
        $deRrhh = $request->user()->empresa_id === null ? collect() : Planilla::proyectos($request->user())->keyBy('id')->diffKeys($suyos)->map(fn (Proyecto $p) => PresupuestoController::proyecto($p, null));

        return response()->json(['proyectos' => $suyos->map(fn ($p) => $p + ['reportes' => [...($con->has($p['id']) ? ['gastos', 'valorizado'] : []), ...($p['es_adicional'] ? [] : ['personal'])]])
            ->concat($deRrhh->map(fn ($p) => $p + ['reportes' => ['personal']]))->filter(fn ($p) => $p['reportes'] !== [])->values()]);
    }

    public function gastos(Request $request, Proyecto $proyecto)
    {
        return response()->json($this->datosGastos($request, $proyecto));
    }

    public function documentoGastos(Request $request, Proyecto $proyecto, string $formato)
    {
        $d = $this->datosGastos($request, $proyecto);
        $a = $formato === 'pdf' ? ReporteGastosDocumento::pdf($proyecto, $d) : ReporteGastosDocumento::excel($proyecto, $d);

        return self::descarga($a, $formato);
    }

    public function valorizado(Request $request, Proyecto $proyecto)
    {
        return response()->json($this->datosValorizado($request, $proyecto));
    }

    public function documentoValorizado(Request $request, Proyecto $proyecto, string $formato)
    {
        $d = $this->datosValorizado($request, $proyecto);

        return self::descarga($formato === 'pdf' ? ReporteValorizadoDocumento::pdf($proyecto, $d) : ReporteValorizadoDocumento::excel($proyecto, $d), $formato);
    }

    public function personal(Request $request, Proyecto $proyecto)
    {
        return response()->json($this->datosPersonal($request, $proyecto));
    }

    public function documentoPersonal(Request $request, Proyecto $proyecto, string $formato)
    {
        $d = $this->datosPersonal($request, $proyecto);

        return self::descarga($formato === 'pdf' ? ReportePersonalDocumento::pdf($proyecto, $d) : ReportePersonalDocumento::excel($proyecto, $d), $formato);
    }

    private static function descarga(array $a, string $formato)
    {
        return response($a['contenido'], 200, ['Content-Type' => $formato === 'pdf' ? 'application/pdf' : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.$a['nombre'].'"']);
    }

    private function datosValorizado(Request $request, Proyecto $proyecto): array
    {
        $f = $this->fechas($request, $proyecto);
        $d = ReporteValorizado::de($proyecto, $f['desde'] ?? null, $f['hasta'] ?? null);
        abort_unless($d, 404, 'Esa obra todavía no tiene presupuesto.');

        return $d;
    }

    private function datosGastos(Request $request, Proyecto $proyecto): array
    {
        $f = $this->fechas($request, $proyecto);
        $actor = $request->user();
        $todo = ! $actor instanceof CuentaEmpleado || AprobacionPrecios::administradoresCorporativos($actor->empresa_id)->where('cuenta_empleado_id', $actor->id)->exists();
        $d = ReporteGastos::de($proyecto, $f['desde'] ?? null, $f['hasta'] ?? null, $todo);
        abort_unless($d, 404, 'Esa obra todavía no tiene presupuesto.');

        return $d;
    }

    /** Lo ve quien ve la planilla de esa obra, con lo pagado a cada persona, y quien ve su presupuesto, sin eso. */
    private function datosPersonal(Request $request, Proyecto $proyecto): array
    {
        $actor = $request->user();
        $conPagos = $actor->empresa_id !== null && Planilla::proyectos($actor)->contains('id', $proyecto->id);
        if (! $conPagos) {
            PresupuestoController::revisarAcceso($request, $proyecto);
        }
        abort_if($proyecto->esAdicional(), 404, 'El personal se lleva en la obra principal.');
        $f = self::validarFechas($request);

        return ReportePersonal::de($proyecto, $f['desde'] ?? null, $f['hasta'] ?? null, $conPagos, $conPagos && PlanillaMensual::ve($actor));
    }

    /** Revisa el acceso a la obra y las fechas pedidas. */
    private function fechas(Request $request, Proyecto $proyecto): array
    {
        PresupuestoController::revisarAcceso($request, $proyecto);

        return self::validarFechas($request);
    }

    private static function validarFechas(Request $request): array
    {
        return $request->validate(['desde' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:2000-01-01'], 'hasta' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:2100-01-01', 'after_or_equal:desde']],
            ['hasta.after_or_equal' => 'HASTA no puede ser antes que DESDE.', '*.date_format' => 'Elige una fecha válida.']);
    }
}
