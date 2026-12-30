<?php

namespace App\Http\Controllers;

use App\Models\Proyecto;
use App\Services\AccesoConsultas;
use App\Services\ActividadesControl;
use App\Services\ConsultaEquiposDocumento;
use App\Services\ConsultasEquipos;
use App\Services\ResumenHorometro;
use App\Services\ResumenHorometroDocumento;
use Illuminate\Http\Request;

/** «Consultas de equipos», solo para ver. Quién las ve: AccesoConsultas. */
class ConsultaEquipoController extends Controller
{
    public function opciones(Request $request)
    {
        $proyectos = AccesoConsultas::proyectos($request->user());
        abort_if($proyectos->isEmpty(), 403, 'No tienes acceso a los equipos de ningún proyecto.');

        $reportes = AccesoConsultas::reportes($request->user());

        return response()->json([
            'hoy' => ActividadesControl::hoy(),
            'proyectos' => $proyectos->map(fn (Proyecto $p) => ['id' => $p->id, 'codigo' => $p->codigo, 'nombre' => $p->nombre, 'reportes' => $reportes[$p->id]])->values(),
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

    /** «Resumen de horómetro» de un equipo pesado; sin equipo, solo la lista para elegirlo. */
    public function horometro(Request $request, Proyecto $proyecto)
    {
        return response()->json(['resumen' => $this->resumen($request, $proyecto), 'equipos' => ConsultasEquipos::equipos($proyecto)]);
    }

    public function horometroArchivo(Request $request, Proyecto $proyecto, string $formato, ResumenHorometroDocumento $documento)
    {
        $r = $this->resumen($request, $proyecto) ?? ConsultasEquipos::error('equipo_id', 'Elige un equipo.');

        return $formato === 'pdf' ? $documento->pdf($proyecto, $r) : $documento->excel($proyecto, $r);
    }

    private function resumen(Request $request, Proyecto $proyecto): ?array
    {
        $this->autorizar($request, $proyecto, 'horometro');

        return ResumenHorometro::ver($proyecto, $request->query('desde'), $request->query('hasta'), $request->query('equipo_id'));
    }

    private function autorizar(Request $request, Proyecto $proyecto, string $reporte): void
    {
        abort_unless($proyecto->empresa_id === $request->user()->empresa_id, 404);
        abort_unless(in_array($reporte, AccesoConsultas::reportes($request->user())[$proyecto->id] ?? [], true), 403, 'No tienes acceso a los equipos de ese proyecto.');
    }

    private function reporte(Request $request, Proyecto $proyecto, string $reporte): array
    {
        abort_unless(isset(ConsultasEquipos::REPORTES[$reporte]), 404);
        $this->autorizar($request, $proyecto, $reporte);

        return ConsultasEquipos::ver($proyecto, $reporte, $request->query('desde'), $request->query('hasta'), $request->query('equipo_id'));
    }
}
