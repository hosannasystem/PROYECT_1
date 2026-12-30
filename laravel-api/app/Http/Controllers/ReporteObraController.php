<?php

namespace App\Http\Controllers;

use App\Models\CuentaEmpleado;
use App\Models\Presupuesto;
use App\Models\Proyecto;
use App\Services\AprobacionPrecios;
use App\Services\ReporteGastos;
use App\Services\ReporteGastosDocumento;
use App\Services\ReporteValorizado;
use App\Services\ReporteValorizadoDocumento;
use Illuminate\Http\Request;

/**
 * «Reportes» de una obra entre dos fechas. Los ve quien ve su presupuesto: el
 * gerente y el administrador corporativo, todas; Control de proyecto y el
 * residente, las suyas y sin lo que se pagó a cada persona.
 */
class ReporteObraController extends Controller
{
    /** Las obras y adicionales que ya tienen presupuesto. */
    public function opciones(Request $request)
    {
        $datos = app(PresupuestoController::class)->opciones($request)->getData(true);
        $con = Presupuesto::whereIn('proyecto_id', array_column($datos['proyectos'], 'id'))->pluck('id', 'proyecto_id');

        return response()->json(['proyectos' => collect($datos['proyectos'])->filter(fn ($p) => $con->has($p['id']))->values()]);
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

    /** Revisa el acceso a la obra y las fechas pedidas. */
    private function fechas(Request $request, Proyecto $proyecto): array
    {
        PresupuestoController::revisarAcceso($request, $proyecto);

        return $request->validate(['desde' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:2000-01-01'], 'hasta' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:2100-01-01', 'after_or_equal:desde']],
            ['hasta.after_or_equal' => 'HASTA no puede ser antes que DESDE.', '*.date_format' => 'Elige una fecha válida.']);
    }
}
