<?php

namespace App\Http\Controllers;

use App\Models\Empleado;
use App\Models\Proyecto;
use App\Models\Rooster;
use App\Models\Tareo;
use App\Services\AccesoRooster;
use App\Services\RoosterDocumento;
use Illuminate\Http\Request;

/**
 * «Revisar rooster» (/empleado/revisar-rooster): las áreas del proyecto ven
 * los roosters que Recursos Humanos ya envió; cada área lo ACEPTA o lo
 * MODIFICA (queda en el historial y pasa a «modificado»); solo el Residente
 * de obra APRUEBA los cambios. No ven los borradores.
 */
class RevisionRoosterController extends Controller
{
    public function opciones(Request $request)
    {
        $proyectos = AccesoRooster::proyectos($request->user());
        abort_if($proyectos->isEmpty(), 403, 'El rooster lo revisan las áreas de un proyecto: no trabajas en ninguno.');

        return response()->json([
            'proyectos' => $proyectos->map(fn (Proyecto $p) => ['id' => $p->id, 'codigo' => $p->codigo, 'nombre' => $p->nombre])->values(),
            'regimenes' => collect(Rooster::REGIMENES)->map(fn ($t, $v) => ['valor' => $v, 'texto' => $t])->values(),
            'hoy' => Tareo::hoy()->toDateString(),
        ]);
    }

    /** Los roosters enviados de un proyecto y régimen (los más nuevos primero). */
    public function lista(Request $request)
    {
        $p = $this->proyecto($request, (int) $request->query('proyecto_id'));
        $regimen = (string) $request->query('regimen');
        abort_unless(isset(Rooster::REGIMENES[$regimen]), 422, 'Elige el régimen.');
        $lugar = AccesoRooster::lugarEn($request->user(), $p->id);
        $roosters = Rooster::where('proyecto_id', $p->id)->where('regimen', $regimen)->where('estado', '<>', 'borrador')->orderByDesc('desde')->withCount('trabajadores')->get();

        return response()->json(['roosters' => $roosters->map(function (Rooster $r) use ($lugar) {
            $mia = collect($r->estado === 'revision' ? $r->aceptaciones() : [])->firstWhere('area_id', $lugar?->area_id);

            return [
                'id' => $r->id,
                'desde' => $r->desdeTexto(),
                'hasta' => $r->hastaTexto(),
                'estado' => $r->estado,
                'estado_texto' => $r->estadoTexto(),
                'modificado' => $r->modificado,
                'trabajadores' => $r->trabajadores_count,
                // Para avisar: mi área todavía no lo acepta.
                'falta_mi_aceptacion' => $mia !== null && ! $mia['aceptado'] && ! $r->modificado,
            ];
        })->all()]);
    }

    public function ver(Request $request, Rooster $rooster)
    {
        $lugar = $this->revisar($request, $rooster);

        return response()->json($this->respuesta($rooster, $lugar));
    }

    /** «Bajar Excel»: el rooster como la hoja modelo. */
    public function excel(Request $request, Rooster $rooster, RoosterDocumento $documento)
    {
        $this->revisar($request, $rooster);

        return $documento->excel($rooster);
    }

    /** cambios: [{rooster_trabajador_id, fecha, leyenda_id (null = vaciar)}] — queda modificado. */
    public function guardar(Request $request, Rooster $rooster)
    {
        $lugar = $this->revisar($request, $rooster);
        abort_unless($rooster->estado === 'revision', 422, $rooster->estado === 'cerrado' ? 'El rooster ya está cerrado: no se puede cambiar.' : 'El rooster no está en revisión.');
        $n = $rooster->cambiar($request->input('cambios'), $lugar);

        return response()->json($this->respuesta($rooster->fresh(), $lugar) + [
            'message' => $n ? 'Cambios guardados: el rooster queda modificado hasta que el residente lo apruebe.' : 'No había nada que cambiar.',
        ]);
    }

    public function aceptar(Request $request, Rooster $rooster)
    {
        $lugar = $this->revisar($request, $rooster);
        $rooster->aceptar($lugar);

        return response()->json($this->respuesta($rooster->fresh(), $lugar) + ['message' => 'Rooster aceptado por tu área.']);
    }

    public function aprobar(Request $request, Rooster $rooster)
    {
        $lugar = $this->revisar($request, $rooster);
        $rooster->aprobar($lugar);

        return response()->json($this->respuesta($rooster->fresh(), $lugar) + ['message' => 'Cambios aprobados: las áreas ya pueden aceptar el rooster.']);
    }

    // ── Ayudas ──

    private function respuesta(Rooster $r, Empleado $lugar): array
    {
        $p = Proyecto::find($r->proyecto_id);
        $aceptaciones = $r->estado === 'revision' || $r->estado === 'cerrado' ? $r->aceptaciones() : [];
        $mia = collect($aceptaciones)->firstWhere('area_id', $lugar->area_id);
        $residente = AccesoRooster::esResidente($lugar);

        return $r->resumen() + [
            'proyecto' => ['id' => $p->id, 'codigo' => $p->codigo, 'nombre' => $p->nombre],
            'aceptaciones' => $aceptaciones,
            'historial' => $r->historial(),
            'hoy' => Tareo::hoy()->toDateString(),
            'mi_area' => $lugar->area?->nombre,
            'es_residente' => $residente,
            'ya_acepte' => (bool) ($mia['aceptado'] ?? false),
            'puede_modificar' => $r->estado === 'revision',
            'puede_aceptar' => $r->estado === 'revision' && ! $r->modificado && $mia !== null && ! $mia['aceptado'],
            'puede_aprobar' => $r->estado === 'revision' && $r->modificado && $residente,
        ];
    }

    private function proyecto(Request $request, int $id): Proyecto
    {
        $p = Proyecto::where('empresa_id', $request->user()->empresa_id)->whereNull('proyecto_padre_id')->find($id);
        abort_unless($p, 404, 'Elige el proyecto.');
        abort_unless(AccesoRooster::lugarEn($request->user(), $p->id), 403, 'No trabajas en un área de ese proyecto.');

        return $p;
    }

    /** El rooster debe ser de su empresa, ya enviado, y de un proyecto donde trabaja. Devuelve su lugar. */
    private function revisar(Request $request, Rooster $rooster): Empleado
    {
        abort_unless($rooster->empresa_id === $request->user()->empresa_id, 404);
        $lugar = AccesoRooster::lugarEn($request->user(), $rooster->proyecto_id);
        abort_unless($lugar, 403, 'No trabajas en un área de ese proyecto.');
        abort_if($rooster->estado === 'borrador', 404, 'Recursos Humanos todavía no envía ese rooster.');

        return $lugar;
    }
}
