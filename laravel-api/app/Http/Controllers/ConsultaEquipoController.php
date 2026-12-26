<?php

namespace App\Http\Controllers;

use App\Models\Proyecto;
use App\Services\AccesoActas;
use App\Services\ActividadesControl;
use App\Services\ConsultaEquiposDocumento;
use App\Services\ConsultasEquipos;
use Illuminate\Http\Request;

/** «Consultas de equipos», solo para ver. Las ven los mismos que las actas (AccesoActas). */
class ConsultaEquipoController extends Controller
{
    public function opciones(Request $request)
    {
        $proyectos = AccesoActas::proyectos($request->user());
        abort_if($proyectos->isEmpty(), 403, 'No tienes acceso a los equipos de ningún proyecto.');

        return response()->json([
            'hoy' => ActividadesControl::hoy(),
            'proyectos' => $proyectos->map(fn (Proyecto $p) => ['id' => $p->id, 'codigo' => $p->codigo, 'nombre' => $p->nombre])->values(),
        ]);
    }

    public function ver(Request $request, Proyecto $proyecto, string $reporte)
    {
        $r = $this->reporte($request, $proyecto, $reporte);
        // Las celdas van ya escritas como en el PDF.
        $r['filas'] = array_map(fn ($f) => ['celdas' => array_map(fn ($v, $c) => ConsultasEquipos::leer($v, $c['clase']), $f['celdas'], $r['columnas'])] + $f, $r['filas']);

        $r['total'] = array_map(fn ($f) => array_map(fn ($v, $c) => ConsultasEquipos::leer($v, $v === 'TOTAL' ? 'texto' : $c['clase']), $f, $r['columnas']), $r['total']);

        return response()->json($r + ['equipos' => ConsultasEquipos::equipos($proyecto)]);
    }

    public function pdf(Request $request, Proyecto $proyecto, string $reporte, ConsultaEquiposDocumento $documento)
    {
        return $documento->pdf($proyecto, $reporte, $this->reporte($request, $proyecto, $reporte));
    }

    public function excel(Request $request, Proyecto $proyecto, string $reporte, ConsultaEquiposDocumento $documento)
    {
        return $documento->excel($proyecto, $reporte, $this->reporte($request, $proyecto, $reporte));
    }

    private function reporte(Request $request, Proyecto $proyecto, string $reporte): array
    {
        abort_unless(isset(ConsultasEquipos::REPORTES[$reporte]) && $proyecto->empresa_id === $request->user()->empresa_id, 404);
        abort_unless(AccesoActas::proyectos($request->user())->contains('id', $proyecto->id), 403, 'No tienes acceso a los equipos de ese proyecto.');

        return ConsultasEquipos::ver($proyecto, $reporte, $request->query('desde'), $request->query('hasta'), $request->query('equipo_id'));
    }
}
