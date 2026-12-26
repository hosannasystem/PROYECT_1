<?php

namespace App\Http\Controllers;

use App\Models\EquipoAsignacion;
use App\Models\EquipoParada;
use App\Models\Proyecto;
use App\Services\AccesoEquipos;
use App\Services\AprobacionPartes;
use App\Services\ParadasEquipos;
use App\Services\PartesEquipos;
use Illuminate\Http\Request;

/** «Paradas de equipos» del personal de la obra: ver, llenar por el operador, aprobar, devolver y anotar soluciones. */
class ParadaEquipoController extends Controller
{
    public function opciones(Request $request)
    {
        $opciones = AprobacionPartes::opciones($request->user());
        abort_if($opciones['proyectos']->isEmpty(), 403, 'No tienes acceso a las paradas de equipos de ningún proyecto.');

        return response()->json($opciones + ['ahora' => EquipoParada::hora(now())]);
    }

    public function porAprobar(Request $request)
    {
        return response()->json(['paradas' => AprobacionPartes::porAprobar($request->user(), EquipoParada::class)->map->resumen()]);
    }

    public function lista(Request $request, Proyecto $proyecto)
    {
        $this->revisar($request, $proyecto);

        return response()->json(['paradas' => AprobacionPartes::lista($proyecto, $request->query('desde'), $request->query('hasta'), EquipoParada::class)]);
    }

    public function porParar(Request $request, Proyecto $proyecto)
    {
        $this->revisar($request, $proyecto, true);

        return response()->json(['equipos' => ParadasEquipos::porParar($proyecto, $request->query('fecha'))]);
    }

    /** El controlador abre la hoja por el operador. */
    public function empezar(Request $request, Proyecto $proyecto)
    {
        $this->revisar($request, $proyecto, true);
        $id = $request->input('asignacion_id');
        $a = is_numeric($id) ? EquipoAsignacion::where('proyecto_id', $proyecto->id)->find((int) $id) : null;
        abort_unless((bool) $a, 404);
        $parada = ParadasEquipos::empezar($a, $request->only(ParadasEquipos::CAMPOS), $request->user());

        return $this->hoja($request, $parada, "Parada n.º {$parada->numero} registrada".($parada->fin ? '.' : ': el equipo figura parado.'), 201);
    }

    public function ver(Request $request, EquipoParada $parada)
    {
        $this->revisar($request, $parada->proyecto);

        return $this->hoja($request, $parada);
    }

    public function guardar(Request $request, EquipoParada $parada)
    {
        $this->revisar($request, $parada->proyecto, true);
        $parada = ParadasEquipos::guardar($parada, $request->only(ParadasEquipos::CAMPOS), $request->user());

        return $this->hoja($request, $parada, $parada->digitado_en ? "Listo: falta que {$parada->operador} la acepte." : 'Guardado.');
    }

    public function borrar(Request $request, EquipoParada $parada)
    {
        $this->revisar($request, $parada->proyecto, true);
        ParadasEquipos::borrar($parada, $request->user());

        return response()->json(['message' => 'Hoja borrada: el equipo ya no figura parado.']);
    }

    /** Acepta por un operador que ya no puede entrar. */
    public function aceptar(Request $request, EquipoParada $parada)
    {
        $this->revisar($request, $parada->proyecto);
        abort_unless(AprobacionPartes::aceptaPor($request->user(), $parada), 403, 'Esta hoja la acepta el operador desde su celular.');

        return $this->hoja($request, PartesEquipos::aceptar($parada, $request->input('version'), $request->user()), "Parada n.º {$parada->numero} aceptada por el operador.");
    }

    public function aprobar(Request $request, EquipoParada $parada)
    {
        $this->revisar($request, $parada->proyecto);

        return $this->hoja($request, AprobacionPartes::aprobar($request->user(), $parada, $request->input('version')), "Parada n.º {$parada->numero} aprobada.");
    }

    public function devolver(Request $request, EquipoParada $parada)
    {
        $this->revisar($request, $parada->proyecto);

        return $this->hoja($request, AprobacionPartes::devolver($request->user(), $parada, $request->input('version'), $request->input('motivo')), "Parada n.º {$parada->numero} devuelta a {$parada->operador}.");
    }

    public function solucionar(Request $request, EquipoParada $parada)
    {
        $this->revisar($request, $parada->proyecto);
        abort_unless(AccesoEquipos::digita($request->user(), $parada->proyecto), 403, 'Las soluciones las anota el asistente del jefe de equipos (o el jefe, si no hay asistente).');
        ParadasEquipos::solucionar($request->user(), $parada, $request->input('soluciones'));

        return $this->hoja($request, $parada, 'Soluciones guardadas.');
    }

    private function revisar(Request $request, Proyecto $proyecto, bool $paraLlenar = false): void
    {
        $cuenta = $request->user();
        abort_unless($proyecto->empresa_id === $cuenta->empresa_id, 404);
        abort_unless(AprobacionPartes::proyectos($cuenta)->contains('id', $proyecto->id), 403, 'No tienes acceso a las paradas de equipos de ese proyecto.');
        abort_if($paraLlenar && ! AprobacionPartes::llena($cuenta, $proyecto), 403, 'Las hojas de parada las llena el operador o el controlador de equipos.');
    }

    private function hoja(Request $request, EquipoParada $parada, ?string $mensaje = null, int $codigo = 200)
    {
        return response()->json(($mensaje ? ['message' => $mensaje] : []) + ['parada' => ParadasEquipos::hoja($request->user(), $parada)], $codigo);
    }
}
