<?php

namespace App\Http\Controllers;

use App\Models\CuentaEmpleado;
use App\Models\EstadoPersonal;
use App\Models\EstadoPersonalCambio;
use App\Models\Proyecto;
use App\Models\Trabajador;
use App\Services\AccesoFuerzaLaboral;
use App\Services\EstadoDelPersonal;
use App\Services\EstadoPersonalDocumento;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/**
 * «Ver estado de personal»: cómo están los operadores y conductores, sus
 * paradas y totales. La ven los mismos que la fuerza laboral (gerente,
 * administrador corporativo, Recursos Humanos, residente de obra, Producción
 * y Control de proyecto); solo Recursos Humanos de la obra corrige o anula.
 */
class EstadoPersonalController extends Controller
{
    public function opciones(Request $request)
    {
        $proyectos = AccesoFuerzaLaboral::proyectos($request->user());
        abort_if($proyectos->isEmpty(), 403, 'No tienes acceso al estado de personal de ningún proyecto.');
        $hoy = CarbonImmutable::now(EstadoPersonal::ZONA);

        return response()->json([
            'proyectos' => $proyectos->map(fn (Proyecto $p) => ['id' => $p->id, 'codigo' => $p->codigo, 'nombre' => $p->nombre])->values(),
            // Por defecto: del primer día del mes hasta hoy.
            'desde' => $hoy->startOfMonth()->toDateString(),
            'hasta' => $hoy->toDateString(),
        ]);
    }

    /** ?proyecto_id, desde, hasta */
    public function ver(Request $request)
    {
        $p = $this->proyecto($request);
        $actor = $request->user();

        return response()->json(EstadoDelPersonal::calcular($p, $request->query('desde'), $request->query('hasta')) + [
            'puede_corregir' => $actor instanceof CuentaEmpleado && Trabajador::maneja($actor, $p),
        ]);
    }

    public function excel(Request $request, EstadoPersonalDocumento $documento)
    {
        return $documento->excel(EstadoDelPersonal::calcular($this->proyecto($request), $request->query('desde'), $request->query('hasta')));
    }

    /** Qué se corrigió de una parada, quién y cuándo. */
    public function cambios(Request $request, EstadoPersonal $estado)
    {
        abort_unless($estado->empresa_id === $request->user()->empresa_id, 404);
        abort_unless(AccesoFuerzaLaboral::puedeVer($request->user(), $estado->proyecto_id), 403, 'No tienes acceso al estado de personal de ese proyecto.');

        return response()->json(['data' => $estado->cambios->map(fn (EstadoPersonalCambio $c) => [
            'campo' => EstadoPersonalCambio::CAMPOS[$c->campo] ?? $c->campo, 'antes' => $c->antes, 'despues' => $c->despues,
            'nombre' => $c->nombre, 'fecha' => $c->created_at?->toIso8601String(),
        ])]);
    }

    public function corregir(Request $request, EstadoPersonal $estado)
    {
        $estado->corregir($request->user(), $request->only(['rrhh_leyenda_estado_id', 'inicio', 'fin', 'motivo']));

        return response()->json(['message' => 'Parada corregida.']);
    }

    public function anular(Request $request, EstadoPersonal $estado)
    {
        $estado->anular($request->user(), $request->input('motivo'));

        return response()->json(['message' => 'Parada anulada: ya no cuenta en los totales.']);
    }

    /** El proyecto principal, si el actor lo ve. */
    private function proyecto(Request $request): Proyecto
    {
        $p = Proyecto::where('empresa_id', $request->user()->empresa_id)->find((int) $request->query('proyecto_id'));
        abort_unless($p, 404, 'Elige el proyecto.');
        $lista = Trabajador::proyectoDeLista($p);
        abort_unless(AccesoFuerzaLaboral::puedeVer($request->user(), $lista->id), 403, 'No tienes acceso al estado de personal de ese proyecto.');

        return $lista;
    }
}
