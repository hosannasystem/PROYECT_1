<?php

namespace App\Http\Controllers;

use App\Models\Proyecto;
use App\Models\Tareo;
use App\Models\Trabajador;
use App\Services\AccesoTareo;
use App\Services\TareoDocumento;
use Illuminate\Http\Request;

/**
 * «Ver tareo»: solo ver y descargar (PDF y Excel). Lo usan el residente, el
 * gerente, los administradores, el contador, el planillero pagador y
 * Recursos Humanos (ver AccesoTareo). Mismas acciones para empleados y para
 * el gerente (rutas /empleado/ver-tareo y /staff/ver-tareo).
 */
class VerTareoController extends Controller
{
    public function opciones(Request $request)
    {
        $proyectos = AccesoTareo::proyectos($request->user());
        abort_if($proyectos->isEmpty(), 403, 'No tienes acceso al tareo de ningún proyecto.');

        return response()->json([
            'proyectos' => $proyectos->map(fn (Proyecto $p) => ['id' => $p->id, 'codigo' => $p->codigo, 'nombre' => $p->nombre])->values(),
            'regimenes' => collect(Tareo::REGIMENES)->map(fn ($t, $v) => ['valor' => $v, 'texto' => $t])->values(),
            'hoy' => Tareo::hoy()->toDateString(),
        ]);
    }

    /** El tareo de un proyecto, mes y régimen, si ya existe (aquí no se crea). */
    public function buscar(Request $request)
    {
        $p = Proyecto::where('empresa_id', $request->user()->empresa_id)->find((int) $request->query('proyecto_id'));
        abort_unless($p, 404, 'Elige el proyecto.');
        $lista = Trabajador::proyectoDeLista($p);
        abort_unless(AccesoTareo::puedeVer($request->user(), $lista->id), 403, 'No tienes acceso al tareo de ese proyecto.');
        $t = Tareo::where('proyecto_id', $lista->id)->where('anio', (int) $request->query('anio'))
            ->where('mes', (int) $request->query('mes'))->where('regimen', (string) $request->query('regimen'))->first();

        return response()->json(['tareo' => $t ? $this->respuesta($t) : null]);
    }

    public function ver(Request $request, Tareo $tareo)
    {
        $this->revisar($request, $tareo);

        return response()->json($this->respuesta($tareo));
    }

    public function excel(Request $request, Tareo $tareo, TareoDocumento $documento)
    {
        $this->revisar($request, $tareo);

        return $documento->excel($tareo);
    }

    public function pdf(Request $request, Tareo $tareo, TareoDocumento $documento)
    {
        $this->revisar($request, $tareo);

        return $documento->pdf($tareo);
    }

    private function revisar(Request $request, Tareo $tareo): void
    {
        abort_unless($tareo->empresa_id === $request->user()->empresa_id, 404);
        abort_unless(AccesoTareo::puedeVer($request->user(), $tareo->proyecto_id), 403, 'No tienes acceso al tareo de ese proyecto.');
    }

    private function respuesta(Tareo $t): array
    {
        $p = Proyecto::find($t->proyecto_id);

        return $t->resumen() + [
            'proyecto' => ['id' => $p->id, 'codigo' => $p->codigo, 'nombre' => $p->nombre],
            'hoy' => Tareo::hoy()->toDateString(),
            'puede_editar' => false,
        ];
    }
}
