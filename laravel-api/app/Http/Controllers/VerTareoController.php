<?php

namespace App\Http\Controllers;

use App\Models\Empleado;
use App\Models\Proyecto;
use App\Models\Tareo;
use App\Models\TareoTrabajador;
use App\Models\Trabajador;
use App\Services\AccesoTareo;
use App\Services\TareoDocumento;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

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
        $corporativo = AccesoTareo::veCorporativo($request->user());
        abort_if($proyectos->isEmpty() && ! $corporativo, 403, 'No tienes acceso al tareo de ningún proyecto.');

        return response()->json([
            'corporativo' => $corporativo, // ¿ve el de la oficina central?
            'proyectos' => $proyectos->map(fn (Proyecto $p) => ['id' => $p->id, 'codigo' => $p->codigo, 'nombre' => $p->nombre,
                'regimenes' => AccesoTareo::regimenes($request->user(), $p->id)])->values(),
            'regimenes' => collect(Tareo::REGIMENES)->map(fn ($t, $v) => ['valor' => $v, 'texto' => $t])->values(),
            'hoy' => Tareo::hoy()->toDateString(),
        ]);
    }

    /** El tareo de un proyecto, mes y régimen (o, con corporativo=1, el de la oficina central), si ya existe (aquí no se crea). */
    public function buscar(Request $request)
    {
        if ($request->boolean('corporativo')) {
            abort_unless(AccesoTareo::veCorporativo($request->user()), 403, 'No tienes acceso al tareo de la oficina central.');
            $t = Tareo::where('empresa_id', $request->user()->empresa_id)->whereNull('proyecto_id')
                ->where('anio', (int) $request->query('anio'))->where('mes', (int) $request->query('mes'))->first();

            return response()->json(['tareo' => $t ? $this->respuesta($t, $request) : null]);
        }
        $p = Proyecto::where('empresa_id', $request->user()->empresa_id)->find((int) $request->query('proyecto_id'));
        abort_unless($p, 404, 'Elige el proyecto.');
        $lista = Trabajador::proyectoDeLista($p);
        abort_unless(AccesoTareo::puedeVer($request->user(), $lista->id), 403, 'No tienes acceso al tareo de ese proyecto.');
        $this->exigirRegimen($request, $lista->id, (string) $request->query('regimen'));
        $t = Tareo::where('proyecto_id', $lista->id)->where('anio', (int) $request->query('anio'))
            ->where('mes', (int) $request->query('mes'))->where('regimen', (string) $request->query('regimen'))->first();

        return response()->json(['tareo' => $t ? $this->respuesta($t, $request) : null]);
    }

    public function ver(Request $request, Tareo $tareo)
    {
        $this->revisar($request, $tareo);

        return response()->json($this->respuesta($tareo, $request));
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
        if ($tareo->esCorporativo()) {
            abort_unless(AccesoTareo::veCorporativo($request->user()), 403, 'No tienes acceso al tareo de la oficina central.');

            return;
        }
        abort_unless(AccesoTareo::puedeVer($request->user(), $tareo->proyecto_id), 403, 'No tienes acceso al tareo de ese proyecto.');
        $this->exigirRegimen($request, $tareo->proyecto_id, $tareo->regimen);
    }

    /** Producción solo ve el de construcción civil. */
    private function exigirRegimen(Request $request, int $proyectoId, string $regimen): void
    {
        abort_if(isset(Tareo::REGIMENES[$regimen]) && ! in_array($regimen, AccesoTareo::regimenes($request->user(), $proyectoId), true), 403,
            'Producción solo ve el tareo de operarios, oficiales y peones (construcción civil).');
    }

    private function respuesta(Tareo $t, Request $request): array
    {
        $actor = $request->user();
        $residente = AccesoTareo::lugarEn($actor, $t->proyecto_id, AccesoTareo::AREA_RESIDENTE) !== null;

        return $t->resumen() + [
            'proyecto' => $t->lugar(),
            'hoy' => Tareo::hoy()->toDateString(),
            'puede_editar' => false,
            // El Residente de obra de ese proyecto aprueba o devuelve el tareo enviado.
            'es_residente' => $residente,
            'puede_aprobar' => $residente && $t->estado === 'enviado',
            // Producción y el Residente comentan mientras no esté cerrado.
            'comenta_como' => $t->estado === 'cerrado' ? [] : AccesoTareo::comentaComo($actor, $t->proyecto_id),
        ];
    }

    // ── Residente: aprobar o devolver; Producción y Residente: comentar ──

    public function aprobar(Request $request, Tareo $tareo)
    {
        $this->revisar($request, $tareo);
        $quien = $this->residente($request, $tareo);
        DB::transaction(fn () => Tareo::lockForUpdate()->findOrFail($tareo->id)->aprobar($quien));

        return response()->json($this->respuesta($tareo->fresh(), $request) + ['message' => 'Tareo aprobado y cerrado.']);
    }

    public function devolver(Request $request, Tareo $tareo)
    {
        $this->revisar($request, $tareo);
        $quien = $this->residente($request, $tareo);
        DB::transaction(fn () => Tareo::lockForUpdate()->findOrFail($tareo->id)->devolver($quien, $request->input('motivo')));

        return response()->json($this->respuesta($tareo->fresh(), $request) + ['message' => 'Tareo devuelto a Recursos Humanos.']);
    }

    /** {tareo_trabajador_id, tipo? ('produccion' | 'residente'), texto} — texto vacío quita el comentario. */
    public function comentar(Request $request, Tareo $tareo)
    {
        $this->revisar($request, $tareo);
        $puede = AccesoTareo::comentaComo($request->user(), $tareo->proyecto_id);
        abort_if($puede === [], 403, 'Solo Producción y el Residente de obra del proyecto comentan el tareo.');
        $tipo = $request->input('tipo') ?: (count($puede) === 1 ? $puede[0] : null);
        abort_unless(in_array($tipo, $puede, true), 422, 'Elige si comentas como Producción o como Residente.');
        $tt = TareoTrabajador::where('tareo_id', $tareo->id)->find((int) $request->input('tareo_trabajador_id'));
        abort_unless($tt, 404, 'Ese trabajador no está en el tareo.');
        $quien = AccesoTareo::lugarEn($request->user(), $tareo->proyecto_id, AccesoTareo::COMENTAN[$tipo]);
        $c = $tareo->comentar($tt, $tipo, $request->input('texto'), $quien);

        return response()->json($this->respuesta($tareo->fresh(), $request) + ['message' => $c ? 'Comentario guardado.' : 'Comentario quitado.']);
    }

    private function residente(Request $request, Tareo $tareo): Empleado
    {
        $e = AccesoTareo::lugarEn($request->user(), $tareo->proyecto_id, AccesoTareo::AREA_RESIDENTE);
        abort_unless($e, 403, 'Solo el Residente de obra del proyecto aprueba o devuelve el tareo.');

        return $e;
    }
}
