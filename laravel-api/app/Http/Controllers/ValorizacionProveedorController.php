<?php

namespace App\Http\Controllers;

use App\Models\Proyecto;
use App\Models\ValorizacionProveedor;
use App\Services\ValorizacionesProveedor as Servicio;
use App\Services\ValorizacionProveedorDocumento;
use Illuminate\Http\Request;

/** «Valorización de equipos» (a proveedores). Quién elabora y quién aprueba: opción A a E del proyecto. */
class ValorizacionProveedorController extends Controller
{
    public function opciones(Request $request)
    {
        $actor = $request->user();
        $proyectos = Servicio::proyectos($actor);
        abort_if($proyectos->isEmpty(), 403, 'No tienes valorizaciones de equipos en ningún proyecto.');

        return response()->json(['proyectos' => $proyectos->map(fn (Proyecto $p) => $p->only(['id', 'codigo', 'nombre']) + ['pendientes' => Servicio::pendientes($actor, $p)])]);
    }

    public function lista(Request $request, Proyecto $proyecto)
    {
        $this->autorizar($request, $proyecto);

        return response()->json(Servicio::ver($request->user(), $proyecto));
    }

    public function nueva(Request $request, Proyecto $proyecto, int $contrato)
    {
        $this->autorizar($request, $proyecto);

        return response()->json(Servicio::nueva($request->user(), $proyecto, $contrato));
    }

    public function calcular(Request $request, Proyecto $proyecto)
    {
        $this->autorizar($request, $proyecto);

        return response()->json(Servicio::calcular($request->user(), $proyecto, $request->all()));
    }

    public function ver(Request $request, Proyecto $proyecto, int $valorizacion)
    {
        $this->autorizar($request, $proyecto);

        return response()->json(Servicio::abrir($request->user(), $this->una($request, $proyecto, $valorizacion)));
    }

    public function guardar(Request $request, Proyecto $proyecto, ?int $valorizacion = null)
    {
        $this->autorizar($request, $proyecto);
        $v = Servicio::guardar($request->user(), $proyecto, $valorizacion, $request->all());

        return response()->json(Servicio::abrir($request->user(), Servicio::buscar($proyecto, $v->id)));
    }

    public function quitar(Request $request, Proyecto $proyecto, int $valorizacion)
    {
        $this->autorizar($request, $proyecto);
        Servicio::quitar($request->user(), $proyecto, $valorizacion, $request->query('version', ''));

        return response()->json(['ok' => true]);
    }

    /** La valorización en PDF o Excel, con el resumen de horómetro como sustento. */
    public function archivo(Request $request, Proyecto $proyecto, int $valorizacion, string $formato, ValorizacionProveedorDocumento $documento)
    {
        $this->autorizar($request, $proyecto);

        return $documento->$formato($this->una($request, $proyecto, $valorizacion));
    }

    /** El logístico manda la aprobada al correo del proveedor. */
    public function proveedor(Request $request, Proyecto $proyecto, int $valorizacion)
    {
        $this->autorizar($request, $proyecto);
        $v = Servicio::enviarProveedor($request->user(), $proyecto, $valorizacion);

        return response()->json(Servicio::abrir($request->user(), $v));
    }

    /** enviar, aprobar, devolver o anular. */
    public function accion(Request $request, Proyecto $proyecto, int $valorizacion, string $accion)
    {
        $this->autorizar($request, $proyecto);
        $datos = [$request->user(), $proyecto, $valorizacion, $request->input('version') ?? ''];
        $v = in_array($accion, ['devolver', 'anular'], true) ? Servicio::$accion(...$datos, motivo: $request->input('motivo')) : Servicio::$accion(...$datos);

        return response()->json(Servicio::abrir($request->user(), Servicio::buscar($proyecto, $v->id)));
    }

    /** Quien solo las envía al proveedor no ve las que todavía no se aprueban. */
    private function una(Request $request, Proyecto $proyecto, int $id): ValorizacionProveedor
    {
        $v = Servicio::buscar($proyecto, $id);
        abort_unless($v->estado === 'aprobada' || Servicio::veTodas($request->user(), $proyecto), 403, 'Esta valorización todavía no está aprobada.');

        return $v;
    }

    private function autorizar(Request $request, Proyecto $proyecto): void
    {
        abort_unless($proyecto->empresa_id === $request->user()->empresa_id, 404);
        abort_unless(Servicio::ve($request->user(), $proyecto), 403, 'No tienes acceso a la valorización de equipos de ese proyecto.');
    }
}
