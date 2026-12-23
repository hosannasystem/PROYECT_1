<?php

namespace App\Http\Controllers;

use App\Models\Proyecto;
use App\Models\Tareo;
use App\Models\Trabajador;
use App\Services\AccesoFuerzaLaboral;
use App\Services\FuerzaLaboral;
use App\Services\FuerzaLaboralDocumento;
use Illuminate\Http\Request;

/**
 * «Ver fuerza laboral» (solo ver): cuántas personas hubo en cada letra del
 * tareo entre DESDE y HASTA, y quiénes son. La ven el gerente, el
 * administrador corporativo, Recursos Humanos, el residente de obra,
 * Producción y Control de proyecto (ver AccesoFuerzaLaboral).
 */
class FuerzaLaboralController extends Controller
{
    public function opciones(Request $request)
    {
        $proyectos = AccesoFuerzaLaboral::proyectos($request->user());
        abort_if($proyectos->isEmpty(), 403, 'No tienes acceso a la fuerza laboral de ningún proyecto.');
        $hoy = Tareo::hoy();

        return response()->json([
            'proyectos' => $proyectos->map(fn (Proyecto $p) => ['id' => $p->id, 'codigo' => $p->codigo, 'nombre' => $p->nombre,
                'regimenes' => AccesoFuerzaLaboral::regimenes($request->user(), $p->id)])->values(),
            'regimenes' => collect(Tareo::REGIMENES)->map(fn ($t, $v) => ['valor' => $v, 'texto' => $t])->values(),
            'max_dias' => FuerzaLaboral::MAX_DIAS,
            // Por defecto: del primer día del mes hasta hoy.
            'desde' => $hoy->startOfMonth()->toDateString(),
            'hasta' => $hoy->toDateString(),
            'hoy' => $hoy->toDateString(),
        ]);
    }

    /** ?proyecto_id, regimen, desde, hasta */
    public function ver(Request $request)
    {
        $p = $this->proyecto($request);

        return response()->json(FuerzaLaboral::calcular($p, $request->query('regimen'), $request->query('desde'), $request->query('hasta')));
    }

    /**
     * «Descargar fuerza laboral en Excel»: los mismos filtros; con leyenda_id,
     * «por leyenda» (solo las personas de esa letra); sin él, «en general».
     */
    public function excel(Request $request, FuerzaLaboralDocumento $documento)
    {
        $p = $this->proyecto($request);
        $datos = FuerzaLaboral::calcular($p, $request->query('regimen'), $request->query('desde'), $request->query('hasta'));
        $letra = null;
        if ($request->filled('leyenda_id')) {
            $id = filter_var($request->query('leyenda_id'), FILTER_VALIDATE_INT);
            $letra = $id === false ? null : collect($datos['cantidades'])->firstWhere('id', $id);
            abort_unless($letra, 422, 'Elige una letra de la leyenda del tareo.');
        }

        return $documento->excel($datos, $letra);
    }

    /** El proyecto principal, si el actor lo ve. */
    private function proyecto(Request $request): Proyecto
    {
        $p = Proyecto::where('empresa_id', $request->user()->empresa_id)->find((int) $request->query('proyecto_id'));
        abort_unless($p, 404, 'Elige el proyecto.');
        $lista = Trabajador::proyectoDeLista($p);
        abort_unless(AccesoFuerzaLaboral::puedeVer($request->user(), $lista->id), 403, 'No tienes acceso a la fuerza laboral de ese proyecto.');
        $regimen = $request->query('regimen');
        abort_if(is_string($regimen) && isset(Tareo::REGIMENES[$regimen]) && ! in_array($regimen, AccesoFuerzaLaboral::regimenes($request->user(), $lista->id), true), 403,
            'Producción solo ve la fuerza laboral de operarios, oficiales y peones (construcción civil).');

        return $lista;
    }
}
